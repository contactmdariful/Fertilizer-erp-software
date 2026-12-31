<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ledger;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseController extends Controller
{
    public function store(Request $r)
    {
        $this->need('purchase');
        $data = $r->validate([
            'party_id' => 'required|integer', 'warehouse_id' => 'required|integer', 'invoice_no' => 'nullable|string|max:60',
            'items' => 'required|array|min:1|max:100', 'items.*.variant_id' => 'required|integer',
            'items.*.qty' => 'required|numeric|gt:0|max:10000000', 'items.*.price' => 'required|numeric|min:0|max:100000000',
            'items.*.sale_price' => 'nullable|numeric|min:0|max:100000000',
            'transport' => 'nullable|numeric|min:0', 'labour' => 'nullable|numeric|min:0', 'discount' => 'nullable|numeric|min:0',
            'paid' => 'nullable|numeric|min:0', 'account_id' => ['nullable', $this->activeAccount()],
            'expense_account_id' => ['nullable', $this->activeAccount()],
            'note' => 'nullable|string|max:250', 'attachment' => 'nullable|image|max:5120',
        ]);
        $warehouse = $this->warehouse((int) $data['warehouse_id']);
        $file = $this->storeImage($r->file('attachment'), 'purchases');

        return $this->once($r, 'purchases', function (string $uuid) use ($r, $data, $warehouse, $file) {
            $date = $this->entryDate($r);
            $party = DB::table('parties')->where(['id' => $data['party_id'], 'type' => 'supplier'])->lockForUpdate()->first();
            if (! $party) {
                Ledger::fail('সাপ্লায়ার বাছুন');
            }
            $lines = [];
            $subtotal = 0;
            foreach ($data['items'] as $item) {
                $v = Ledger::variant((int) $item['variant_id']);
                $qty = Ledger::qty($v, $item['qty']);
                $price = Num::paisa($item['price']);
                $total = Num::amount($v->kind, $qty, $price);
                $subtotal += $total;
                $lines[] = [(int) $v->id, $qty, $price, $total];
                // the owner can set the new selling price while entering the goods
                if ($this->me()->role === 'owner' && ($item['sale_price'] ?? '') !== '' && Num::paisa($item['sale_price']) > 0) {
                    $new = Num::paisa($item['sale_price']);
                    $old = (int) DB::table('variants')->where('id', $v->id)->value('sale_price');
                    if ($new !== $old) {
                        DB::table('variants')->where('id', $v->id)->update(['sale_price' => $new, 'updated_at' => now()]);
                        Ledger::audit('price_change', $v->name, ['from' => Num::tk($old), 'to' => Num::tk($new)]);
                    }
                }
            }
            $transport = Num::paisa($data['transport'] ?? 0);
            $labour = Num::paisa($data['labour'] ?? 0);
            $discount = Num::paisa($data['discount'] ?? 0);
            if ($discount > $subtotal) {
                Ledger::fail('ছাড় মোট দামের বেশি হতে পারে না');
            }
            // Transport and labour are paid by the shop itself (not owed to the supplier) but are part of the goods' cost.
            $carry = $transport + $labour;
            if ($carry > 0 && empty($data['expense_account_id'])) {
                Ledger::fail('পরিবহন ও লেবারের টাকা কোন অ্যাকাউন্ট থেকে দিলেন বাছুন');
            }
            $payable = $subtotal - $discount;
            $paid = Num::paisa($data['paid'] ?? 0);
            if ($paid > 0 && empty($data['account_id'])) {
                Ledger::fail('কোন অ্যাকাউন্ট থেকে পরিশোধ করলেন বাছুন');
            }
            $id = DB::table('purchases')->insertGetId([
                'uuid' => $uuid, 'invoice_no' => $data['invoice_no'] ?? null, 'party_id' => $party->id, 'warehouse_id' => $warehouse,
                'user_id' => $this->me()->id, 'date' => $date, 'subtotal' => $subtotal, 'transport' => $transport, 'labour' => $labour,
                'discount' => $discount, 'total' => $payable, 'paid' => $paid, 'attachment' => $file, 'note' => $data['note'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $left = $carry - $discount;
            foreach ($lines as $n => [$variantId, $qty, $price, $total]) {
                $share = $n === array_key_last($lines) ? $left
                    : (int) round(($carry - $discount) * ($subtotal > 0 ? $total / $subtotal : 1 / count($lines)));
                $left -= $n === array_key_last($lines) ? 0 : $share;
                $landed = max(0, $total + $share);
                DB::table('purchase_items')->insert(['purchase_id' => $id, 'variant_id' => $variantId, 'qty' => $qty, 'price' => $price, 'total' => $total, 'landed' => $landed]);
                $v = Ledger::variant($variantId);
                Ledger::reaverage($v, $qty, $landed, $warehouse, 'purchase', $id, $date);
                Ledger::stock($v, $warehouse, $qty, $landed, 'purchase', 'purchase', $id, $date);
            }
            $note = 'চালান '.($data['invoice_no'] ?? $id);
            Ledger::party($party->id, $payable, 'purchase', 'purchase', $id, $date, $note);
            Ledger::party($party->id, -$paid, 'purchase_paid', 'purchase', $id, $date, $note);
            if ($paid > 0) {
                Ledger::account((int) $data['account_id'], -$paid, 'purchase', 'purchase', $id, $date, $note);
            }
            if ($carry > 0) {
                Ledger::account((int) $data['expense_account_id'], -$carry, 'carrying', 'purchase', $id, $date, $note.' পরিবহন/লেবার');
            }

            return $id;
        });
    }

    private function find(int $id): object
    {
        $this->need('purchase', 'reports');
        $p = DB::table('purchases')->find($id);
        abort_unless((bool) $p && in_array($p->warehouse_id, $this->me()->warehouseIds()), 404);

        return $p;
    }

    public function index(Request $r)
    {
        $this->need('purchase', 'reports');
        $q = trim((string) $r->input('q'));

        return DB::table('purchases')->join('parties', 'parties.id', '=', 'purchases.party_id')
            ->whereIn('warehouse_id', $this->me()->warehouseIds())
            ->when($r->input('from'), fn ($x, $d) => $x->where('date', '>=', $d))
            ->when($r->input('to'), fn ($x, $d) => $x->where('date', '<=', $d))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('parties.name', 'like', "%$q%")->orWhere('invoice_no', 'like', "%$q%")))
            ->orderByDesc('purchases.id')->select('purchases.*', 'parties.name as supplier')->paginate(50)
            ->through(fn ($p) => [
                'id' => $p->id, 'date' => $p->date, 'invoice_no' => $p->invoice_no, 'supplier' => $p->supplier,
                'total' => Num::tk($p->total), 'paid' => Num::tk($p->paid), 'status' => $p->status,
            ]);
    }

    public function show(int $id)
    {
        $p = $this->find($id);
        $items = DB::table('purchase_items')->join('variants', 'variants.id', '=', 'purchase_items.variant_id')
            ->join('products', 'products.id', '=', 'variants.product_id')->where('purchase_id', $id)->orderBy('purchase_items.id')
            ->select('purchase_items.*', 'variants.kind', 'variants.label', 'products.name as product')->get();

        return [
            'id' => $p->id, 'date' => $p->date, 'invoice_no' => $p->invoice_no, 'status' => $p->status, 'void_reason' => $p->void_reason,
            'supplier' => DB::table('parties')->where('id', $p->party_id)->value('name'), 'warehouse_id' => $p->warehouse_id,
            'subtotal' => Num::tk($p->subtotal), 'transport' => Num::tk($p->transport), 'labour' => Num::tk($p->labour),
            'discount' => Num::tk($p->discount), 'total' => Num::tk($p->total), 'paid' => Num::tk($p->paid), 'note' => $p->note,
            'attachment' => $p->attachment,
            'items' => $items->map(fn ($i) => [
                'id' => $i->id, 'name' => $i->product.' · '.$i->label, 'kind' => $i->kind, 'qty' => Num::show($i->kind, $i->qty),
                'price' => Num::tk($i->price), 'total' => Num::tk($i->total), 'returnable' => Num::show($i->kind, $i->qty - $i->returned_qty),
            ]),
        ];
    }

    public function void(Request $r, int $id)
    {
        $this->need('void');
        $reason = $r->validate(['reason' => 'required|string|min:3|max:250'])['reason'];
        $this->find($id);
        DB::transaction(function () use ($id, $reason) {
            $p = DB::table('purchases')->where('id', $id)->lockForUpdate()->first();
            if ($p->status !== 'active') {
                Ledger::fail('চালানটি আগেই বাতিল হয়েছে');
            }
            if (DB::table('purchase_returns')->where('purchase_id', $id)->exists()) {
                Ledger::fail('এই চালানে ফেরত আছে, তাই বাতিল করা যাবে না');
            }
            $this->openDay($p->date);
            Ledger::reverse('purchase', $id); // fails if some of these goods are already sold
            DB::table('purchases')->where('id', $id)->update(['status' => 'void', 'void_reason' => $reason, 'updated_at' => now()]);
            Ledger::audit('purchase_void', 'চালান '.$id, ['reason' => $reason]);
        });

        return ['ok' => true];
    }

    public function storeReturn(Request $r, int $id)
    {
        $this->need('return');
        $this->find($id);
        $data = $r->validate([
            'items' => 'required|array|min:1', 'items.*.id' => 'required|integer|distinct', 'items.*.qty' => 'required|numeric|min:0',
            'refund' => 'nullable|numeric|min:0', 'refund_account_id' => ['nullable', $this->activeAccount()], 'note' => 'nullable|string|max:250',
        ]);

        return $this->once($r, 'purchase_returns', function (string $uuid) use ($r, $data, $id) {
            $date = $this->entryDate($r);
            $p = DB::table('purchases')->where('id', $id)->lockForUpdate()->first();
            if ($p->status !== 'active') {
                Ledger::fail('বাতিল চালানে ফেরত হয় না');
            }
            if ($date < substr($p->date, 0, 10)) {
                Ledger::fail('ফেরতের তারিখ কেনার আগের হতে পারে না', 'date');
            }
            $ratio = $p->subtotal > 0 ? ($p->subtotal - $p->discount) / $p->subtotal : 0;
            $lines = [];
            $total = 0;
            foreach ($data['items'] as $in) {
                if ((float) $in['qty'] <= 0) {
                    continue;
                }
                $item = DB::table('purchase_items')->where(['id' => $in['id'], 'purchase_id' => $id])->lockForUpdate()->first();
                if (! $item) {
                    Ledger::fail('পণ্যটি এই চালানে নেই');
                }
                $v = Ledger::variant($item->variant_id);
                $qty = Ledger::qty($v, $in['qty']);
                if ($qty <= 0 || $qty > $item->qty - $item->returned_qty) {
                    Ledger::fail("{$v->name}: কেনার চেয়ে বেশি ফেরত দেওয়া যাবে না");
                }
                // worked out from the running total, so several part returns add up to exactly the whole
                $part = fn (float $whole) => (int) round($whole * ($item->returned_qty + $qty) / $item->qty) - (int) round($whole * $item->returned_qty / $item->qty);
                $value = $part($item->total * $ratio);
                $total += $value;
                $lines[] = [$item, $v, $qty, $value, $part($item->landed)];
            }
            if (! $lines) {
                Ledger::fail('ফেরতের পরিমাণ দিন');
            }
            $left = DB::table('purchase_items')->where('purchase_id', $id)->sum(DB::raw('qty - returned_qty'));
            if ((int) $left === array_sum(array_column($lines, 2))) {
                $total = $p->subtotal - $p->discount - (int) DB::table('purchase_returns')->where('purchase_id', $id)->sum('total');
            }
            $refund = Num::paisa($data['refund'] ?? 0);
            if ($refund > $total || ($refund > 0 && empty($data['refund_account_id']))) {
                Ledger::fail('ফেরত পাওয়া টাকা ও অ্যাকাউন্ট ঠিক করে দিন');
            }
            $rid = DB::table('purchase_returns')->insertGetId([
                'uuid' => $uuid, 'purchase_id' => $id, 'user_id' => $this->me()->id, 'date' => $date, 'total' => $total,
                'refund' => $refund, 'note' => $data['note'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($lines as [$item, $v, $qty, $value, $landed]) {
                DB::table('purchase_items')->where('id', $item->id)->increment('returned_qty', $qty);
                Ledger::reaverage($v, -$qty, -$landed, $p->warehouse_id, 'purchase_return', $rid, $date);
                Ledger::stock($v, $p->warehouse_id, -$qty, -$landed, 'purchase_return', 'purchase_return', $rid, $date);
            }
            Ledger::party($p->party_id, -$total, 'purchase_return', 'purchase_return', $rid, $date, 'চালান '.$id.' ফেরত');
            Ledger::party($p->party_id, $refund, 'refund', 'purchase_return', $rid, $date, 'টাকা ফেরত পাওয়া');
            if ($refund > 0) {
                Ledger::account((int) $data['refund_account_id'], $refund, 'purchase_return', 'purchase_return', $rid, $date);
            }
            Ledger::audit('purchase_return', 'চালান '.$id, ['total' => Num::tk($total)]);

            return $rid;
        });
    }

    public function returns()
    {
        $this->need('purchase', 'reports');

        return DB::table('purchase_returns')->join('purchases', 'purchases.id', '=', 'purchase_returns.purchase_id')
            ->join('parties', 'parties.id', '=', 'purchases.party_id')->whereIn('purchases.warehouse_id', $this->me()->warehouseIds())
            ->orderByDesc('purchase_returns.id')->select('purchase_returns.*', 'parties.name as supplier')->paginate(50)
            ->through(fn ($x) => [
                'id' => $x->id, 'purchase_id' => $x->purchase_id, 'date' => $x->date, 'supplier' => $x->supplier,
                'total' => Num::tk($x->total), 'refund' => Num::tk($x->refund),
            ]);
    }
}
