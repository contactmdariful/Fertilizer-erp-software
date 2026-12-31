<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ledger;
use App\Services\Sms;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SaleController extends Controller
{
    public function store(Request $r)
    {
        $this->need('sell');
        $data = $r->validate([
            'party_id' => 'nullable|integer', 'warehouse_id' => 'required|integer',
            'items' => 'required|array|min:1|max:100', 'items.*.variant_id' => 'required|integer',
            'items.*.qty' => 'required|numeric|gt:0|max:1000000', 'items.*.price' => 'required|numeric|min:0|max:100000000',
            'discount' => 'nullable|numeric|min:0', 'extra' => 'nullable|numeric|min:0',
            'payments' => 'array|max:6', 'payments.*.account_id' => ['required', $this->activeAccount()], 'payments.*.amount' => 'required|numeric|min:0',
            'note' => 'nullable|string|max:250', 'sms' => 'nullable|boolean', 'held_id' => 'nullable|integer',
            // money handed over beyond the bill that goes against the customer's older due
            'extra_collections' => 'array|max:6', 'extra_collections.*.account_id' => ['required', $this->activeAccount()],
            'extra_collections.*.amount' => 'required|numeric|gt:0|max:100000000',
        ]);
        $warehouse = $this->warehouse((int) $data['warehouse_id']);
        $sms = null;

        $result = $this->once($r, 'sales', function (string $uuid) use ($r, $data, $warehouse, &$sms) {
            $date = $this->entryDate($r);
            $party = null;
            if (! empty($data['party_id'])) {
                $party = DB::table('parties')->where(['id' => $data['party_id'], 'type' => 'customer'])->lockForUpdate()->first();
                if (! $party) {
                    Ledger::fail('কাস্টমার পাওয়া যায়নি');
                }
            }
            $rows = [];
            $moves = [];
            $subtotal = $costTotal = 0;
            foreach ($data['items'] as $item) {
                $v = Ledger::variant((int) $item['variant_id']);
                if (! $v->active || ! DB::table('products')->where('id', $v->product_id)->value('active')) {
                    Ledger::fail("{$v->name}: পণ্যটি বন্ধ আছে");
                }
                $qty = Ledger::qty($v, $item['qty']);
                $price = Num::paisa($item['price']);
                // an unset wholesale price (0) is not a price anyone may sell at
                $listed = $price === (int) $v->sale_price || ($v->wholesale_price > 0 && $price === (int) $v->wholesale_price);
                if (! $listed) {
                    if (! $this->me()->may('price_change')) {
                        Ledger::fail("{$v->name}: দাম বদলানোর অনুমতি আপনার নেই");
                    }
                    Ledger::audit('price_changed', $v->name, ['list' => Num::tk($v->sale_price), 'sold' => Num::tk($price)]);
                }
                $total = Num::amount($v->kind, $qty, $price);
                $cost = Num::amount($v->kind, $qty, $v->avg_cost);
                $subtotal += $total;
                $costTotal += $cost;
                $rows[] = ['variant_id' => $v->id, 'qty' => $qty, 'price' => $price, 'total' => $total, 'cost' => $cost];
                $moves[] = [$v, $qty, $cost];
            }

            $discount = Num::paisa($data['discount'] ?? 0);
            if ($discount > $subtotal) {
                Ledger::fail('ছাড় মোট দামের বেশি হতে পারে না');
            }
            if (! $this->me()->isOwner() && $discount > $this->me()->max_discount) {
                Ledger::fail('আপনার ছাড়ের সীমা '.Num::tk($this->me()->max_discount).' টাকা');
            }
            $extra = Num::paisa($data['extra'] ?? 0);
            $total = $subtotal - $discount + $extra;
            $payments = array_values(array_filter($data['payments'] ?? [], fn ($p) => Num::paisa($p['amount']) > 0));
            $paid = array_sum(array_map(fn ($p) => Num::paisa($p['amount']), $payments));
            $due = $total - $paid;

            if (! $party && $due !== 0) {
                Ledger::fail($due > 0 ? 'নগদ ক্রেতার বাকি রাখা যায় না। কাস্টমার বাছুন বা পুরো টাকা নিন।' : 'টাকা বিলের চেয়ে বেশি');
            }
            if ($due > 0) {
                $this->need('credit_sale');
                if ($party->credit_limit > 0 && $party->balance + $due > $party->credit_limit && ! $this->me()->isOwner()) {
                    Ledger::fail('কাস্টমারের বাকির সীমা '.Num::tk($party->credit_limit).' টাকা পেরিয়ে যাচ্ছে');
                }
            }

            $id = DB::table('sales')->insertGetId([
                'uuid' => $uuid, 'party_id' => $party?->id, 'warehouse_id' => $warehouse, 'user_id' => $this->me()->id, 'date' => $date,
                'subtotal' => $subtotal, 'discount' => $discount, 'extra' => $extra, 'total' => $total, 'paid' => $paid,
                'cost' => $costTotal, 'note' => $data['note'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($rows as $row) {
                DB::table('sale_items')->insert($row + ['sale_id' => $id]);
            }
            foreach ($moves as [$v, $qty, $cost]) {
                Ledger::stock($v, $warehouse, -$qty, -$cost, 'sale', 'sale', $id, $date);
            }
            if ($party) {
                Ledger::party($party->id, $total, 'sale', 'sale', $id, $date, 'মেমো '.$id);
                Ledger::party($party->id, -$paid, 'sale_paid', 'sale', $id, $date, 'মেমো '.$id);
            }
            foreach ($payments as $p) {
                Ledger::account((int) $p['account_id'], Num::paisa($p['amount']), 'sale', 'sale', $id, $date, 'মেমো '.$id);
            }
            // one receipt for each account the extra money went into
            $extraPaid = 0;
            foreach ($party ? $data['extra_collections'] ?? [] : [] as $more) {
                $amount = Num::paisa($more['amount']);
                $pid = DB::table('payments')->insertGetId([
                    'uuid' => (string) Str::uuid(), 'party_id' => $party->id, 'account_id' => $more['account_id'], 'user_id' => $this->me()->id,
                    'date' => $date, 'amount' => $amount, 'note' => 'মেমো '.$id.'-এর সাথে', 'created_at' => now(), 'updated_at' => now(),
                ]);
                Ledger::party($party->id, -$amount, 'collection', 'payment', $pid, $date, 'আদায় রসিদ '.$pid);
                Ledger::account((int) $more['account_id'], $amount, 'collection', 'payment', $pid, $date, $party->name);
                $extraPaid += $amount;
            }
            if (! empty($data['held_id'])) {
                DB::table('held_carts')->where(['id' => $data['held_id']])->whereIn('warehouse_id', $this->me()->warehouseIds())->delete();
            }
            if ($party && $party->sms_enabled && ($data['sms'] ?? true)) {
                $sms = [$due > 0 ? 'credit_sale' : 'sale', $party->mobile, [
                    'customer' => $party->name, 'amount' => Num::tk($total), 'due' => Num::tk($party->balance + $due - $extraPaid), 'memo' => $id,
                ], $party->id];
            }

            return $id;
        });
        if ($sms && empty($result['repeated'])) {
            Sms::notify(...$sms);
        }

        return $result;
    }

    private function find(int $id): object
    {
        $sale = DB::table('sales')->find($id);
        abort_unless((bool) $sale && in_array($sale->warehouse_id, $this->me()->warehouseIds()), 404);

        return $sale;
    }

    public function index(Request $r)
    {
        $q = trim((string) $r->input('q'));
        $page = DB::table('sales')
            ->leftJoin('parties', 'parties.id', '=', 'sales.party_id')->join('users', 'users.id', '=', 'sales.user_id')
            ->whereIn('sales.warehouse_id', $this->me()->warehouseIds())
            ->when($r->input('from'), fn ($x, $d) => $x->where('sales.date', '>=', $d))
            ->when($r->input('to'), fn ($x, $d) => $x->where('sales.date', '<=', $d))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('parties.name', 'like', "%$q%")->orWhere('parties.mobile', 'like', "%$q%")->orWhere('sales.id', (int) $q)))
            ->orderByDesc('sales.id')
            ->select('sales.*', 'parties.name as customer', 'users.name as staff')->paginate(50);

        return $page->through(fn ($s) => [
            'id' => $s->id, 'date' => $s->date, 'customer' => $s->customer ?? 'নগদ ক্রেতা', 'staff' => $s->staff,
            'total' => Num::tk($s->total), 'paid' => Num::tk($s->paid), 'due' => Num::tk($s->total - $s->paid), 'status' => $s->status,
        ]);
    }

    public function show(int $id)
    {
        $s = $this->find($id);
        $party = $s->party_id ? DB::table('parties')->find($s->party_id) : null;
        $items = DB::table('sale_items')->join('variants', 'variants.id', '=', 'sale_items.variant_id')
            ->join('products', 'products.id', '=', 'variants.product_id')->where('sale_id', $id)->orderBy('sale_items.id')
            ->select('sale_items.*', 'variants.kind', 'variants.label', 'products.name as product')->get();

        return [
            'id' => $s->id, 'date' => $s->date, 'time' => date('h:i A', strtotime($s->created_at)),
            'warehouse_id' => $s->warehouse_id, 'party_id' => $s->party_id,
            'customer' => $party?->name ?? 'নগদ ক্রেতা', 'mobile' => $party?->mobile, 'balance' => $party ? Num::tk($party->balance) : null,
            'staff' => DB::table('users')->where('id', $s->user_id)->value('name'),
            'subtotal' => Num::tk($s->subtotal), 'discount' => Num::tk($s->discount), 'extra' => Num::tk($s->extra),
            'total' => Num::tk($s->total), 'paid' => Num::tk($s->paid), 'due' => Num::tk($s->total - $s->paid),
            'status' => $s->status, 'void_reason' => $s->void_reason, 'note' => $s->note,
            'items' => $items->map(fn ($i) => [
                'id' => $i->id, 'variant_id' => $i->variant_id, 'name' => $i->product.' · '.$i->label, 'kind' => $i->kind,
                'qty' => Num::show($i->kind, $i->qty), 'price' => Num::tk($i->price), 'total' => Num::tk($i->total),
                'returnable' => Num::show($i->kind, $i->qty - $i->returned_qty),
            ]),
        ];
    }

    /** The memo as a PDF, for sharing with the customer. */
    public function pdf(int $id)
    {
        $s = $this->show($id);
        $shop = DB::table('settings')->pluck('value', 'key');
        $money = fn ($v) => number_format((float) $v, 2);
        $html = '<style>body{font-family:hindsiliguri;font-size:10pt}h2{margin:0;text-align:center}p{margin:1px 0;text-align:center}'
            .'table{width:100%;border-collapse:collapse;margin-top:6px}td,th{padding:3px 2px;border-bottom:0.2mm solid #ccc;text-align:left}.n{text-align:right}</style>'
            .'<h2>'.e($shop['shop_name'] ?? 'সার খাতা').'</h2><p>'.e($shop['shop_address'] ?? '').'</p><p>'.e($shop['shop_mobile'] ?? '').'</p>'
            .'<p>মেমো '.$s['id'].' · '.date('d/m/Y', strtotime($s['date'])).' · '.e($s['time']).'</p><p>'.e($s['customer']).($s['mobile'] ? ' · '.e($s['mobile']) : '').'</p>'
            .($s['status'] === 'void' ? '<p><b>বাতিল বিল</b></p>' : '')
            .'<table><tr><th>পণ্য</th><th class="n">পরিমাণ</th><th class="n">দর</th><th class="n">টাকা</th></tr>';
        foreach ($s['items'] as $i) {
            $html .= '<tr><td>'.e($i['name']).'</td><td class="n">'.$i['qty'].($i['kind'] === 'loose' ? ' কেজি' : '').'</td><td class="n">'.$money($i['price']).'</td><td class="n">'.$money($i['total']).'</td></tr>';
        }
        $html .= '</table><table>';
        foreach (['ছাড়' => $s['discount'], 'অতিরিক্ত' => $s['extra'], 'মোট' => $s['total'], 'জমা' => $s['paid'], 'এই বিলে বাকি' => $s['due']] as $label => $value) {
            if ($value || $label === 'মোট') {
                $html .= "<tr><td>$label</td><td class=\"n\">".$money($value).'</td></tr>';
            }
        }
        if ($s['balance'] !== null) {
            $html .= '<tr><td><b>বর্তমান মোট বকেয়া</b></td><td class="n"><b>'.$money($s['balance']).'</b></td></tr>';
        }
        $mpdf = ReportController::mpdf('A5');
        $mpdf->WriteHTML($html.'</table><p style="margin-top:8px">'.e($shop['memo_footer'] ?? '').'</p>');

        return response($mpdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=memo-$id.pdf"]);
    }

    public function void(Request $r, int $id)
    {
        $this->need('void');
        $reason = $r->validate(['reason' => 'required|string|min:3|max:250'])['reason'];
        $this->find($id);
        $s = DB::transaction(function () use ($id, $reason) {
            $s = DB::table('sales')->where('id', $id)->lockForUpdate()->first();
            if ($s->status !== 'active') {
                Ledger::fail('বিলটি আগেই বাতিল করা হয়েছে');
            }
            if (DB::table('sale_returns')->where('sale_id', $id)->exists()) {
                Ledger::fail('এই বিলে ফেরত আছে, তাই বাতিল করা যাবে না');
            }
            $this->openDay($s->date);
            Ledger::reverse('sale', $id);
            DB::table('sales')->where('id', $id)->update(['status' => 'void', 'void_reason' => $reason, 'updated_at' => now()]);
            Ledger::audit('sale_void', 'মেমো '.$id, ['reason' => $reason, 'total' => Num::tk($s->total)]);

            return $s;
        });
        $this->reverseSms($s, $s->total);

        return ['ok' => true];
    }

    private function reverseSms(object $sale, int $amount): void
    {
        $p = $sale->party_id ? DB::table('parties')->find($sale->party_id) : null;
        if ($p && $p->sms_enabled) {
            Sms::notify('sale_reverse', $p->mobile, ['customer' => $p->name, 'memo' => $sale->id, 'amount' => Num::tk($amount), 'due' => Num::tk($p->balance)], $p->id);
        }
    }

    public function storeReturn(Request $r, int $id)
    {
        $this->need('return');
        $sale = $this->find($id);
        $data = $r->validate([
            'items' => 'required|array|min:1', 'items.*.id' => 'required|integer|distinct', 'items.*.qty' => 'required|numeric|min:0',
            'refund_account_id' => ['nullable', $this->activeAccount()], 'refund' => 'nullable|numeric|min:0',
            'damaged' => 'boolean', 'note' => 'nullable|string|max:250',
        ]);
        $returned = 0;
        $result = $this->once($r, 'sale_returns', function (string $uuid) use ($r, $data, $id, &$returned) {
            $date = $this->entryDate($r);
            $sale = DB::table('sales')->where('id', $id)->lockForUpdate()->first();
            if ($sale->status !== 'active') {
                Ledger::fail('বাতিল বিলে ফেরত হয় না');
            }
            if ($date < substr($sale->date, 0, 10)) {
                Ledger::fail('ফেরতের তারিখ বিক্রির আগের হতে পারে না', 'date');
            }
            // the bill's discount is shared over the goods, so a full return gives back exactly what was charged for them
            $ratio = $sale->subtotal > 0 ? ($sale->subtotal - $sale->discount) / $sale->subtotal : 0;
            $lines = [];
            $total = $cost = 0;
            foreach ($data['items'] as $in) {
                if ((float) $in['qty'] <= 0) {
                    continue;
                }
                $item = DB::table('sale_items')->where(['id' => $in['id'], 'sale_id' => $id])->lockForUpdate()->first();
                if (! $item) {
                    Ledger::fail('পণ্যটি এই বিলে নেই');
                }
                $v = Ledger::variant($item->variant_id);
                $qty = Ledger::qty($v, $in['qty']);
                if ($qty <= 0 || $qty > $item->qty - $item->returned_qty) {
                    Ledger::fail("{$v->name}: বিক্রির চেয়ে বেশি ফেরত নেওয়া যাবে না");
                }
                // worked out from the running total, so several part returns add up to exactly the whole
                $part = fn (float $whole) => (int) round($whole * ($item->returned_qty + $qty) / $item->qty) - (int) round($whole * $item->returned_qty / $item->qty);
                $value = $part($item->total * $ratio);
                $itemCost = $part($item->cost);
                $total += $value;
                $cost += $itemCost;
                $lines[] = [$item, $v, $qty, $value, $itemCost];
            }
            if (! $lines) {
                Ledger::fail('ফেরতের পরিমাণ দিন');
            }
            // the return that empties the bill gives back what is left, to the paisa
            $left = DB::table('sale_items')->where('sale_id', $id)->sum(DB::raw('qty - returned_qty'));
            if ((int) $left === array_sum(array_column($lines, 2))) {
                $total = $sale->subtotal - $sale->discount - (int) DB::table('sale_returns')->where('sale_id', $id)->sum('total');
            }
            $damaged = (bool) ($data['damaged'] ?? false);
            // a walk-in customer has no account, so the whole value goes back as cash
            $refund = $sale->party_id ? Num::paisa($data['refund'] ?? 0) : $total;
            if ($refund > $total) {
                Ledger::fail('ফেরত টাকা পণ্যের দামের বেশি');
            }
            if ($refund > 0 && empty($data['refund_account_id'])) {
                Ledger::fail('কোন অ্যাকাউন্ট থেকে টাকা ফেরত দেবেন বাছুন');
            }
            $rid = DB::table('sale_returns')->insertGetId([
                'uuid' => $uuid, 'sale_id' => $id, 'warehouse_id' => $sale->warehouse_id, 'user_id' => $this->me()->id, 'date' => $date,
                'total' => $total, 'refund' => $refund, 'cost' => $damaged ? 0 : $cost, 'damaged' => $damaged,
                'note' => $data['note'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($lines as [$item, $v, $qty, $value, $itemCost]) {
                DB::table('sale_return_items')->insert(['sale_return_id' => $rid, 'sale_item_id' => $item->id, 'qty' => $qty, 'total' => $value]);
                DB::table('sale_items')->where('id', $item->id)->increment('returned_qty', $qty);
                if (! $damaged) { // damaged goods never re-enter stock; their cost stays in cost of sales
                    Ledger::reaverage($v, $qty, $itemCost, $sale->warehouse_id, 'sale_return', $rid, $date);
                    Ledger::stock($v, $sale->warehouse_id, $qty, $itemCost, 'sale_return', 'sale_return', $rid, $date);
                }
            }
            if ($sale->party_id) {
                Ledger::party($sale->party_id, -$total, 'sale_return', 'sale_return', $rid, $date, 'মেমো '.$id.' ফেরত');
                Ledger::party($sale->party_id, $refund, 'refund', 'sale_return', $rid, $date, 'ফেরত টাকা দেওয়া');
            }
            if ($refund > 0) {
                Ledger::account((int) $data['refund_account_id'], -$refund, 'sale_return', 'sale_return', $rid, $date, 'মেমো '.$id.' ফেরত');
            }
            Ledger::audit('sale_return', 'মেমো '.$id, ['total' => Num::tk($total)]);
            $returned = $total;

            return $rid;
        });
        if ($returned) {
            $this->reverseSms($sale, $returned);
        }

        return $result;
    }

    public function returns()
    {
        return DB::table('sale_returns')->join('users', 'users.id', '=', 'sale_returns.user_id')
            ->join('sales', 'sales.id', '=', 'sale_returns.sale_id')->leftJoin('parties', 'parties.id', '=', 'sales.party_id')
            ->whereIn('sale_returns.warehouse_id', $this->me()->warehouseIds())->orderByDesc('sale_returns.id')
            ->select('sale_returns.*', 'users.name as staff', 'parties.name as customer')->paginate(50)
            ->through(fn ($x) => [
                'id' => $x->id, 'sale_id' => $x->sale_id, 'date' => $x->date, 'customer' => $x->customer ?? 'নগদ ক্রেতা', 'staff' => $x->staff,
                'total' => Num::tk($x->total), 'refund' => Num::tk($x->refund), 'damaged' => (bool) $x->damaged,
            ]);
    }

    public function held()
    {
        $this->need('sell');

        return DB::table('held_carts')->whereIn('warehouse_id', $this->me()->warehouseIds())->orderByDesc('id')->get()
            ->map(fn ($h) => ['id' => $h->id, 'label' => $h->label, 'warehouse_id' => $h->warehouse_id,
                'data' => json_decode($h->data, true), 'at' => date('d/m h:i A', strtotime($h->created_at))]);
    }

    public function hold(Request $r)
    {
        $this->need('sell');
        $d = $r->validate(['warehouse_id' => 'required|integer', 'label' => 'required|string|max:100', 'data' => 'required|array']);

        return ['id' => DB::table('held_carts')->insertGetId([
            'user_id' => $this->me()->id, 'warehouse_id' => $this->warehouse((int) $d['warehouse_id']), 'label' => $d['label'],
            'data' => json_encode($d['data'], JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now(),
        ])];
    }

    public function unhold(int $id)
    {
        $this->need('sell');
        DB::table('held_carts')->where('id', $id)->whereIn('warehouse_id', $this->me()->warehouseIds())->delete();

        return ['ok' => true];
    }
}
