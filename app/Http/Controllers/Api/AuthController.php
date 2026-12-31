<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Sms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function login(Request $r)
    {
        $data = $r->validate(['mobile' => 'required|string|max:20', 'password' => 'required|string|max:200', 'device' => 'nullable|string|max:100']);
        $key = 'login:'.$data['mobile'].'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            Ledger::fail('অনেকবার ভুল হয়েছে। '.ceil(RateLimiter::availableIn($key) / 60).' মিনিট পরে চেষ্টা করুন।', 'mobile');
        }
        $user = User::where('mobile', $data['mobile'])->first();
        if (! $user || ! $user->active || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 600);
            Ledger::fail('মোবাইল নম্বর বা পাসওয়ার্ড ভুল', 'mobile');
        }
        RateLimiter::clear($key);
        $token = $user->createToken($data['device'] ?? 'ব্রাউজার', ['*'], now()->addDays(60))->plainTextToken;
        auth()->setUser($user);
        Ledger::audit('login', $user->name);

        return ['token' => $token, 'user' => $user->profile()];
    }

    public function me_()
    {
        return ['user' => $this->me()->profile(), 'app' => $this->appInfo()];
    }

    private function appInfo(): array
    {
        $s = DB::table('settings')->pluck('value', 'key');

        return [
            'sales_target' => (float) ($s['sales_target'] ?? 0), 'default_credit_limit' => (float) ($s['default_credit_limit'] ?? 0),
            'shop_name' => $s['shop_name'] ?? 'সার খাতা', 'shop_address' => $s['shop_address'] ?? '',
            'shop_mobile' => $s['shop_mobile'] ?? '', 'memo_footer' => $s['memo_footer'] ?? '',
            'memo_size' => $s['memo_size'] ?? '80', 'sms_enabled' => Sms::config()['enabled'],
            'permissions' => User::PERMISSIONS,
        ];
    }

    public function logout(Request $r)
    {
        $r->user()->currentAccessToken()->delete();

        return ['ok' => true];
    }

    public function updateProfile(Request $r)
    {
        $data = $r->validate(['name' => 'required|string|max:100', 'email' => 'nullable|email|max:150', 'photo' => 'nullable|image|max:3072']);
        $u = $this->me();
        $u->name = $data['name'];
        $u->email = $data['email'] ?? null;
        if ($r->hasFile('photo')) {
            $u->photo = $this->storeImage($r->file('photo'), 'photos');
        }
        $u->save();

        return ['user' => $u->profile()];
    }

    public function changeMobile(Request $r)
    {
        $data = $r->validate(
            ['mobile' => ['required', 'regex:/^01\d{9}$/', 'unique:users,mobile,'.$this->me()->id], 'password' => 'required|current_password:sanctum'],
            ['mobile.unique' => 'এই নম্বর অন্য একজন ব্যবহার করছেন']
        );
        Ledger::audit('mobile_changed', $this->me()->name, ['from' => $this->me()->mobile, 'to' => $data['mobile']]);
        $this->me()->update(['mobile' => $data['mobile']]);

        return ['user' => $this->me()->profile()];
    }

    public function changePassword(Request $r)
    {
        $data = $r->validate(['current' => 'required|current_password:sanctum', 'password' => 'required|string|min:8|confirmed|different:current']);
        $this->me()->update(['password' => $data['password'], 'must_change_password' => false]);
        $this->me()->tokens()->where('id', '!=', $r->user()->currentAccessToken()->id)->delete();
        Ledger::audit('password_changed', $this->me()->name);

        return ['user' => $this->me()->profile()];
    }

    public function devices(Request $r)
    {
        $current = $r->user()->currentAccessToken()->id;

        return $this->me()->tokens()->latest('last_used_at')->get()->map(fn ($t) => [
            'id' => $t->id, 'name' => $t->name, 'current' => $t->id === $current,
            'last_used_at' => ($t->last_used_at ?? $t->created_at)?->format('d/m/Y h:i A'),
        ]);
    }

    public function removeDevice(int $id)
    {
        $this->me()->tokens()->where('id', $id)->delete();

        return ['ok' => true];
    }

    /** Password reset by SMS code; only works while the shop's SMS is switched on. */
    public function forgot(Request $r)
    {
        $mobile = $r->validate(['mobile' => ['required', 'regex:/^01\d{9}$/']])['mobile'];
        if (! Sms::config()['enabled']) {
            Ledger::fail('SMS চালু নেই। মালিক স্টাফ পাতা থেকে পাসওয়ার্ড রিসেট করে দিতে পারবেন।', 'mobile');
        }
        $key = 'forgot:'.$mobile;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            Ledger::fail('পরে আবার চেষ্টা করুন', 'mobile');
        }
        RateLimiter::hit($key, 900);
        if (User::where(['mobile' => $mobile, 'active' => true])->exists()) {
            $code = (string) random_int(100000, 999999);
            Cache::put('otp:'.$mobile, ['hash' => Hash::make($code), 'tries' => 0, 'until' => now()->addMinutes(10)->timestamp], now()->addMinutes(10));
            Sms::queue('otp', $mobile, "পাসওয়ার্ড রিসেট কোড: {$code} (10 মিনিট)");
        }

        return ['ok' => true]; // same answer whether or not the number exists
    }

    public function reset(Request $r)
    {
        $data = $r->validate(['mobile' => 'required|string|max:20', 'code' => 'required|digits:6', 'password' => 'required|string|min:8|confirmed']);
        $key = 'otp:'.$data['mobile'];
        $otp = Cache::get($key);
        if (! $otp || $otp['tries'] >= 5 || $otp['until'] < time() || ! Hash::check($data['code'], $otp['hash'])) {
            if ($otp) {
                $otp['tries']++;
                Cache::put($key, $otp, max(1, $otp['until'] - time()));
            }
            Ledger::fail('কোড ভুল বা মেয়াদ শেষ', 'code');
        }
        $user = User::where(['mobile' => $data['mobile'], 'active' => true])->firstOrFail();
        $user->update(['password' => $data['password'], 'must_change_password' => false]);
        $user->tokens()->delete();
        Cache::forget($key);

        return ['ok' => true];
    }
}
