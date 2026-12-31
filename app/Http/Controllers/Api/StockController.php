<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ledger;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    public function transfers()
    {
        $this->need('stock', 'reports');
        $mine = $this->me()->warehouseIds();
        $names = DB::table('warehouses')->pluck('name', 'id');

        return DB::table('transfers')->where(fn ($q) => $q->whereIn('from_warehouse_id', $mine)->orWhereIn('to_warehouse_id', $mine))
            ->orderByDesc('id')->paginate(50)->through(function ($t) use ($names, $mine) {
                $items = DB::table('transfer_items')->join('variants', 'variants.id', '=', 'transfer_items.variant_id')
                    ->join('products', 'products.id', '=', 'variants.product_id')->where('transfer_id', $t->id)
                    ->select('transfer_items.*', 'variants.kind', 'variants.label', 'products.name as product')->get();

                return [
                    'id' => $t->id, 'date' => $t->date, 'status' => $t->status, 'note' => $t->note,
                    'from' => $names[$t->from_warehouse_id], 'to' => $names[$t->to_warehouse_id],
                    'can_receive' => $t->status === 'sent' && in_array($t->to_warehouse_id, $mine),
                    'can_cancel' => $t->status === 'sent' && in_array($t->from_warehouse_id, $mine),
                    'items' => $items->map(fn ($i) => [
                        'id' => $i->id, 'name' => $i->product.' · '.$i->label, 'qty' => Num::show($i->kind, $i->qty),
                        'received_qty' => $i->received_qty === null ? null : Num::show($i->kind, $i->received_qty),
                    ]),
                ];
            });
    }

    public function transfer(Request $r)
    {
        $this->need('stock');
        $data = $r->validate([
            'from_warehouse_id' => 'required|integer', 'to_warehouse_id' => 'required|integer|different:from_warehouse_id|exists:warehouses,id',
            'items' => 'required|array|min:1', 'items.*.variant_id' => 'required|integer', 'items.*.qty' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:250',
        ]);
        $from = $this->warehouse((int) $data['from_warehouse_id']);
        abort_unless(DB::table('warehouses')->where('id', $data['to_warehouse_id'])->where('active', true)->exists(), 422, 'যে গুদামে পাঠাচ্ছেন সেটি বন্ধ আছে');

        return $this->once($r, 'transfers', function (string $uuid) use ($r, $data, $from) {
            $date = $this->entryDate($r);
            $id = DB::table('transfers')->insertGetId([
                'uuid' => $uuid, 'from_warehouse_id' => $from, 'to_warehouse_id' => $data['to_warehouse_id'], 'user_id' => $this->me()->id,
                'date' => $date, 'note' => $data['note'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($data['items'] as $item) {
                $v = Ledger::variant((int) $item['variant_id']);
                $qty = Ledger::qty($v, $item['qty']);
                $cost = Num::amount($v->kind, $qty, $v->avg_cost);
                DB::table('transfer_items')->insert(['transfer_id' => $id, 'variant_id' => $v->id, 'qty' => $qty, 'cost' => $cost]);
                Ledger::stock($v, $from, -$qty, -$cost, 'transfer_out', 'transfer', $id, $date);
            }

            return $id;
        });
    }

    public function receive(Request $r, int $id)
    {
        $this->need('stock', 'sell');
        $data = $r->validate(['items' => 'array', 'items.*.id' => 'required|integer', 'items.*.qty' => 'required|numeric|min:0', 'note' => 'nullable|string|max:250']);
        DB::transaction(function () use ($data, $id) {
            $t = $this->pending($id);
            $this->warehouse($t->to_warehouse_id);
            $given = collect($data['items'] ?? [])->keyBy('id');
            $today = now()->toDateString();
            foreach (DB::table('transfer_items')->where('transfer_id', $id)->get() as $item) {
                $v = Ledger::variant($item->variant_id);
                $got = isset($given[$item->id]) ? Ledger::qty($v, $given[$item->id]['qty']) : $item->qty;
                if ($got > $item->qty) {
                    Ledger::fail("{$v->name}: পাঠানোর চেয়ে বেশি গ্রহণ করা যায় না");
                }
                Ledger::reaverage($v, (int) $item->qty, (int) $item->cost, $t->to_warehouse_id, 'transfer', $id, $today);
                Ledger::stock($v, $t->to_warehouse_id, (int) $item->qty, (int) $item->cost, 'transfer_in', 'transfer', $id, $today);
                if ($got < $item->qty) { // lost on the way: recorded as a shortage so profit reflects it
                    if (empty($data['note'])) {
                        Ledger::fail('কম পেলে কারণ লিখুন', 'note');
                    }
                    $lost = $item->qty - $got;
                    $value = (int) round($item->cost * $lost / $item->qty);
                    Ledger::reaverage($v, -$lost, -$value, $t->to_warehouse_id, 'transfer', $id, $today);
                    Ledger::stock($v, $t->to_warehouse_id, -$lost, -$value, 'shortage', 'transfer', $id, $today);
                }
                DB::table('transfer_items')->where('id', $item->id)->update(['received_qty' => $got]);
            }
            DB::table('transfers')->where('id', $id)->update([
                'status' => 'received', 'received_date' => $today, 'note' => $data['note'] ?? $t->note, 'updated_at' => now(),
            ]);
        });

        return ['ok' => true];
    }

    public function cancel(int $id)
    {
        $this->need('stock');
        DB::transaction(function () use ($id) {
            $t = $this->pending($id);
            $this->warehouse($t->from_warehouse_id);
            Ledger::reverse('transfer', $id);
            DB::table('transfers')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            Ledger::audit('transfer_cancelled', 'স্থানান্তর '.$id);
        });

        return ['ok' => true];
    }

    private function pending(int $id): object
    {
        $t = DB::table('transfers')->where('id', $id)->lockForUpdate()->first();
        if (! $t || $t->status !== 'sent') {
            Ledger::fail('এই স্থানান্তর আর অপেক্ষায় নেই');
        }

        return $t;
    }

    public function operations()
    {
        $this->need('stock', 'reports');

        return DB::table('stock_ops')->join('users', 'users.id', '=', 'stock_ops.user_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_ops.warehouse_id')
            ->whereIn('warehouse_id', $this->me()->warehouseIds())->orderByDesc('stock_ops.id')
            ->select('stock_ops.id', 'stock_ops.type', 'stock_ops.date', 'stock_ops.summary', 'stock_ops.note', 'users.name as staff', 'warehouses.name as warehouse')
            ->paginate(50);
    }

    private function operation(string $uuid, string $type, int $warehouse, string $date, ?string $note): int
    {
        return DB::table('stock_ops')->insertGetId([
            'uuid' => $uuid, 'type' => $type, 'warehouse_id' => $warehouse, 'user_id' => $this->me()->id, 'date' => $date,
            'summary' => '', 'note' => $note, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Break a bag into loose stock, or pack loose stock into packets, within one product. */
    public function repack(Request $r)
    {
        $this->need('stock');
        $data = $r->validate([
            'warehouse_id' => 'required|integer', 'from_variant_id' => 'required|integer', 'to_variant_id' => 'required|integer|different:from_variant_id',
            'from_qty' => 'required|numeric|gt:0', 'to_qty' => 'required|numeric|gt:0', 'note' => 'nullable|string|max:250',
        ]);
        $warehouse = $this->warehouse((int) $data['warehouse_id']);

        return $this->once($r, 'stock_ops', function (string $uuid) use ($r, $data, $warehouse) {
            $date = $this->entryDate($r);
            $from = Ledger::variant((int) $data['from_variant_id']);
            $to = Ledger::variant((int) $data['to_variant_id']);
            if ($from->product_id !== $to->product_id) {
                Ledger::fail('একই পণ্যের মধ্যে রূপান্তর করা যায়');
            }
            $out = Ledger::qty($from, $data['from_qty']);
            $in = Ledger::qty($to, $data['to_qty']);
            $grams = fn ($v, $units) => $v->kind === 'loose' ? $units : $units * $v->weight_g;
            if ($grams($to, $in) > $grams($from, $out)) {
                Ledger::fail('যত ওজন ভাঙছেন, তার বেশি ওজন তৈরি করা যায় না');
            }
            $cost = Num::amount($from->kind, $out, $from->avg_cost);
            $id = $this->operation($uuid, 'repack', $warehouse, $date, $data['note'] ?? null);
            Ledger::stock($from, $warehouse, -$out, -$cost, 'repack_out', 'stock_op', $id, $date);
            Ledger::reaverage($to, $in, $cost, $warehouse, 'stock_op', $id, $date);
            Ledger::stock($to, $warehouse, $in, $cost, 'repack_in', 'stock_op', $id, $date);
            DB::table('stock_ops')->where('id', $id)->update([
                'summary' => "{$from->name} ".Num::show($from->kind, $out)." → {$to->name} ".Num::show($to->kind, $in),
            ]);

            return $id;
        });
    }

    /** "opening" adds existing goods with their cost; "adjust" corrects the count after checking the warehouse. */
    public function adjust(Request $r)
    {
        $data = $r->validate([
            'type' => 'required|in:adjust,opening', 'warehouse_id' => 'required|integer', 'variant_id' => 'required|integer',
            'qty' => 'required|numeric|not_in:0', 'cost_price' => 'required_if:type,opening|nullable|numeric|min:0',
            'note' => 'required_if:type,adjust|nullable|string|max:250',
        ], ['note.required_if' => 'সমন্বয়ের কারণ লিখুন']);
        $data['type'] === 'opening' ? $this->ownerOnly() : $this->need('stock');
        $warehouse = $this->warehouse((int) $data['warehouse_id']);

        return $this->once($r, 'stock_ops', function (string $uuid) use ($r, $data, $warehouse) {
            $date = $this->entryDate($r);
            $v = Ledger::variant((int) $data['variant_id']);
            $qty = Ledger::qty($v, $data['qty']);
            $opening = $data['type'] === 'opening';
            if ($opening && $qty < 0) {
                Ledger::fail('শুরুর স্টক ঋণাত্মক হতে পারে না');
            }
            $cost = Num::amount($v->kind, $qty, $opening ? Num::paisa($data['cost_price']) : $v->avg_cost);
            $id = $this->operation($uuid, $data['type'], $warehouse, $date, $data['note'] ?? null);
            if ($opening) {
                Ledger::reaverage($v, $qty, $cost, $warehouse, 'stock_op', $id, $date);
            }
            Ledger::stock($v, $warehouse, $qty, $cost, $data['type'], 'stock_op', $id, $date);
            $summary = $v->name.' '.($qty > 0 ? '+' : '').Num::show($v->kind, $qty);
            DB::table('stock_ops')->where('id', $id)->update(['summary' => $summary]);
            Ledger::audit('stock_'.$data['type'], $summary, ['note' => $data['note'] ?? null]);

            return $id;
        });
    }
}
