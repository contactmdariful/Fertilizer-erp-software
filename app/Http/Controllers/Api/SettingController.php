<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Backup;
use App\Services\Ledger;
use App\Services\Sms;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SettingController extends Controller
{
    private const SHOP = ['shop_name', 'shop_address', 'shop_mobile', 'memo_footer', 'memo_size'];

    private function put(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
    }

    public function shop(Request $r)
    {
        $this->ownerOnly();
        $data = $r->validate([
            'shop_name' => 'required|string|max:100', 'shop_address' => 'nullable|string|max:250', 'shop_mobile' => 'nullable|string|max:30',
            'memo_footer' => 'nullable|string|max:250', 'memo_size' => 'required|in:58,80,A4',
        ]);
        foreach (self::SHOP as $key) {
            $this->put($key, (string) ($data[$key] ?? ''));
        }
        Ledger::audit('settings', 'দোকানের তথ্য');

        return ['ok' => true];
    }

    public function alerts(Request $r)
    {
        $this->ownerOnly();
        $data = $r->validate(['sales_target' => 'nullable|numeric|min:0|max:10000000000', 'default_credit_limit' => 'nullable|numeric|min:0|max:10000000000']);
        foreach (['sales_target', 'default_credit_limit'] as $key) {
            $this->put($key, (string) ($data[$key] ?? 0));
        }
        Ledger::audit('settings', 'বিক্রির লক্ষ্য ও বাকির সীমা');

        return ['ok' => true];
    }

    public function sms()
    {
        $this->ownerOnly();
        $c = Sms::config();
        $key = Sms::key();

        return [
            'enabled' => $c['enabled'], 'sender_id' => $c['sender_id'], 'events' => $c['events'],
            'api_key_hint' => $key ? '••••'.substr($key, -4) : '', // the key itself never goes back to the browser
        ];
    }

    public function saveSms(Request $r)
    {
        $this->ownerOnly();
        $data = $r->validate([
            'enabled' => 'required|boolean', 'sender_id' => 'nullable|string|max:30', 'api_key' => 'nullable|string|max:200',
            'events' => 'required|array', 'events.*.on' => 'required|boolean', 'events.*.template' => 'required|string|max:480',
        ]);
        $current = Sms::config();
        $encrypted = empty($data['api_key']) ? $current['api_key'] : Crypt::encryptString(trim($data['api_key']));
        if ($data['enabled'] && (! $encrypted || empty($data['sender_id']))) {
            Ledger::fail('SMS চালু করতে API key ও Sender ID দিন', 'api_key');
        }
        $events = [];
        foreach (array_keys(Sms::EVENTS) as $event) {
            if (isset($data['events'][$event])) {
                $events[$event] = ['on' => (bool) $data['events'][$event]['on'], 'template' => $data['events'][$event]['template']];
            }
        }
        $this->put('sms', json_encode([
            'enabled' => (bool) $data['enabled'], 'sender_id' => $data['sender_id'] ?? '', 'api_key' => $encrypted, 'events' => $events,
        ], JSON_UNESCAPED_UNICODE));
        Ledger::audit('settings', 'SMS সেটিংস');

        return ['ok' => true];
    }

    public function smsTest(Request $r)
    {
        $this->ownerOnly();
        $mobile = $r->validate(['mobile' => ['required', 'regex:/^01\d{9}$/']])['mobile'];
        if (! Sms::config()['enabled']) {
            Ledger::fail('আগে SMS চালু করে সেভ করুন');
        }
        [$ok, $note] = Sms::send(Sms::number($mobile), 'সার খাতা: পরীক্ষামূলক SMS');
        DB::table('sms_logs')->insert(['mobile' => Sms::number($mobile), 'event' => 'test', 'message' => 'সার খাতা: পরীক্ষামূলক SMS',
            'status' => $ok ? 'sent' : 'failed', 'response' => $note, 'created_at' => now(), 'updated_at' => now()]);

        return ['ok' => $ok, 'note' => $note];
    }

    public function smsBalance()
    {
        $this->ownerOnly();
        if (! Sms::config()['enabled']) {
            Ledger::fail('আগে SMS চালু করুন');
        }

        return ['balance' => Sms::balance()];
    }

    public function smsSend(Request $r)
    {
        $this->ownerOnly();
        $data = $r->validate(['mobile' => ['required', 'regex:/^01\d{9}$/'], 'message' => 'required|string|max:480']);
        if (! Sms::config()['enabled']) {
            Ledger::fail('SMS চালু নেই');
        }
        Sms::queue('manual', $data['mobile'], $data['message']);

        return ['ok' => true];
    }

    public function smsLog()
    {
        $this->ownerOnly();

        return DB::table('sms_logs')->orderByDesc('id')->paginate(50);
    }

    public function smsResend(int $id)
    {
        $this->ownerOnly();
        $log = DB::table('sms_logs')->where(['id' => $id, 'status' => 'failed'])->first();
        if (! $log || $log->message === '(গোপন বার্তা)') {
            Ledger::fail('এই বার্তা আবার পাঠানো যাবে না');
        }
        Sms::queue($log->event, $log->mobile, $log->message, $log->party_id);

        return ['ok' => true];
    }

    public function backups()
    {
        $this->ownerOnly();

        return collect(Storage::disk('local')->files('backups'))->sortDesc()->values()
            ->map(fn ($f) => ['name' => basename($f), 'size_kb' => (int) ceil(Storage::disk('local')->size($f) / 1024)]);
    }

    public function makeBackup()
    {
        $this->ownerOnly();
        Ledger::audit('backup', 'ব্যাকআপ তৈরি');

        return ['name' => Backup::run()];
    }

    public function downloadBackup(string $name)
    {
        $this->ownerOnly();
        abort_unless(preg_match('/^backup-[\d-]+\.sql\.gz$/', $name) && Storage::disk('local')->exists('backups/'.$name), 404);
        Ledger::audit('backup', 'ব্যাকআপ ডাউনলোড');

        return Storage::disk('local')->download('backups/'.$name);
    }

    private const IMPORT = [
        'customers' => ['name', 'mobile', 'address', 'opening_due'],
        'suppliers' => ['name', 'mobile', 'address', 'opening_payable'],
    ];

    public function importTemplate(string $type)
    {
        $this->ownerOnly();
        abort_unless(isset(self::IMPORT[$type]), 404);

        return response("\xEF\xBB\xBF".implode(',', self::IMPORT[$type])."\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=$type.csv",
        ]);
    }

    /** Add customers or suppliers with their opening balances from a CSV saved out of Excel. All rows or none. */
    public function import(Request $r, string $type)
    {
        $this->ownerOnly();
        abort_unless(isset(self::IMPORT[$type]), 404);
        $r->validate(['file' => 'required|file|max:1024']);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($r->file('file')->getRealPath()));
        if (! mb_check_encoding($text, 'UTF-8')) {
            Ledger::fail('ফাইলটি "CSV UTF-8" হিসেবে সেভ করুন', 'file');
        }
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), fgetcsv($stream, escape: '') ?: []);
        if ($header !== self::IMPORT[$type]) {
            Ledger::fail('কলামগুলো টেমপ্লেটের মতো রাখুন: '.implode(', ', self::IMPORT[$type]), 'file');
        }
        $party = $type === 'customers' ? 'customer' : 'supplier';
        $added = $skipped = 0;
        DB::transaction(function () use ($stream, $party, &$added, &$skipped) {
            $line = 1;
            while (($row = fgetcsv($stream, escape: '')) !== false) {
                $line++;
                [$name, $mobile, $address, $opening] = array_map('trim', array_pad($row, 4, ''));
                if ($name === '') {
                    continue;
                }
                // Excel drops the leading zero of phone numbers
                $mobile = preg_replace('/\D/', '', $mobile);
                $mobile = strlen($mobile) === 10 && $mobile[0] === '1' ? '0'.$mobile : $mobile;
                $opening = str_replace(',', '', $opening);
                if (($mobile !== '' && ! preg_match('/^01\d{9}$/', $mobile)) || ($opening !== '' && ! is_numeric($opening))) {
                    Ledger::fail("লাইন $line: মোবাইল বা টাকার ঘর ঠিক নেই", 'file');
                }
                if (DB::table('parties')->where(['type' => $party, 'name' => mb_substr($name, 0, 120), 'mobile' => $mobile ?: null])->exists()) {
                    $skipped++;

                    continue;
                }
                $id = DB::table('parties')->insertGetId(['type' => $party, 'name' => mb_substr($name, 0, 120), 'mobile' => $mobile ?: null,
                    'address' => mb_substr($address, 0, 250) ?: null, 'created_at' => now(), 'updated_at' => now()]);
                Ledger::party($id, Num::paisa($opening ?: 0), 'opening', 'party', $id, now()->toDateString(), 'শুরুর ব্যালান্স');
                $added++;
            }
        });
        Ledger::audit('import', $type, ['note' => "$added জন যোগ"]);

        return ['added' => $added, 'skipped' => $skipped];
    }

    /** Uploaded photos (staff, challan, voucher) live outside the public folder. */
    public function file(Request $r)
    {
        $path = (string) $r->input('path');
        abort_unless(preg_match('~^(photos|purchases|expenses)/[A-Za-z0-9]+\.[a-z]{3,4}$~', $path) && Storage::disk('local')->exists($path), 404);
        if (str_starts_with($path, 'purchases/')) {
            $this->need('purchase', 'reports');
        } elseif (str_starts_with($path, 'expenses/')) {
            $this->need('money', 'reports');
        }

        return Storage::disk('local')->response($path);
    }
}
