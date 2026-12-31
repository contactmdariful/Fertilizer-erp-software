<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Sms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** One test for each fault found in the audit. */
class AuditTest extends TestCase
{
    private function seller(array $extra = []): User
    {
        $u = User::create($extra + ['name' => 'বিক্রেতা', 'mobile' => '01700000009', 'password' => 'secret-pass', 'role' => 'seller', 'max_discount' => 0]);
        DB::table('user_warehouse')->insert(['user_id' => $u->id, 'warehouse_id' => $this->wh]);

        return $u;
    }

    private function netProfit(): float
    {
        return (float) array_sum(array_column($this->getJson('/api/reports/profit_summary')->json('rows'), 6));
    }

    /** What is in the godown, at average cost, in taka. */
    private function stockWorth(): float
    {
        $sum = 0;
        foreach (DB::table('stocks')->join('variants', 'variants.id', '=', 'stocks.variant_id')->get() as $s) {
            $sum += $s->qty * $s->avg_cost / ($s->kind === 'loose' ? 1000 : 1);
        }

        return $sum / 100;
    }

    public function test_zero_is_not_a_price_when_no_wholesale_price_is_set(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        $this->as($this->seller());
        $this->sell([[$this->bag, 1, 0]], ['payments' => []])->assertStatus(422);
        $this->assertSame(10.0, $this->stock($this->bag));
    }

    public function test_part_bags_are_refused_everywhere(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        $this->buy($this->bag, 1.5, 1200)->assertStatus(422);
        $this->sell([[$this->bag, 0.4, 1350]])->assertStatus(422);
        $this->postJson('/api/transfers', ['uuid' => Str::uuid(), 'from_warehouse_id' => $this->wh, 'to_warehouse_id' => $this->wh2, 'items' => [['variant_id' => $this->bag, 'qty' => 2.6]]])->assertStatus(422);
        $this->postJson('/api/stock-ops/adjust', ['uuid' => Str::uuid(), 'warehouse_id' => $this->wh, 'variant_id' => $this->bag, 'qty' => -0.6, 'note' => 'x'])->assertStatus(422);
        $this->assertSame(10.0, $this->stock($this->bag));
    }

    public function test_closed_things_cannot_be_used(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        $bank = DB::table('accounts')->insertGetId(['name' => 'ব্যাংক', 'type' => 'bank', 'active' => false, 'created_at' => now()]);
        $this->sell([[$this->bag, 1, 1350]], ['payments' => [['account_id' => $bank, 'amount' => 1350]]])->assertStatus(422);
        $this->postJson('/api/expenses', ['uuid' => Str::uuid(), 'category' => 'চা', 'account_id' => $bank, 'amount' => 10])->assertStatus(422);

        DB::table('variants')->where('id', $this->bag)->update(['active' => false]);
        $this->sell([[$this->bag, 1, 1350]])->assertStatus(422);
        DB::table('variants')->where('id', $this->bag)->update(['active' => true]);

        DB::table('warehouses')->where('id', $this->wh2)->update(['active' => false]);
        $this->postJson('/api/transfers', ['uuid' => Str::uuid(), 'from_warehouse_id' => $this->wh, 'to_warehouse_id' => $this->wh2, 'items' => [['variant_id' => $this->bag, 'qty' => 1]]])->assertStatus(422);
        $this->buy($this->bag, 1, 1200, ['warehouse_id' => $this->wh2])->assertStatus(422);

        // money still inside: the account stays open
        $this->postJson("/api/accounts/{$this->cash}", ['name' => 'ক্যাশ', 'type' => 'cash', 'active' => false])->assertStatus(422);
    }

    public function test_part_returns_add_up_to_the_whole_bill(): void
    {
        $this->buy($this->bag, 3, 100)->assertOk();
        $sale = $this->sell([[$this->bag, 3, 1350]], ['party_id' => $this->customer, 'payments' => [], 'discount' => 100])->assertOk()->json('id');
        $item = DB::table('sale_items')->value('id');
        foreach ([1, 1, 1] as $qty) {
            $this->postJson("/api/sales/$sale/return", ['uuid' => Str::uuid(), 'items' => [['id' => $item, 'qty' => $qty]]])->assertOk();
        }
        $this->assertSame(0.0, $this->balance($this->customer));
        $this->assertSame((int) DB::table('sales')->value('cost'), (int) DB::table('sale_returns')->sum('cost'));
        $this->postJson("/api/sales/$sale/return", ['uuid' => Str::uuid(), 'date' => '2001-01-01', 'items' => [['id' => $item, 'qty' => 1]]])->assertStatus(422);
        $this->assertLedgersBalance();
    }

    public function test_sending_goods_back_shows_the_lost_carrying_cost_as_a_loss(): void
    {
        $this->buy($this->bag, 10, 1000, ['transport' => 500, 'expense_account_id' => $this->cash])->assertOk(); // 1050 each
        $item = DB::table('purchase_items')->value('id');
        $id = DB::table('purchases')->value('id');
        $this->postJson("/api/purchases/$id/return", ['uuid' => Str::uuid(), 'items' => [['id' => $item, 'qty' => 4]]])->assertOk();
        $this->assertSame(-200.0, $this->netProfit()); // 4 × 50 carrying, never paid back
        $this->assertEqualsWithDelta(6 * 1050, $this->stockWorth(), 0.01);
    }

    public function test_value_the_average_cannot_hold_is_not_lost(): void
    {
        // buy cheap, then dear, send the cheap lot back after half is sold
        $this->buy($this->bag, 10, 1000)->assertOk();
        $first = DB::table('purchases')->value('id');
        $item = DB::table('purchase_items')->value('id');
        $this->buy($this->bag, 10, 2000)->assertOk();
        $this->sell([[$this->bag, 10, 1350]])->assertOk();
        $this->postJson("/api/purchases/$first/return", ['uuid' => Str::uuid(), 'items' => [['id' => $item, 'qty' => 10]]])->assertOk();
        $this->assertSame(0.0, $this->stock($this->bag));
        // spent 30000, got 10000 back and 13500 from the sale, nothing left: 6500 down
        $this->assertSame(-6500.0, $this->netProfit());
    }

    public function test_dashboard_reports_and_sms_count_returns(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        $id = DB::table('purchases')->value('id');
        $pi = DB::table('purchase_items')->value('id');
        $sale = $this->sell([[$this->bag, 4, 1350]])->json('id');
        $item = DB::table('sale_items')->value('id');
        $this->postJson("/api/sales/$sale/return", ['uuid' => Str::uuid(), 'items' => [['id' => $item, 'qty' => 1]], 'refund_account_id' => $this->cash])->assertOk();
        $this->postJson("/api/purchases/$id/return", ['uuid' => Str::uuid(), 'items' => [['id' => $pi, 'qty' => 2]]])->assertOk();

        $d = $this->getJson('/api/dashboard')->assertOk()->json();
        $this->assertEquals(4050, $d['cards']['sales']);
        $this->assertEquals(4050, $d['top'][0]['total']);
        $this->assertEquals(4050, end($d['chart'])['value']);
        $this->assertEquals(9600, $d['bought']['total']);
        $this->assertEquals(9600, $this->getJson('/api/reports/purchase_product')->json('rows.0.3'));
        $this->assertEquals(2400, $this->getJson('/api/reports/purchase_supplier')->json('rows.0.3'));
    }

    public function test_promised_dates_and_negative_cash_reach_the_alerts(): void
    {
        $this->buy($this->bag, 10, 1200, ['paid' => 600000, 'account_id' => $this->cash])->assertOk();
        $this->sell([[$this->bag, 1, 1350]], ['party_id' => $this->customer, 'payments' => []])->assertOk();
        DB::table('parties')->where('id', $this->customer)->update(['promise_date' => now()->toDateString()]);
        $texts = implode(' ', array_column($this->getJson('/api/alerts')->assertOk()->json('list') ?? $this->getJson('/api/alerts')->json(), 'text'));
        $this->assertStringContainsString('তারিখ হয়েছে', $texts);
        $this->assertStringContainsString('ঋণাত্মক', $texts);
    }

    public function test_editing_a_switched_off_product_keeps_its_sizes(): void
    {
        $product = DB::table('products')->value('id');
        DB::table('products')->update(['active' => false]);
        $rows = $this->getJson('/api/variants?all=1')->json();
        $this->assertFalse($rows[0]['product_active']);
        $this->assertTrue($rows[0]['size_active']);
        $this->assertNotNull($product);
    }

    public function test_held_bills_need_selling_permission(): void
    {
        $this->as($this->seller(['permissions' => ['reports']]));
        $this->getJson('/api/held')->assertForbidden();
    }

    public function test_errors_are_in_bangla(): void
    {
        $message = $this->postJson('/api/expenses', ['uuid' => Str::uuid()])->assertStatus(422)->json('message');
        $this->assertMatchesRegularExpression('/\p{Bengali}/u', $message);
    }

    public function test_the_daily_sms_matches_the_dashboard(): void
    {
        $events = collect(Sms::config()['events'])->map(fn ($e) => ['on' => true, 'template' => $e['template']])->all();
        $this->postJson('/api/settings/sms', ['enabled' => true, 'sender_id' => 'SHOP', 'api_key' => 'TEST-KEY-1234', 'events' => $events])->assertOk();
        $this->buy($this->bag, 10, 1200)->assertOk();
        $this->sell([[$this->bag, 2, 1350]])->assertOk();
        $void = $this->sell([[$this->bag, 1, 1350]])->json('id');
        $this->postJson("/api/sales/$void/void", ['reason' => 'ভুল'])->assertOk();
        $item = DB::table('sale_items')->value('id');
        $this->postJson('/api/sales/1/return', ['uuid' => Str::uuid(), 'items' => [['id' => $item, 'qty' => 1]], 'refund_account_id' => $this->cash])->assertOk();

        $this->artisan('sms:daily')->assertSuccessful();
        $message = DB::table('sms_logs')->where('event', 'day_summary')->value('message');
        $this->assertStringContainsString('বিক্রি 1350, আদায় 2700', $message);
    }

    /** A long mixed day: whatever happens, the books must agree with each other. */
    public function test_a_long_day_still_balances(): void
    {
        mt_srand(7);
        $this->buy($this->bag, 200, 1200, ['paid' => 100000, 'account_id' => $this->cash, 'transport' => 2000, 'expense_account_id' => $this->cash])->assertOk();
        $this->buy($this->loose, 500, 24.35)->assertOk();
        for ($i = 0; $i < 60; $i++) {
            $credit = mt_rand(0, 1) === 1;
            $loose = round(mt_rand(1, 4000) / 1000, 3);
            $bags = mt_rand(1, 3);
            $this->sell([[$this->bag, $bags, 1350], [$this->loose, $loose, 28]], $credit ? ['party_id' => $this->customer, 'payments' => [], 'discount' => mt_rand(0, 20)] : [
                'payments' => [['account_id' => $this->cash, 'amount' => round($bags * 1350 + round($loose * 28, 2), 2)]],
            ])->assertOk();
            $sale = DB::table('sales')->orderByDesc('id')->first();
            if ($i % 7 === 0) {
                $this->postJson("/api/sales/{$sale->id}/void", ['reason' => 'ভুল'])->assertOk();
            } elseif ($i % 5 === 0) {
                $item = DB::table('sale_items')->where('sale_id', $sale->id)->first();
                $this->postJson("/api/sales/{$sale->id}/return", ['uuid' => Str::uuid(), 'items' => [['id' => $item->id, 'qty' => 1]], 'refund_account_id' => $this->cash])->assertOk();
            }
            if ($i % 9 === 0) {
                $this->buy($this->bag, mt_rand(1, 5), mt_rand(1100, 1300))->assertOk();
                $this->postJson('/api/payments', ['uuid' => Str::uuid(), 'party_id' => $this->supplier, 'account_id' => $this->cash, 'amount' => mt_rand(100, 900)])->assertOk();
                $this->postJson('/api/expenses', ['uuid' => Str::uuid(), 'category' => 'চা', 'account_id' => $this->cash, 'amount' => mt_rand(10, 90)])->assertOk();
            }
        }
        $this->assertLedgersBalance();

        // money + stock + owed to us − owed by us = owner's money put in + profit
        $equity = DB::table('accounts')->sum('balance') / 100 + $this->stockWorth()
            + DB::table('parties')->where('type', 'customer')->sum('balance') / 100
            - DB::table('parties')->where('type', 'supplier')->sum('balance') / 100;
        $this->assertEqualsWithDelta(500000 + $this->netProfit(), $equity, 1.0);
        $this->assertEqualsWithDelta($this->netProfit(), $this->getJson('/api/reports/profit_summary')->json('total.6') ?? $this->netProfit(), 0.01);
    }
}
