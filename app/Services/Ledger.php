<?php

namespace App\Services;

use App\Support\Num;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that changes stock, party balances and account balances.
 * Every change leaves a row tied to the document that caused it, so voiding a
 * document is just writing the opposite rows (see reverse()).
 * Always call inside a transaction.
 */
class Ledger
{
    public static function fail(string $message, string $field = 'error'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public static function variant(int $id): object
    {
        $v = DB::table('variants')->join('products', 'products.id', '=', 'variants.product_id')
            ->where('variants.id', $id)->select('variants.*', 'products.name as product')->lockForUpdate()->first();
        if (! $v) {
            self::fail('পণ্য পাওয়া যায়নি');
        }
        $v->name = $v->product.' · '.$v->label;

        return $v;
    }

    public static function onHand(int $variantId): int
    {
        return (int) DB::table('stocks')->where('variant_id', $variantId)->sum('qty');
    }

    /** A quantity as typed, in stored units. Bags and packets are whole numbers only. */
    public static function qty(object $v, mixed $input): int
    {
        $units = Num::units($v, $input);
        if ($v->kind === 'pack' && abs((float) $input - $units) > 0.000001) {
            self::fail("{$v->name}: পরিমাণ পূর্ণসংখ্যায় দিন");
        }
        if ($units === 0 && (float) $input != 0.0) {
            self::fail("{$v->name}: পরিমাণ খুব কম");
        }

        return $units;
    }

    /** Move stock in one warehouse; refuses to go below zero. */
    public static function stock(object $v, int $warehouseId, int $qty, int $cost, string $type, string $refType, int $refId, string $date): void
    {
        DB::table('stocks')->insertOrIgnore(['variant_id' => $v->id, 'warehouse_id' => $warehouseId, 'qty' => 0]);
        $row = DB::table('stocks')->where(['variant_id' => $v->id, 'warehouse_id' => $warehouseId])->lockForUpdate()->first();
        $new = $row->qty + $qty;
        if ($new < 0) {
            $unit = $v->kind === 'loose' ? ' কেজি' : 'টি';
            self::fail("{$v->name}: এই গুদামে আছে ".Num::show($v->kind, $row->qty).$unit.', দরকার '.Num::show($v->kind, -$qty).$unit);
        }
        DB::table('stocks')->where('id', $row->id)->update(['qty' => $new]);
        DB::table('stock_moves')->insert([
            'variant_id' => $v->id, 'warehouse_id' => $warehouseId, 'qty' => $qty, 'cost' => $cost, 'type' => $type,
            'ref_type' => $refType, 'ref_id' => $refId, 'date' => $date, 'user_id' => auth()->id(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Fold incoming goods (or remove them, with negative values) into the weighted average cost. Call BEFORE the stock move.
     * Money the average cannot carry (nothing left to hold it, or it would go below zero) is written down as a
     * "revalue" row, so it shows in profit instead of disappearing.
     */
    public static function reaverage(object $v, int $qty, int $value, int $warehouseId, string $refType, int $refId, string $date): void
    {
        $have = self::onHand($v->id);
        $newQty = $have + $qty;
        $scale = $v->kind === 'loose' ? 1000 : 1;
        $expected = $have * (float) $v->avg_cost / $scale + $value;
        if ($newQty > 0) { // with nothing left the last known cost is kept
            $avg = round(max(0, $expected / $newQty * $scale), 4);
            DB::table('variants')->where('id', $v->id)->update(['avg_cost' => $avg]);
            $v->avg_cost = $avg;
        }
        $lost = $newQty <= 0 || $expected < 0 ? (int) round(-$expected) : 0;
        if ($lost !== 0) {
            DB::table('stock_moves')->insert([
                'variant_id' => $v->id, 'warehouse_id' => $warehouseId, 'qty' => 0, 'cost' => $lost, 'type' => 'revalue',
                'ref_type' => $refType, 'ref_id' => $refId, 'date' => $date, 'user_id' => auth()->id(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public static function party(int $partyId, int $amount, string $type, string $refType, int $refId, string $date, ?string $note = null): void
    {
        if ($amount === 0) {
            return;
        }
        DB::table('parties')->where('id', $partyId)->increment('balance', $amount);
        DB::table('party_entries')->insert([
            'party_id' => $partyId, 'date' => $date, 'amount' => $amount, 'type' => $type, 'ref_type' => $refType,
            'ref_id' => $refId, 'note' => $note, 'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function account(int $accountId, int $amount, string $type, string $refType, int $refId, string $date, ?string $note = null): void
    {
        if ($amount === 0) {
            return;
        }
        if (! DB::table('accounts')->where('id', $accountId)->increment('balance', $amount)) {
            self::fail('টাকার অ্যাকাউন্ট পাওয়া যায়নি');
        }
        DB::table('account_entries')->insert([
            'account_id' => $accountId, 'date' => $date, 'amount' => $amount, 'type' => $type, 'ref_type' => $refType,
            'ref_id' => $refId, 'note' => $note, 'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Undo everything a document did to stock, party and account ledgers. */
    public static function reverse(string $refType, int $refId): void
    {
        $where = ['ref_type' => $refType, 'ref_id' => $refId];
        $today = now()->toDateString();
        foreach (DB::table('stock_moves')->where($where)->whereNotIn('type', ['void', 'revalue'])->orderByDesc('id')->get() as $m) {
            $v = self::variant($m->variant_id);
            self::reaverage($v, -$m->qty, -$m->cost, $m->warehouse_id, $refType, $refId, $today); // keep the average cost in step with what comes back or leaves
            self::stock($v, $m->warehouse_id, -$m->qty, -$m->cost, 'void', $refType, $refId, $m->date);
        }
        foreach (DB::table('party_entries')->where($where)->where('type', '!=', 'void')->get() as $e) {
            self::party($e->party_id, -$e->amount, 'void', $refType, $refId, $today, 'বাতিল');
        }
        // Money is given back on the day of cancelling, so a closed day's cash never changes.
        foreach (DB::table('account_entries')->where($where)->where('type', '!=', 'void')->get() as $e) {
            self::account($e->account_id, -$e->amount, 'void', $refType, $refId, $today, 'বাতিল');
        }
    }

    public static function audit(string $action, string $subject, array $detail = []): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(), 'action' => $action, 'subject' => mb_substr($subject, 0, 150),
            'detail' => $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE) : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
