<?php

namespace Tests\Feature;

use App\Services\Reports;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    public function test_buy_sell_return_keeps_stock_and_profit_right(): void
    {
        $this->buy($this->bag, 100, 1200, ['paid' => 50000, 'account_id' => $this->cash])->assertOk();
        $this->assertSame(70000.0, $this->balance($this->supplier));
        $sale = $this->sell([[$this->bag, 4, 1350]])->assertOk()->json('id');
        $item = DB::table('sale_items')->value('id');
        $this->postJson("/api/sales/$sale/return", ['uuid' => Str::uuid(), 'items' => [['id' => $item, 'qty' => 1]], 'refund_account_id' => $this->cash])->assertOk();

        $this->assertSame(97.0, $this->stock($this->bag));
        foreach (['stock_current', 'stock_warehouse', 'stock_value'] as $key) {
            $row = $this->getJson("/api/reports/$key")->assertOk()->json('rows.0');
            $this->assertContains(97.0, array_map(fn ($v) => is_int($v) ? (float) $v : $v, $row), $key);
        }
        $profit = $this->getJson('/api/reports/profit_summary')->json('rows.0');
        $this->assertEquals([4050, 3600, 450, 0, 0, 450], array_slice($profit, 1));
        $this->assertSame(500000 - 50000 + 5400 - 1350.0, $this->money());
        $this->assertLedgersBalance();
    }

    public function test_credit_sale_and_collection(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        $this->sell([[$this->bag, 4, 1250]], ['party_id' => $this->customer, 'payments' => []])->assertOk();
        $this->assertSame(5000.0, $this->balance($this->customer));
        $this->postJson('/api/payments', ['uuid' => Str::uuid(), 'party_id' => $this->customer, 'account_id' => $this->cash, 'amount' => 2000])->assertOk();

        $this->assertSame(3000.0, $this->balance($this->customer));
        $this->assertEquals(3000, $this->getJson('/api/dashboard')->json('cards.customer_due'));
        $this->assertEquals(3000, $this->getJson('/api/reports/due_customers')->json('rows.0.3'));
        $this->assertEquals(3000, $this->getJson('/api/reports/due_aging')->json('rows.0.2'));
        $statement = $this->getJson("/api/reports/statement_customer?party_id={$this->customer}")->json('rows');
        $this->assertEquals(3000, end($statement)[4]);
        $this->assertEquals(2000, $this->getJson('/api/dashboard')->json('cards.collection'));
        $this->assertLedgersBalance();
    }

    public function test_void_restores_stock_due_cash_and_average_cost(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        $sale = $this->sell([[$this->bag, 4, 1350]], ['party_id' => $this->customer, 'payments' => [['account_id' => $this->cash, 'amount' => 1000]]])->json('id');
        $this->buy($this->bag, 6, 1500)->assertOk();
        $cash = $this->money();
        $this->postJson("/api/sales/$sale/void", ['reason' => 'ভুল বিল'])->assertOk();
        $this->assertSame(16.0, $this->stock($this->bag));
        $this->assertSame(0.0, $this->balance($this->customer));
        $this->assertSame($cash - 1000, $this->money());
        // (10×1200 + 6×1500) / 16
        $this->assertEqualsWithDelta(131250, (float) DB::table('variants')->where('id', $this->bag)->value('avg_cost'), 1);
        $this->postJson("/api/sales/$sale/void", ['reason' => 'আবার'])->assertStatus(422);
        $this->assertLedgersBalance();
    }

    public function test_the_same_request_twice_writes_once(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        $uuid = (string) Str::uuid();
        $first = $this->sell([[$this->bag, 2, 1350]], ['uuid' => $uuid])->assertOk()->json('id');
        $again = $this->sell([[$this->bag, 2, 1350]], ['uuid' => $uuid])->assertOk();
        $this->assertSame($first, $again->json('id'));
        $this->assertTrue($again->json('repeated'));
        $this->assertSame(8.0, $this->stock($this->bag));
        $this->assertSame(1, DB::table('sales')->count());
    }

    public function test_no_overselling_and_a_failed_bill_leaves_nothing(): void
    {
        $this->buy($this->bag, 3, 1200)->assertOk();
        $this->buy($this->loose, 10, 25)->assertOk();
        $cash = $this->money();
        $this->sell([[$this->loose, 5, 28], [$this->bag, 4, 1350]])->assertStatus(422);
        $this->assertSame(10.0, $this->stock($this->loose));
        $this->assertSame($cash, $this->money());
        $this->assertSame(0, DB::table('sales')->count());
        $this->sell([[$this->bag, 1.5, 1350]])->assertStatus(422);
        $this->sell([[$this->loose, 2.5, 28]])->assertOk();
        $this->assertSame(7.5, $this->stock($this->loose));
        $this->assertLedgersBalance();
    }

    public function test_walk_in_cannot_owe(): void
    {
        $this->buy($this->bag, 3, 1200)->assertOk();
        $this->sell([[$this->bag, 1, 1350]], ['payments' => []])->assertStatus(422);
    }

    public function test_transport_is_part_of_cost_not_of_supplier_due(): void
    {
        $this->buy($this->bag, 10, 1200, ['transport' => 500, 'expense_account_id' => $this->cash])->assertOk();
        $this->assertSame(12000.0, $this->balance($this->supplier));
        $this->assertSame(499500.0, $this->money());
        $this->assertSame(125000.0, (float) DB::table('variants')->where('id', $this->bag)->value('avg_cost'));
    }

    public function test_purchase_void_and_return(): void
    {
        $id = $this->buy($this->bag, 10, 1200)->json('id');
        $this->buy($this->bag, 10, 1400)->assertOk();
        $item = DB::table('purchase_items')->where('purchase_id', $id)->value('id');
        $this->postJson("/api/purchases/$id/return", ['uuid' => Str::uuid(), 'items' => [['id' => $item, 'qty' => 5]]])->assertOk();
        $this->assertSame(15.0, $this->stock($this->bag));
        $this->assertSame(20000.0, $this->balance($this->supplier));
        $this->postJson("/api/purchases/$id/void", ['reason' => 'ভুল'])->assertStatus(422);
        $second = DB::table('purchases')->max('id');
        $this->postJson("/api/purchases/$second/void", ['reason' => 'ভুল'])->assertOk();
        $this->assertSame(5.0, $this->stock($this->bag));
        $this->assertSame(6000.0, $this->balance($this->supplier));
        $this->assertEqualsWithDelta(120000, (float) DB::table('variants')->where('id', $this->bag)->value('avg_cost'), 1);
        $this->assertLedgersBalance();
    }

    public function test_cannot_void_a_purchase_already_sold(): void
    {
        $id = $this->buy($this->bag, 2, 1200)->json('id');
        $this->sell([[$this->bag, 2, 1350]])->assertOk();
        $this->postJson("/api/purchases/$id/void", ['reason' => 'ভুল'])->assertStatus(422);
        $this->assertSame(2400.0, $this->balance($this->supplier));
        $this->assertLedgersBalance();
    }

    public function test_transfer_repack_and_adjust(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        $t = $this->postJson('/api/transfers', ['uuid' => Str::uuid(), 'from_warehouse_id' => $this->wh, 'to_warehouse_id' => $this->wh2, 'items' => [['variant_id' => $this->bag, 'qty' => 4]]])->json('id');
        $this->assertSame(6.0, $this->stock($this->bag));
        $this->assertSame(0.0, $this->stock($this->bag, $this->wh2));
        $line = DB::table('transfer_items')->value('id');
        $this->postJson("/api/transfers/$t/receive", ['items' => [['id' => $line, 'qty' => 3]]])->assertStatus(422); // reason needed
        $this->postJson("/api/transfers/$t/receive", ['items' => [['id' => $line, 'qty' => 3]], 'note' => 'এক বস্তা ভেজা'])->assertOk();
        $this->assertSame(3.0, $this->stock($this->bag, $this->wh2));
        $this->postJson("/api/transfers/$t/receive", [])->assertStatus(422);

        $this->postJson('/api/stock-ops/repack', ['uuid' => Str::uuid(), 'warehouse_id' => $this->wh, 'from_variant_id' => $this->bag, 'to_variant_id' => $this->loose, 'from_qty' => 1, 'to_qty' => 51])->assertStatus(422);
        $this->postJson('/api/stock-ops/repack', ['uuid' => Str::uuid(), 'warehouse_id' => $this->wh, 'from_variant_id' => $this->bag, 'to_variant_id' => $this->loose, 'from_qty' => 1, 'to_qty' => 50])->assertOk();
        $this->assertSame(50.0, $this->stock($this->loose));
        $this->assertEqualsWithDelta(2400, (float) DB::table('variants')->where('id', $this->loose)->value('avg_cost'), 0.1);

        $this->postJson('/api/stock-ops/adjust', ['uuid' => Str::uuid(), 'type' => 'adjust', 'warehouse_id' => $this->wh, 'variant_id' => $this->bag, 'qty' => -1, 'note' => 'ছেঁড়া'])->assertOk();
        $profit = $this->getJson('/api/reports/profit_summary')->json('rows.0');
        $this->assertEquals(-2400, $profit[5]); // one bag short on the way, one torn
        $this->assertLedgersBalance();
    }

    public function test_cancelled_transfer_returns_stock(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        $t = $this->postJson('/api/transfers', ['uuid' => Str::uuid(), 'from_warehouse_id' => $this->wh, 'to_warehouse_id' => $this->wh2, 'items' => [['variant_id' => $this->bag, 'qty' => 4]]])->json('id');
        $this->postJson("/api/transfers/$t/cancel")->assertOk();
        $this->assertSame(10.0, $this->stock($this->bag));
        $this->assertLedgersBalance();
    }

    public function test_expense_payment_void_and_day_close(): void
    {
        $this->buy($this->bag, 1, 1000)->assertOk();
        $p = $this->postJson('/api/payments', ['uuid' => Str::uuid(), 'party_id' => $this->supplier, 'account_id' => $this->cash, 'amount' => 600])->json('id');
        $e = $this->postJson('/api/expenses', ['uuid' => Str::uuid(), 'category' => 'ভাড়া', 'account_id' => $this->cash, 'amount' => 300])->json('id');
        $this->assertSame(499100.0, $this->money());
        $this->postJson("/api/payments/$p/void", ['reason' => 'ভুল'])->assertOk();
        $this->postJson("/api/expenses/$e/void", ['reason' => 'ভুল'])->assertOk();
        $this->assertSame(500000.0, $this->money());
        $this->assertSame(1000.0, $this->balance($this->supplier));
        $this->postJson('/api/closings', ['account_id' => $this->cash, 'counted' => 499900])->assertStatus(422);
        $this->postJson('/api/closings', ['account_id' => $this->cash, 'counted' => 499900, 'note' => 'খুচরা কম'])->assertOk();
        $this->assertSame(499900.0, $this->money());
        $this->postJson('/api/closings', ['account_id' => $this->cash, 'counted' => 499900])->assertStatus(422);
        $this->assertLedgersBalance();
    }

    public function test_aging_splits_oldest_first(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        $this->sell([[$this->bag, 1, 1350]], ['party_id' => $this->customer, 'payments' => [], 'date' => now()->subDays(100)->toDateString()])->assertOk();
        $this->sell([[$this->bag, 2, 1350]], ['party_id' => $this->customer, 'payments' => []])->assertOk();
        $this->postJson('/api/payments', ['uuid' => Str::uuid(), 'party_id' => $this->customer, 'account_id' => $this->cash, 'amount' => 1000])->assertOk();
        $this->assertSame([270000, 0, 0, 35000], Reports::aging($this->customer, 305000));
    }
}
