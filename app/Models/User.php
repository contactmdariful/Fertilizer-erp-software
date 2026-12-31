<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    public const PERMISSIONS = [
        'sell' => 'বিক্রি করা', 'credit_sale' => 'বাকিতে বিক্রি', 'price_change' => 'দাম বদলানো', 'void' => 'বিল বাতিল',
        'return' => 'বিক্রি ও কেনা ফেরত', 'purchase' => 'কেনা', 'stock' => 'স্টক, স্থানান্তর, সমন্বয়',
        'money' => 'খরচ, পেমেন্ট, দিন বন্ধ', 'reports' => 'রিপোর্ট দেখা', 'export' => 'PDF/Excel বের করা',
        'view_cost' => 'ক্রয়মূল্য ও লাভ দেখা',
    ];

    private const ROLE_DEFAULTS = [
        'manager' => ['sell', 'credit_sale', 'price_change', 'return', 'purchase', 'stock', 'money', 'reports', 'export'],
        'seller' => ['sell', 'credit_sale'],
    ];

    protected $guarded = ['id'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'active' => 'boolean', 'must_change_password' => 'boolean', 'permissions' => 'array'];
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    /** @return string[] */
    public function allowed(): array
    {
        if ($this->isOwner()) {
            return array_keys(self::PERMISSIONS);
        }

        return $this->permissions ?? self::ROLE_DEFAULTS[$this->role] ?? [];
    }

    public function may(string $permission): bool
    {
        return in_array($permission, $this->allowed(), true);
    }

    /** Warehouses this person may work in. A manager with none assigned works in all. */
    public function warehouseIds(): array
    {
        $all = fn () => DB::table('warehouses')->pluck('id')->all();
        if ($this->isOwner()) {
            return $all();
        }
        $own = DB::table('user_warehouse')->where('user_id', $this->id)->pluck('warehouse_id')->all();

        return $own ?: ($this->role === 'manager' ? $all() : []);
    }

    public function profile(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'mobile' => $this->mobile, 'email' => $this->email,
            'role' => $this->role, 'permissions' => $this->allowed(), 'warehouse_ids' => $this->warehouseIds(),
            'must_change_password' => $this->must_change_password, 'photo' => $this->photo,
            'max_discount' => $this->max_discount / 100,
        ];
    }
}
