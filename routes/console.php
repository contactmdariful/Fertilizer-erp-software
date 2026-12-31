<?php

use App\Models\User;
use App\Services\Backup;
use App\Services\Sms;
use App\Support\Num;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

/*
| app:install creates the first owner, warehouse and accounts. It never changes an existing owner
| unless --reset-password is given. Values come from the environment so they never appear in logs.
*/
Artisan::command('app:install {--reset-password}', function () {
    $mobile = (string) env('OWNER_MOBILE');
    $password = (string) env('OWNER_PASSWORD');
    $owner = User::where('role', 'owner')->first();

    if (! $owner) {
        if (! preg_match('/^01\d{9}$/', $mobile) || strlen($password) < 8) {
            $this->error('Set OWNER_MOBILE (11 digits) and OWNER_PASSWORD (8+ characters).');

            return 1;
        }
        User::create(['name' => (string) env('OWNER_NAME', 'মালিক'), 'mobile' => $mobile, 'password' => $password, 'role' => 'owner']);
        $this->info('Owner created.');
    } elseif ($this->option('reset-password')) {
        if (strlen($password) < 8) {
            $this->error('Set OWNER_PASSWORD (8+ characters).');

            return 1;
        }
        $owner->update(['password' => $password, 'active' => true, 'must_change_password' => true] + ($mobile ? ['mobile' => $mobile] : []));
        $owner->tokens()->delete();
        $this->info('Owner password reset.');
    }

    if (! DB::table('warehouses')->exists()) {
        DB::table('warehouses')->insert(['name' => 'প্রধান গুদাম', 'created_at' => now(), 'updated_at' => now()]);
    }
    if (! DB::table('accounts')->exists()) {
        foreach (['ক্যাশ' => 'cash', 'বিকাশ' => 'bkash', 'ব্যাংক' => 'bank'] as $name => $type) {
            DB::table('accounts')->insert(['name' => $name, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    return 0;
})->purpose('Create the first owner and default records');

Artisan::command('sms:send', function () {
    // messages stuck mid-send (request died) are not retried blindly, to avoid sending twice
    DB::table('sms_logs')->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))
        ->update(['status' => 'failed', 'response' => 'উত্তর পাওয়া যায়নি']);
    $this->info('Sent: '.Sms::flush());
})->purpose('Send queued SMS');

Artisan::command('sms:daily', function () {
    $owner = User::where('role', 'owner')->first();
    if (! $owner || ! Sms::config()['enabled']) {
        return;
    }
    $today = now()->toDateString();
    // the same figures the dashboard shows: returns taken off, cancelled money not counted
    $sales = DB::table('sales')->where(['status' => 'active'])->whereDate('date', $today);
    $returned = (int) DB::table('sale_returns')->whereDate('date', $today)->sum('total');
    $customerPayments = DB::table('payments')->join('parties', 'parties.id', '=', 'payments.party_id')->where('parties.type', 'customer')->select('payments.id');
    $collected = DB::table('account_entries')->whereDate('date', $today)->whereIn('type', ['sale', 'collection', 'void'])
        ->where(fn ($q) => $q->where('ref_type', 'sale')->orWhere(fn ($p) => $p->where('ref_type', 'payment')->whereIn('ref_id', $customerPayments)))
        ->sum('amount');
    Sms::notify('day_summary', $owner->mobile, [
        'amount' => Num::tk((int) (clone $sales)->sum('total') - $returned),
        'due' => Num::tk((clone $sales)->sum(DB::raw('total - paid'))),
        'collected' => Num::tk($collected),
    ]);
    $low = DB::table('variants')->join('products', 'products.id', '=', 'variants.product_id')->where('variants.active', true)->where('low_stock', '>', 0)
        ->select('variants.id', 'variants.label', 'variants.low_stock', 'products.name')->get()
        ->filter(fn ($v) => (int) DB::table('stocks')->where('variant_id', $v->id)->sum('qty') <= $v->low_stock)
        ->map(fn ($v) => $v->name.' '.$v->label);
    if ($low->isNotEmpty()) {
        Sms::notify('low_stock', $owner->mobile, ['items' => $low->take(8)->implode(', ')]);
    }
    Sms::flush();
})->purpose('Send the owner the day summary and low stock SMS');

Artisan::command('backup:db', function () {
    $this->info(Backup::run());
})->purpose('Back up the database');

Schedule::command('sms:send')->everyMinute()->withoutOverlapping();
Schedule::command('sms:daily')->dailyAt('21:30');
Schedule::command('backup:db')->dailyAt('02:30');
Schedule::command('sanctum:prune-expired --hours=24')->daily();
