<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Reports;
use App\Services\Sms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccessTest extends TestCase
{
    private function seller(array $extra = []): User
    {
        $u = User::create($extra + ['name' => 'বিক্রেতা', 'mobile' => '01700000002', 'password' => 'secret-pass', 'role' => 'seller']);
        DB::table('user_warehouse')->insert(['user_id' => $u->id, 'warehouse_id' => $this->wh]);

        return $u;
    }

    public function test_seller_cannot_see_cost_or_other_warehouses_or_manage(): void
    {
        $this->buy($this->bag, 5, 1200)->assertOk();
        $this->buy($this->bag, 5, 1200, ['warehouse_id' => $this->wh2])->assertOk();
        $this->as($this->seller());
        $v = $this->getJson('/api/variants')->assertOk()->json('0');
        $this->assertNull($v['avg_cost']);
        $this->assertSame([$this->wh], array_keys($v['stock']));
        $this->assertCount(1, $this->getJson('/api/warehouses')->json());
        $this->sell([[$this->bag, 1, 1350]], ['warehouse_id' => $this->wh2])->assertForbidden();
        foreach (['/api/purchases', '/api/staff', '/api/settings/sms', '/api/backups', '/api/reports/stock_value', '/api/reports/profit_summary',
            '/api/reports/sales_bills', '/api/expenses', "/api/parties/{$this->supplier}", '/api/accounts/1/ledger', '/api/activity', '/api/reports/all.xlsx'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->assertNull($this->getJson('/api/accounts')->json('0.balance'));
        $cards = $this->getJson('/api/dashboard')->assertOk()->json('cards');
        $this->assertArrayNotHasKey('profit', $cards);
        $this->assertArrayNotHasKey('cash', $cards);
        $this->buy($this->bag, 1, 1)->assertForbidden();
        $this->postJson('/api/products', [])->assertForbidden();
        $this->postJson('/api/accounts', [])->assertForbidden();
        $this->postJson('/api/moves', ['uuid' => Str::uuid(), 'type' => 'withdraw', 'from_account_id' => $this->cash, 'amount' => 5])->assertForbidden();
    }

    public function test_seller_limits_on_price_discount_credit_and_void(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        DB::table('parties')->where('id', $this->customer)->update(['credit_limit' => 200000]);
        $this->as($this->seller(['max_discount' => 5000]));
        $this->sell([[$this->bag, 1, 1300]])->assertStatus(422);
        $this->sell([[$this->bag, 1, 1350]], ['discount' => 60, 'payments' => [['account_id' => $this->cash, 'amount' => 1290]]])->assertStatus(422);
        $sale = $this->sell([[$this->bag, 1, 1350]], ['discount' => 50, 'payments' => [['account_id' => $this->cash, 'amount' => 1300]]])->assertOk()->json('id');
        $this->sell([[$this->bag, 2, 1350]], ['party_id' => $this->customer, 'payments' => []])->assertStatus(422);
        $this->postJson("/api/sales/$sale/void", ['reason' => 'ভুল'])->assertForbidden();
        $this->sell([[$this->bag, 1, 1350]], ['date' => now()->addDay()->toDateString()])->assertStatus(422);
    }

    public function test_closed_days_are_locked_for_staff(): void
    {
        $this->buy($this->bag, 10, 1200)->assertOk();
        DB::table('day_closings')->insert(['date' => now()->subDay()->toDateString(), 'account_id' => $this->cash, 'system_amount' => 0, 'counted' => 0, 'user_id' => $this->owner->id]);
        $this->as($this->seller());
        $this->sell([[$this->bag, 1, 1350]], ['date' => now()->subDay()->toDateString()])->assertStatus(422);
        $this->sell([[$this->bag, 1, 1350]])->assertOk();
    }

    public function test_staff_account_life_cycle(): void
    {
        $made = $this->postJson('/api/staff', ['name' => 'রানা', 'mobile' => '01733333333', 'role' => 'seller', 'warehouse_ids' => [$this->wh]])->assertOk()->json();
        $this->app['auth']->forgetGuards();
        $login = $this->withoutToken()->postJson('/api/login', ['mobile' => '01733333333', 'password' => $made['password']])->assertOk()->json();
        $this->app['auth']->forgetGuards();
        $this->withToken($login['token'])->getJson('/api/variants')->assertForbidden()->assertJson(['code' => 'change_password']);
        $this->postJson('/api/profile/password', ['current' => $made['password'], 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])->assertOk();
        $this->getJson('/api/variants')->assertOk();
        $this->postJson('/api/profile/mobile', ['mobile' => '01700000001', 'password' => 'brand-new-pass'])->assertStatus(422);
        $this->postJson('/api/profile/mobile', ['mobile' => '01744444444', 'password' => 'wrong-pass'])->assertStatus(422);
        $this->postJson('/api/profile/mobile', ['mobile' => '01744444444', 'password' => 'brand-new-pass'])->assertOk();
        $this->as($this->owner)->postJson("/api/staff/{$made['id']}/disable")->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($login['token'])->getJson('/api/me')->assertUnauthorized();
        $this->withoutToken()->postJson('/api/login', ['mobile' => '01744444444', 'password' => 'brand-new-pass'])->assertStatus(422);
    }

    public function test_login_is_rate_limited(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['mobile' => '01700000001', 'password' => 'nope'])->assertStatus(422);
        }
        $this->postJson('/api/login', ['mobile' => '01700000001', 'password' => 'secret-pass'])->assertStatus(422);
    }

    public function test_nothing_is_sent_while_sms_is_off(): void
    {
        Http::fake();
        $this->buy($this->bag, 10, 1200)->assertOk();
        $this->sell([[$this->bag, 1, 1350]], ['party_id' => $this->customer, 'payments' => []])->assertOk();
        $this->postJson('/api/payments', ['uuid' => Str::uuid(), 'party_id' => $this->customer, 'account_id' => $this->cash, 'amount' => 100])->assertOk();
        Sms::flush();
        $this->artisan('sms:send');
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('sms_logs')->count());
    }

    public function test_sms_follows_the_switches_and_hides_the_key(): void
    {
        Http::fake(['*' => Http::response(['response_code' => 202, 'success_message' => 'ok'])]);
        $events = collect(Sms::config()['events'])->map(fn ($e) => ['on' => $e['on'], 'template' => $e['template']])->all();
        $events['collection']['on'] = false;
        $this->postJson('/api/settings/sms', ['enabled' => true, 'sender_id' => 'SHOP', 'api_key' => 'TEST-KEY-1234', 'events' => $events])->assertOk();
        $this->assertStringNotContainsString('TEST-KEY', DB::table('settings')->where('key', 'sms')->value('value'));
        $this->assertSame('••••1234', $this->getJson('/api/settings/sms')->json('api_key_hint'));
        $this->buy($this->bag, 10, 1200)->assertOk();
        $this->sell([[$this->bag, 1, 1350]], ['party_id' => $this->customer, 'payments' => []])->assertOk();
        $this->postJson('/api/payments', ['uuid' => Str::uuid(), 'party_id' => $this->customer, 'account_id' => $this->cash, 'amount' => 100])->assertOk();
        $this->assertSame(['credit_sale'], DB::table('sms_logs')->pluck('event')->all());
        $this->assertSame(1, Sms::flush());
        Http::assertSent(fn ($r) => $r['number'] === '8801711111111' && str_contains($r['message'], '1350') && $r['api_key'] === 'TEST-KEY-1234');
    }

    public function test_every_report_runs_and_exports(): void
    {
        $this->buy($this->bag, 10, 1200, ['paid' => 100, 'account_id' => $this->cash])->assertOk();
        $this->sell([[$this->bag, 2, 1350]], ['party_id' => $this->customer, 'payments' => [['account_id' => $this->cash, 'amount' => 100]]])->assertOk();
        foreach (array_keys(Reports::LIST) as $key) {
            $query = str_starts_with($key, 'statement_') ? '?party_id='.($key === 'statement_customer' ? $this->customer : $this->supplier) : '';
            $this->getJson("/api/reports/$key$query")->assertOk()->assertJsonStructure(['title', 'columns', 'rows']);
            $pdf = $this->get("/api/reports/$key/pdf$query");
            $pdf->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent(), $key);
            $this->get("/api/reports/$key/xlsx$query")->assertOk();
        }
        $all = $this->get('/api/reports/all.xlsx')->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($all->baseResponse->getFile()->getPathname()));
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertNotFalse(simplexml_load_string($zip->getFromIndex($i)), $zip->getNameIndex($i));
        }
    }

    public function test_backup_and_csv_import(): void
    {
        $name = $this->postJson('/api/backups')->assertOk()->json('name');
        $this->get("/api/backups/$name")->assertOk();
        $this->getJson('/api/backups/..%2F.env')->assertNotFound();
        $csv = "\xEF\xBB\xBFname,mobile,address,opening_due\nরহিম,1755555555,বাজার,\"2,500\"\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('c.csv', $csv);
        $this->post('/api/import/customers', ['file' => $file], ['Accept' => 'application/json'])->assertOk()->assertJson(['added' => 1]);
        $this->assertSame(250000, (int) DB::table('parties')->where('mobile', '01755555555')->value('balance'));
    }

    public function test_target_credit_limit_new_price_and_dashboard_panels(): void
    {
        $this->postJson('/api/settings/alerts', ['sales_target' => 10000, 'default_credit_limit' => 500])->assertOk();
        $this->assertEquals(10000, $this->getJson('/api/me')->json('app.sales_target'));

        $id = $this->postJson('/api/parties', ['type' => 'customer', 'name' => 'নতুন'])->assertOk()->json('id');
        $this->assertEquals(50000, DB::table('parties')->where('id', $id)->value('credit_limit'));

        $this->buy($this->bag, 10, 1200, ['items' => [['variant_id' => $this->bag, 'qty' => 10, 'price' => 1200, 'sale_price' => 1400]]])->assertOk();
        $this->assertEquals(140000, DB::table('variants')->where('id', $this->bag)->value('sale_price'));

        $this->sell([[$this->bag, 2, 1400]], ['party_id' => $id, 'payments' => [['account_id' => $this->cash, 'amount' => 1800]]])->assertOk();
        $data = $this->getJson('/api/dashboard')->assertOk()->json();
        $this->assertEquals(2800, $data['month']['sales']);
        $this->assertEquals(10000, $data['month']['target']);
        $this->assertSame(1, $data['bought']['count']);
        $this->assertEquals(1800, $data['by_account'][0]['total']);
        $this->assertEquals(1800, $data['chart'][13]['collected']);
        $this->assertTrue($data['reminders'][0]['over']);
        $this->assertNotEmpty($data['staff']);
        $this->assertNotEmpty($data['by_product']);
        $this->assertNotEmpty($this->getJson('/api/alerts')->assertOk()->json());

        $this->as($this->seller())->postJson('/api/settings/alerts', ['sales_target' => 1])->assertForbidden();
        $mine = $this->getJson('/api/dashboard')->assertOk()->json();
        $this->assertNull($mine['month']);
        $this->assertNull($mine['bought']);
        $this->assertSame([], $mine['staff']);
    }
}
