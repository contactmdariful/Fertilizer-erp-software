<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ledger;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    public function warehouses(Request $r)
    {
        $all = $r->boolean('all'); // transfers may send to a warehouse the user does not work in

        return DB::table('warehouses')->when(! $all, fn ($q) => $q->whereIn('id', $this->me()->warehouseIds()))->orderBy('id')->get()
            ->map(fn ($w) => (array) $w + ['mine' => in_array($w->id, $this->me()->warehouseIds())]);
    }

    public function saveWarehouse(Request $r, ?int $id = null)
    {
        $this->ownerOnly();
        $data = $r->validate(['name' => 'required|string|max:100', 'address' => 'nullable|string|max:250', 'active' => 'boolean']);
        if ($id && ($data['active'] ?? true) === false) {
            if (DB::table('stocks')->where('warehouse_id', $id)->where('qty', '>', 0)->exists()) {
                Ledger::fail('এই গুদামে স্টক আছে, আগে সরিয়ে নিন');
            }
            if (DB::table('transfers')->where('status', 'sent')->where(fn ($q) => $q->where('to_warehouse_id', $id)->orWhere('from_warehouse_id', $id))->exists()) {
                Ledger::fail('এই গুদামের একটি স্থানান্তর পথে আছে, আগে গ্রহণ বা বাতিল করুন');
            }
            if (! DB::table('warehouses')->where('active', true)->where('id', '!=', $id)->exists()) {
                Ledger::fail('অন্তত একটি গুদাম চালু থাকতে হবে');
            }
        }
        $data['updated_at'] = now();
        if ($id) {
            DB::table('warehouses')->where('id', $id)->update($data);
        } else {
            $id = DB::table('warehouses')->insertGetId($data + ['created_at' => now()]);
        }

        return ['id' => $id];
    }

    /** Every sellable size with stock per warehouse the user may see. */
    public function variants(Request $r)
    {
        $mine = $this->me()->warehouseIds();
        $cost = $this->me()->may('view_cost') || $this->me()->may('purchase');
        $stocks = DB::table('stocks')->whereIn('warehouse_id', $mine)->get()->groupBy('variant_id');

        return DB::table('variants')->join('products', 'products.id', '=', 'variants.product_id')
            ->when(! $r->boolean('all'), fn ($q) => $q->where('variants.active', true)->where('products.active', true))
            ->orderBy('products.name')->orderByDesc('variants.weight_g')->orderBy('variants.id')
            ->select('variants.*', 'products.name as product', 'products.brand', 'products.active as product_active')->get()
            ->map(function ($v) use ($stocks, $cost) {
                $by = ($stocks[$v->id] ?? collect())->mapWithKeys(fn ($s) => [$s->warehouse_id => Num::show($v->kind, $s->qty)]);

                return [
                    'id' => $v->id, 'product_id' => $v->product_id, 'product' => $v->product, 'brand' => $v->brand,
                    'label' => $v->label, 'kind' => $v->kind, 'weight_kg' => $v->weight_g / 1000,
                    'sale_price' => Num::tk($v->sale_price), 'wholesale_price' => Num::tk($v->wholesale_price),
                    'avg_cost' => $cost ? Num::tk($v->avg_cost) : null,
                    'low_stock' => Num::show($v->kind, $v->low_stock), 'active' => (bool) ($v->active && $v->product_active),
                    'size_active' => (bool) $v->active, 'product_active' => (bool) $v->product_active,
                    'stock' => (object) $by->all(), 'total_stock' => round($by->sum(), 3),
                ];
            });
    }

    /** A product with its sizes. Sizes are never deleted, only switched off. */
    public function saveProduct(Request $r, ?int $id = null)
    {
        $this->ownerOnly();
        $data = $r->validate([
            'name' => 'required|string|max:100', 'brand' => 'nullable|string|max:100', 'active' => 'boolean',
            'variants' => 'required|array|min:1', 'variants.*.id' => 'nullable|integer',
            'variants.*.label' => 'required|string|max:60', 'variants.*.kind' => 'required|in:pack,loose',
            'variants.*.weight_kg' => 'required_if:variants.*.kind,pack|nullable|numeric|gt:0|max:10000',
            'variants.*.sale_price' => 'required|numeric|min:0|max:100000000',
            'variants.*.wholesale_price' => 'nullable|numeric|min:0|max:100000000',
            'variants.*.low_stock' => 'nullable|numeric|min:0', 'variants.*.active' => 'boolean',
        ]);

        return DB::transaction(function () use ($data, $id) {
            $product = ['name' => $data['name'], 'brand' => $data['brand'] ?? null, 'active' => $data['active'] ?? true, 'updated_at' => now()];
            if ($id) {
                abort_unless(DB::table('products')->where('id', $id)->exists(), 404);
                DB::table('products')->where('id', $id)->update($product);
            } else {
                $id = DB::table('products')->insertGetId($product + ['created_at' => now()]);
            }
            foreach ($data['variants'] as $v) {
                $row = [
                    'label' => $v['label'], 'sale_price' => Num::paisa($v['sale_price']),
                    'wholesale_price' => Num::paisa($v['wholesale_price'] ?? 0),
                    'active' => $v['active'] ?? true, 'updated_at' => now(),
                ];
                if (! empty($v['id'])) {
                    $old = DB::table('variants')->where(['id' => $v['id'], 'product_id' => $id])->first();
                    abort_unless((bool) $old, 404);
                    if ($old->sale_price !== $row['sale_price']) {
                        Ledger::audit('price_list_changed', $data['name'].' · '.$v['label'], ['from' => Num::tk($old->sale_price), 'to' => $v['sale_price']]);
                    }
                    $row['low_stock'] = Num::units($old, $v['low_stock'] ?? 0);
                    DB::table('variants')->where('id', $old->id)->update($row); // kind and weight stay: old bills depend on them
                } else {
                    DB::table('variants')->insert($row + [
                        'low_stock' => Num::units((object) $v, $v['low_stock'] ?? 0),
                        'product_id' => $id, 'kind' => $v['kind'], 'created_at' => now(),
                        'weight_g' => $v['kind'] === 'loose' ? 1000 : (int) round($v['weight_kg'] * 1000),
                    ]);
                }
            }

            return ['id' => $id];
        });
    }
}
