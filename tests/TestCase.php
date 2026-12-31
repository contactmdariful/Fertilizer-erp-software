<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected int $wh;

    protected int $wh2;

    protected int $cash;

    protected int $bag;

    protected int $loose;

    protected int $packet;

    protected int $customer;

    protected int $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::create(['name' => 'মালিক', 'mobile' => '01700000001', 'password' => 'secret-pass', 'role' => 'owner']);
        $this->wh = DB::table('warehouses')->insertGetId(['name' => 'প্রধান', 'created_at' => now()]);
        $this->wh2 = DB::table('warehouses')->insertGetId(['name' => 'দ্বিতীয়', 'created_at' => now()]);
        $this->cash = DB::table('accounts')->insertGetId(['name' => 'ক্যাশ', 'type' => 'cash', 'created_at' => now()]);
        $this->as($this->owner);
        $this->postJson('/api/products', ['name' => 'ইউরিয়া', 'variants' => [
            ['label' => '50 কেজি', 'kind' => 'pack', 'weight_kg' => 50, 'sale_price' => 1350],
            ['label' => 'খোলা', 'kind' => 'loose', 'sale_price' => 28],
            ['label' => '5 কেজি', 'kind' => 'pack', 'weight_kg' => 5, 'sale_price' => 150],
        ]])->assertOk();
        [$this->bag, $this->loose, $this->packet] = DB::table('variants')->orderBy('id')->pluck('id')->all();
        $this->customer = $this->postJson('/api/parties', ['type' => 'customer', 'name' => 'করিম', 'mobile' => '01711111111'])->json('id');
        $this->supplier = $this->postJson('/api/parties', ['type' => 'supplier', 'name' => 'ডিলার', 'mobile' => '01722222222'])->json('id');
        // money to work with
        $this->postJson('/api/moves', ['uuid' => Str::uuid(), 'type' => 'deposit', 'to_account_id' => $this->cash, 'amount' => 500000])->assertOk();
    }

    protected function as(User $user): static
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($user->createToken('test')->plainTextToken);

        return $this;
    }

    protected function buy(int $variant, float $qty, float $price, array $extra = [])
    {
        return $this->postJson('/api/purchases', $extra + [
            'uuid' => Str::uuid(), 'party_id' => $this->supplier, 'warehouse_id' => $this->wh,
            'items' => [['variant_id' => $variant, 'qty' => $qty, 'price' => $price]],
        ]);
    }

    protected function sell(array $items, array $extra = [])
    {
        return $this->postJson('/api/sales', $extra + [
            'uuid' => (string) Str::uuid(), 'warehouse_id' => $this->wh,
            'items' => array_map(fn ($i) => ['variant_id' => $i[0], 'qty' => $i[1], 'price' => $i[2]], $items),
            'payments' => [['account_id' => $this->cash, 'amount' => array_sum(array_map(fn ($i) => $i[1] * $i[2], $items))]],
        ]);
    }

    protected function stock(int $variant, ?int $warehouse = null): float
    {
        $kind = DB::table('variants')->where('id', $variant)->value('kind');
        $q = (int) DB::table('stocks')->where(['variant_id' => $variant, 'warehouse_id' => $warehouse ?? $this->wh])->value('qty');

        return $kind === 'loose' ? $q / 1000 : $q;
    }

    protected function balance(int $party): float
    {
        return DB::table('parties')->where('id', $party)->value('balance') / 100;
    }

    protected function money(?int $account = null): float
    {
        return DB::table('accounts')->where('id', $account ?? $this->cash)->value('balance') / 100;
    }

    /** Every cached balance must equal the sum of its ledger. */
    protected function assertLedgersBalance(): void
    {
        foreach (DB::table('accounts')->get() as $a) {
            $this->assertSame((int) $a->balance, (int) DB::table('account_entries')->where('account_id', $a->id)->sum('amount'), "account $a->id");
        }
        foreach (DB::table('parties')->get() as $p) {
            $this->assertSame((int) $p->balance, (int) DB::table('party_entries')->where('party_id', $p->id)->sum('amount'), "party $p->id");
        }
        foreach (DB::table('stocks')->get() as $s) {
            $this->assertSame((int) $s->qty, (int) DB::table('stock_moves')->where(['variant_id' => $s->variant_id, 'warehouse_id' => $s->warehouse_id])->sum('qty'));
            $this->assertGreaterThanOrEqual(0, (int) $s->qty);
        }
    }
}
