<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Optional BulkSMSBD sending. Nothing leaves the server unless the owner switched SMS on. */
class Sms
{
    /** event => [label, recipient, on by default, default template] */
    public const EVENTS = [
        'sale' => ['বিক্রি হলে', 'কাস্টমার', false, '{customer}, {shop} থেকে {amount} টাকার কেনাকাটা। মেমো {memo}। ধন্যবাদ।'],
        'credit_sale' => ['বাকিতে বিক্রি হলে', 'কাস্টমার', true, '{customer}, {shop} থেকে {amount} টাকার সার নিয়েছেন। মোট বকেয়া {due} টাকা।'],
        'collection' => ['বকেয়া আদায় হলে', 'কাস্টমার', true, '{customer}, {amount} টাকা পেয়েছি। বাকি {due} টাকা। {shop}'],
        'reminder' => ['বকেয়ার তাগাদা', 'কাস্টমার', false, '{customer}, {shop}-এ আপনার বকেয়া {due} টাকা। পরিশোধের অনুরোধ রইল।'],
        'sale_reverse' => ['বিক্রি ফেরত বা বাতিল', 'কাস্টমার', false, '{customer}, মেমো {memo}-এর {amount} টাকা ফেরত/বাতিল হয়েছে। বাকি {due} টাকা। {shop}'],
        'supplier_payment' => ['সাপ্লায়ারকে পেমেন্ট', 'সাপ্লায়ার', false, '{customer}, {shop} থেকে {amount} টাকা পরিশোধ করা হলো। বাকি {due} টাকা।'],
        'staff_account' => ['স্টাফ খোলা / পাসওয়ার্ড রিসেট', 'স্টাফ', false, '{customer}, {shop} অ্যাপের অস্থায়ী পাসওয়ার্ড: {password}। লগইন করে বদলান।'],
        'day_summary' => ['দিনশেষের সারাংশ', 'মালিক', false, '{date}: বিক্রি {amount}, আদায় {collected}, নতুন বাকি {due} টাকা। {shop}'],
        'low_stock' => ['কম স্টক', 'মালিক', false, 'কম স্টক: {items}। {shop}'],
    ];

    public static function config(): array
    {
        $saved = json_decode((string) DB::table('settings')->where('key', 'sms')->value('value'), true) ?: [];
        $events = [];
        foreach (self::EVENTS as $key => [$label, $to, $on, $template]) {
            $events[$key] = [
                'label' => $label, 'to' => $to,
                'on' => (bool) ($saved['events'][$key]['on'] ?? $on),
                'template' => $saved['events'][$key]['template'] ?? $template,
            ];
        }

        return [
            'enabled' => (bool) ($saved['enabled'] ?? false),
            'sender_id' => $saved['sender_id'] ?? '',
            'api_key' => $saved['api_key'] ?? '', // encrypted
            'events' => $events,
        ];
    }

    public static function key(): string
    {
        $enc = self::config()['api_key'];
        try {
            return $enc ? Crypt::decryptString($enc) : '';
        } catch (\Throwable) {
            return '';
        }
    }

    public static function number(?string $mobile): ?string
    {
        $n = preg_replace('/\D/', '', (string) $mobile);
        if (preg_match('/^01\d{9}$/', $n)) {
            return '88'.$n;
        }

        return preg_match('/^8801\d{9}$/', $n) ? $n : null;
    }

    /** Queue a message for an event, if SMS and that event are on. Sending happens after the response. */
    public static function notify(string $event, ?string $mobile, array $vars, ?int $partyId = null, bool $force = false): bool
    {
        $c = self::config();
        if (! $c['enabled'] || (! $force && ! $c['events'][$event]['on']) || ! self::number($mobile)) {
            return false;
        }
        $vars += ['shop' => (string) (DB::table('settings')->where('key', 'shop_name')->value('value') ?: 'সার খাতা'), 'date' => now()->format('d/m/Y')];
        $message = strtr($c['events'][$event]['template'], collect($vars)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
        self::queue($event, $mobile, $message, $partyId);

        return true;
    }

    public static function queue(string $event, string $mobile, string $message, ?int $partyId = null): void
    {
        DB::table('sms_logs')->insert([
            'mobile' => self::number($mobile) ?? $mobile, 'party_id' => $partyId, 'event' => $event, 'message' => $message,
            'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
        ]);
        static $scheduled = false;
        if (! $scheduled && ! app()->runningUnitTests()) {
            $scheduled = true;
            app()->terminating(fn () => self::flush(10));
        }
    }

    public static function flush(int $limit = 50): int
    {
        if (! self::config()['enabled']) {
            return 0;
        }
        $sent = 0;
        foreach (DB::table('sms_logs')->where('status', 'queued')->orderBy('id')->limit($limit)->get() as $log) {
            // claim the row first so the cron job and a web request never send it twice
            if (! DB::table('sms_logs')->where(['id' => $log->id, 'status' => 'queued'])->update(['status' => 'sending', 'updated_at' => now()])) {
                continue;
            }
            [$ok, $note] = self::send($log->mobile, $log->message);
            // staff passwords are not kept once handed to the gateway
            $keep = $log->event === 'staff_account' || $log->event === 'otp' ? ['message' => '(গোপন বার্তা)'] : [];
            DB::table('sms_logs')->where('id', $log->id)->update(['status' => $ok ? 'sent' : 'failed', 'response' => $note, 'updated_at' => now()] + $keep);
            $sent += $ok ? 1 : 0;
        }

        return $sent;
    }

    /** @return array{0: bool, 1: string} */
    public static function send(string $number, string $message): array
    {
        try {
            $res = Http::timeout(12)->asForm()->post(config('services.bulksmsbd.url').'/smsapi', [
                'api_key' => self::key(), 'senderid' => self::config()['sender_id'],
                'type' => 'text', 'number' => $number, 'message' => $message,
            ]);
            $code = (int) ($res->json('response_code') ?? $res->body());
            $note = $res->json('success_message') ?: $res->json('error_message') ?: 'কোড '.$code;

            return [$code === 202, mb_substr((string) $note, 0, 250)];
        } catch (\Throwable $e) {
            return [false, 'সংযোগ হয়নি'];
        }
    }

    public static function balance(): string
    {
        try {
            $res = Http::timeout(12)->get(config('services.bulksmsbd.url').'/getBalanceApi', ['api_key' => self::key()]);

            return (string) ($res->json('balance') ?? $res->json('error_message') ?? trim($res->body()));
        } catch (\Throwable) {
            Ledger::fail('BulkSMSBD-র সাথে সংযোগ হয়নি');
        }
    }
}
