<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Sms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Owner only. */
class StaffController extends Controller
{
    public function index()
    {
        $this->ownerOnly();
        $houses = DB::table('user_warehouse')->get()->groupBy('user_id');

        return User::orderBy('id')->get()->map(fn (User $u) => $u->profile() + [
            'active' => $u->active, 'assigned' => ($houses[$u->id] ?? collect())->pluck('warehouse_id')->values(),
            'last_seen' => $u->tokens()->max('last_used_at'),
        ]);
    }

    private function rules(?int $id = null): array
    {
        return [
            'name' => 'required|string|max:100',
            'mobile' => ['required', 'regex:/^01\d{9}$/', 'unique:users,mobile'.($id ? ','.$id : '')],
            'email' => 'nullable|email|max:150',
            'role' => 'required|in:manager,seller',
            'warehouse_ids' => 'array|required_if:role,seller',
            'warehouse_ids.*' => 'exists:warehouses,id',
            'permissions' => 'array',
            'permissions.*' => 'in:'.implode(',', array_keys(User::PERMISSIONS)),
            'max_discount' => 'nullable|numeric|min:0|max:10000000',
        ];
    }

    private const MESSAGES = ['mobile.unique' => 'এই নম্বরে আগে থেকেই অ্যাকাউন্ট আছে', 'mobile.regex' => '11 সংখ্যার মোবাইল নম্বর দিন', 'warehouse_ids.required_if' => 'বিক্রেতা কোন গুদামে কাজ করবে তা বাছুন'];

    private function tempPassword(): string
    {
        return Str::lower(Str::random(4)).random_int(1000, 9999);
    }

    public function store(Request $r)
    {
        $this->ownerOnly();
        $data = $r->validate($this->rules(), self::MESSAGES);
        $password = $this->tempPassword();
        $user = DB::transaction(function () use ($data, $password) {
            $user = User::create([
                'name' => $data['name'], 'mobile' => $data['mobile'], 'email' => $data['email'] ?? null, 'role' => $data['role'],
                'password' => $password, 'must_change_password' => true,
                'permissions' => $data['permissions'] ?? null, 'max_discount' => (int) round(($data['max_discount'] ?? 0) * 100),
            ]);
            $this->assign($user->id, $data['warehouse_ids'] ?? []);
            Ledger::audit('staff_created', $user->name, ['role' => $user->role]);

            return $user;
        });
        Sms::notify('staff_account', $user->mobile, ['customer' => $user->name, 'password' => $password]);

        return ['id' => $user->id, 'password' => $password];
    }

    public function update(Request $r, int $id)
    {
        $this->ownerOnly();
        $user = User::findOrFail($id);
        abort_if($user->isOwner(), 422, 'মালিকের তথ্য প্রোফাইল থেকে বদলান');
        $data = $r->validate($this->rules($id), self::MESSAGES);
        DB::transaction(function () use ($user, $data) {
            $user->update([
                'name' => $data['name'], 'mobile' => $data['mobile'], 'email' => $data['email'] ?? null, 'role' => $data['role'],
                'permissions' => $data['permissions'] ?? null, 'max_discount' => (int) round(($data['max_discount'] ?? 0) * 100),
            ]);
            $this->assign($user->id, $data['warehouse_ids'] ?? []);
            Ledger::audit('staff_updated', $user->name, ['role' => $user->role, 'permissions' => $user->allowed()]);
        });

        return ['ok' => true];
    }

    private function assign(int $userId, array $ids): void
    {
        DB::table('user_warehouse')->where('user_id', $userId)->delete();
        DB::table('user_warehouse')->insert(array_map(fn ($w) => ['user_id' => $userId, 'warehouse_id' => $w], array_unique($ids)));
    }

    public function action(int $id, string $action)
    {
        $this->ownerOnly();
        $user = User::findOrFail($id);
        abort_if($user->isOwner(), 422, 'মালিকের অ্যাকাউন্টে এই কাজ করা যায় না');
        $out = ['ok' => true];
        if ($action === 'reset') {
            $out['password'] = $this->tempPassword();
            $user->update(['password' => $out['password'], 'must_change_password' => true]);
            $user->tokens()->delete();
            Sms::notify('staff_account', $user->mobile, ['customer' => $user->name, 'password' => $out['password']]);
        } elseif ($action === 'disable') {
            $user->update(['active' => false]);
            $user->tokens()->delete();
        } elseif ($action === 'enable') {
            $user->update(['active' => true]);
        } else { // logout
            $user->tokens()->delete();
        }
        Ledger::audit('staff_'.$action, $user->name);

        return $out;
    }

    public function activity(Request $r)
    {
        $this->ownerOnly();

        return DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->when($r->integer('user_id'), fn ($q, $id) => $q->where('user_id', $id))
            ->orderByDesc('audit_logs.id')->select('audit_logs.*', 'users.name as user')->paginate(50);
    }
}
