<?php

namespace App\Services;

use App\Models\User;
use App\Support\Num;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Every report returns the same shape so one screen, one PDF and one Excel writer serve them all.
 * Column types: text, date, money, qty, num.
 */
class Reports
{
    private array $wh;

    public function __construct(private User $user, private string $from, private string $to, ?int $warehouse = null, private ?int $party = null, private ?int $account = null)
    {
        $mine = $user->warehouseIds();
        $this->wh = $warehouse && in_array($warehouse, $mine) ? [$warehouse] : $mine;
    }

    /** key => [group, title, needs cost permission] */
    public const LIST = [
        'sales_daily' => ['বিক্রি', 'দিনভিত্তিক বিক্রি', false], 'sales_monthly' => ['বিক্রি', 'মাসভিত্তিক বিক্রি', false],
        'sales_bills' => ['বিক্রি', 'বিল অনুযায়ী বিক্রি', false], 'sales_product' => ['বিক্রি', 'পণ্য অনুযায়ী বিক্রি', false],
        'sales_customer' => ['বিক্রি', 'কাস্টমার অনুযায়ী বিক্রি', false], 'sales_warehouse' => ['বিক্রি', 'গুদাম অনুযায়ী বিক্রি', false],
        'sales_method' => ['বিক্রি', 'পেমেন্ট মাধ্যম অনুযায়ী', false], 'sales_discount' => ['বিক্রি', 'ছাড়', false],
        'sales_returns' => ['বিক্রি', 'বিক্রি ফেরত', false], 'sales_void' => ['বিক্রি', 'বাতিল বিল', false],
        'purchase_list' => ['কেনা', 'তারিখ অনুযায়ী কেনা', false], 'purchase_supplier' => ['কেনা', 'সাপ্লায়ার অনুযায়ী কেনা', false],
        'purchase_product' => ['কেনা', 'পণ্য অনুযায়ী কেনা', false], 'purchase_returns' => ['কেনা', 'কেনা ফেরত', false],
        'stock_current' => ['স্টক', 'বর্তমান স্টক', false], 'stock_warehouse' => ['স্টক', 'গুদাম অনুযায়ী স্টক', false],
        'stock_ledger' => ['স্টক', 'স্টক লেজার', false], 'stock_transfers' => ['স্টক', 'স্থানান্তর', false],
        'stock_adjust' => ['স্টক', 'সমন্বয় ও ঘাটতি', false], 'stock_low' => ['স্টক', 'কম স্টক', false],
        'stock_value' => ['স্টক', 'স্টকের মূল্য', true],
        'due_customers' => ['বকেয়া', 'কাস্টমার অনুযায়ী বকেয়া', false], 'due_aging' => ['বকেয়া', 'বয়স অনুযায়ী বকেয়া', false],
        'due_collections' => ['বকেয়া', 'আদায়', false], 'statement_customer' => ['বকেয়া', 'কাস্টমার স্টেটমেন্ট', false],
        'payable_suppliers' => ['দেনা', 'সাপ্লায়ার অনুযায়ী দেনা', false], 'payable_payments' => ['দেনা', 'সাপ্লায়ার পেমেন্ট', false],
        'statement_supplier' => ['দেনা', 'সাপ্লায়ার স্টেটমেন্ট', false],
        'profit_summary' => ['লাভ-ক্ষতি', 'মাসিক সারসংক্ষেপ', true], 'profit_product' => ['লাভ-ক্ষতি', 'পণ্য অনুযায়ী লাভ', true],
        'profit_bill' => ['লাভ-ক্ষতি', 'বিল অনুযায়ী লাভ', true],
        'cash_daily' => ['ক্যাশ বই', 'দৈনিক ক্যাশ বই', false], 'cash_accounts' => ['ক্যাশ বই', 'অ্যাকাউন্ট অনুযায়ী', false],
        'cash_closings' => ['ক্যাশ বই', 'দিন বন্ধের ইতিহাস', false],
        'expense_category' => ['খরচ', 'ধরন অনুযায়ী খরচ', false], 'expense_date' => ['খরচ', 'তারিখ অনুযায়ী খরচ', false],
        'staff_sales' => ['স্টাফ', 'বিক্রি ও আদায়', false], 'staff_changes' => ['স্টাফ', 'বাতিল ও দাম বদল', false],
        'sms_log' => ['SMS', 'পাঠানো ও ব্যর্থ SMS', false],
    ];

    public function run(string $key): array
    {
        [$group, $title] = self::LIST[$key];
        [$columns, $rows, $totals] = $this->{lcfirst(str_replace('_', '', ucwords($key, '_')))}() + [2 => null];
        // totals of numeric columns unless the report says otherwise
        $total = [];
        foreach ($columns as $i => $c) {
            $sum = $totals === null ? in_array($c[1], ['money', 'num']) : in_array($i, $totals);
            $total[] = $sum ? round(array_sum(array_column($rows, $i)), 3) : ($i === 0 ? 'মোট' : null);
        }

        return [
            'key' => $key, 'group' => $group, 'title' => $title, 'from' => $this->from, 'to' => $this->to,
            'columns' => array_map(fn ($c) => ['label' => $c[0], 'type' => $c[1]], $columns),
            'rows' => array_values($rows),
            'total' => $rows && array_filter($total, fn ($t) => is_float($t) || is_int($t)) ? $total : null,
        ];
    }

    // ---------- shared queries ----------
    private function sales(string $status = 'active'): Builder
    {
        return DB::table('sales')->whereIn('sales.warehouse_id', $this->wh)->where('sales.status', $status)->whereBetween('sales.date', [$this->from, $this->to]);
    }

    private function returns(): Builder
    {
        return DB::table('sale_returns as r')->join('sales', 'sales.id', '=', 'r.sale_id')->whereIn('r.warehouse_id', $this->wh)->whereBetween('r.date', [$this->from, $this->to]);
    }

    private function purchases(): Builder
    {
        return DB::table('purchases')->whereIn('purchases.warehouse_id', $this->wh)->where('purchases.status', 'active')->whereBetween('purchases.date', [$this->from, $this->to]);
    }

    private function between(string $table, string $column = 'date'): Builder
    {
        return DB::table($table)->whereBetween($table.'.'.$column, [$this->from, $this->to]);
    }

    private function names(string $table): array
    {
        return DB::table($table)->pluck('name', 'id')->all();
    }

    private function variantInfo(): array
    {
        return DB::table('variants')->join('products', 'products.id', '=', 'variants.product_id')->orderBy('products.name')
            ->select('variants.*', 'products.name as product')->get()->keyBy('id')->all();
    }

    private static function name(object $v): string
    {
        return $v->product.' · '.$v->label;
    }

    private static function unit(object $v): string
    {
        return $v->kind === 'loose' ? 'কেজি' : 'টি';
    }

    private static function day(?string $d): string
    {
        return $d ? date('d/m/Y', strtotime($d)) : '';
    }

    /** Sales and returns summed per period. */
    private function salesBy(int $length): array
    {
        $agg = [];
        foreach ($this->sales()->selectRaw('date, count(*) n, sum(total) total, sum(discount) discount, sum(paid) paid')->groupBy('date')->get() as $r) {
            $k = substr($r->date, 0, $length);
            $a = $agg[$k] ?? [0, 0, 0, 0, 0];
            $agg[$k] = [$a[0] + $r->n, $a[1] + $r->total, $a[2] + $r->discount, $a[3] + $r->paid, $a[4]];
        }
        foreach ($this->returns()->selectRaw('r.date, sum(r.total) total')->groupBy('r.date')->get() as $r) {
            $k = substr($r->date, 0, $length);
            $agg[$k] ??= [0, 0, 0, 0, 0];
            $agg[$k][4] += $r->total;
        }
        ksort($agg);

        return $agg;
    }

    private function periodColumns(string $label): array
    {
        return [[$label, 'text'], ['বিল', 'num'], ['বিক্রি', 'money'], ['ছাড়', 'money'], ['বিলে আদায়', 'money'], ['বিলে বাকি', 'money'], ['ফেরত', 'money'], ['নিট বিক্রি', 'money']];
    }

    private function periodRow(string $label, array $a): array
    {
        return [$label, $a[0], Num::tk($a[1]), Num::tk($a[2]), Num::tk($a[3]), Num::tk($a[1] - $a[3]), Num::tk($a[4]), Num::tk($a[1] - $a[4])];
    }

    // ---------- sales ----------
    private function salesDaily(): array
    {
        $rows = [];
        foreach ($this->salesBy(10) as $d => $a) {
            $rows[] = $this->periodRow(self::day($d), $a);
        }

        return [$this->periodColumns('তারিখ'), $rows];
    }

    private function salesMonthly(): array
    {
        $rows = [];
        foreach ($this->salesBy(7) as $m => $a) {
            $rows[] = $this->periodRow(date('m/Y', strtotime($m.'-01')), $a);
        }

        return [$this->periodColumns('মাস'), $rows];
    }

    private function billRows(string $status): array
    {
        return $this->sales($status)->leftJoin('parties', 'parties.id', '=', 'sales.party_id')->join('users', 'users.id', '=', 'sales.user_id')
            ->orderBy('sales.id')->select('sales.*', 'parties.name as customer', 'users.name as staff')->get()->all();
    }

    private function salesBills(): array
    {
        return [
            [['তারিখ', 'date'], ['মেমো', 'text'], ['কাস্টমার', 'text'], ['বিক্রেতা', 'text'], ['মোট', 'money'], ['আদায়', 'money'], ['বাকি', 'money']],
            array_map(fn ($s) => [self::day($s->date), (string) $s->id, $s->customer ?? 'নগদ ক্রেতা', $s->staff, Num::tk($s->total), Num::tk($s->paid), Num::tk($s->total - $s->paid)], $this->billRows('active')),
        ];
    }

    private function salesVoid(): array
    {
        return [
            [['তারিখ', 'date'], ['মেমো', 'text'], ['কাস্টমার', 'text'], ['বিক্রেতা', 'text'], ['টাকা', 'money'], ['কারণ', 'text']],
            array_map(fn ($s) => [self::day($s->date), (string) $s->id, $s->customer ?? 'নগদ ক্রেতা', $s->staff, Num::tk($s->total), $s->void_reason], $this->billRows('void')),
        ];
    }

    private function salesDiscount(): array
    {
        return [
            [['তারিখ', 'date'], ['মেমো', 'text'], ['কাস্টমার', 'text'], ['বিক্রেতা', 'text'], ['বিল', 'money'], ['ছাড়', 'money']],
            array_values(array_map(fn ($s) => [self::day($s->date), (string) $s->id, $s->customer ?? 'নগদ ক্রেতা', $s->staff, Num::tk($s->total), Num::tk($s->discount)],
                array_filter($this->billRows('active'), fn ($s) => $s->discount > 0))),
        ];
    }

    /** variant_id => [sold qty, sold value, cost] net of returns, with bill discounts shared over items. */
    private function soldByVariant(): array
    {
        $out = [];
        $items = $this->sales()->join('sale_items as i', 'i.sale_id', '=', 'sales.id')
            ->select('i.variant_id', 'i.qty', 'i.total', 'i.cost', 'sales.subtotal', 'sales.discount')->get();
        foreach ($items as $i) {
            $value = $i->subtotal > 0 ? $i->total * ($i->subtotal - $i->discount) / $i->subtotal : 0;
            $o = $out[$i->variant_id] ?? [0, 0, 0];
            $out[$i->variant_id] = [$o[0] + $i->qty, $o[1] + $value, $o[2] + $i->cost];
        }
        $back = $this->returns()->join('sale_return_items as ri', 'ri.sale_return_id', '=', 'r.id')->join('sale_items as i', 'i.id', '=', 'ri.sale_item_id')
            ->select('i.variant_id', 'ri.qty', 'ri.total', 'i.cost', 'i.qty as sold', 'r.damaged')->get();
        foreach ($back as $b) {
            $o = $out[$b->variant_id] ?? [0, 0, 0];
            $cost = $b->damaged ? 0 : $b->cost * $b->qty / $b->sold;
            $out[$b->variant_id] = [$o[0] - $b->qty, $o[1] - $b->total, $o[2] - $cost];
        }

        return $out;
    }

    private function salesProduct(): array
    {
        $sold = $this->soldByVariant();
        $rows = [];
        foreach ($this->variantInfo() as $id => $v) {
            if (isset($sold[$id])) {
                $rows[] = [self::name($v), Num::show($v->kind, $sold[$id][0]), self::unit($v), round($sold[$id][0] * ($v->kind === 'loose' ? 1 : $v->weight_g) / 1000, 3), Num::tk(round($sold[$id][1]))];
            }
        }

        return [[['পণ্য', 'text'], ['পরিমাণ', 'qty'], ['একক', 'text'], ['ওজন (কেজি)', 'num'], ['বিক্রি', 'money']], $rows];
    }

    private function salesCustomer(): array
    {
        $names = $this->names('parties');
        $rows = $this->sales()->selectRaw('party_id, count(*) n, sum(total) total, sum(paid) paid')->groupBy('party_id')->orderByDesc('total')->get()
            ->map(fn ($r) => [$r->party_id ? $names[$r->party_id] : 'নগদ ক্রেতা', (int) $r->n, Num::tk($r->total), Num::tk($r->paid), Num::tk($r->total - $r->paid)])->all();

        return [[['কাস্টমার', 'text'], ['বিল', 'num'], ['বিক্রি', 'money'], ['বিলে আদায়', 'money'], ['বিলে বাকি', 'money']], $rows];
    }

    private function salesWarehouse(): array
    {
        $names = $this->names('warehouses');
        $rows = $this->sales()->selectRaw('warehouse_id, count(*) n, sum(total) total, sum(paid) paid')->groupBy('warehouse_id')->get()
            ->map(fn ($r) => [$names[$r->warehouse_id], (int) $r->n, Num::tk($r->total), Num::tk($r->paid), Num::tk($r->total - $r->paid)])->all();

        return [[['গুদাম', 'text'], ['বিল', 'num'], ['বিক্রি', 'money'], ['বিলে আদায়', 'money'], ['বিলে বাকি', 'money']], $rows];
    }

    private function salesMethod(): array
    {
        $names = $this->names('accounts');
        $rows = $this->sales()->join('account_entries as e', fn ($j) => $j->on('e.ref_id', '=', 'sales.id')->where('e.ref_type', 'sale')->where('e.type', 'sale'))
            ->selectRaw('e.account_id, count(*) n, sum(e.amount) amount')->groupBy('e.account_id')->get()
            ->map(fn ($r) => [$names[$r->account_id], (int) $r->n, Num::tk($r->amount)])->all();
        $due = (int) $this->sales()->sum(DB::raw('total - paid'));
        if ($due) {
            $rows[] = ['বাকি', (int) $this->sales()->whereColumn('total', '>', 'paid')->count(), Num::tk($due)];
        }

        return [[['মাধ্যম', 'text'], ['বিল', 'num'], ['টাকা', 'money']], $rows];
    }

    private function salesReturns(): array
    {
        $names = $this->names('parties');
        $rows = $this->returns()->orderBy('r.id')->select('r.*', 'sales.party_id')->get()
            ->map(fn ($r) => [self::day($r->date), (string) $r->sale_id, $r->party_id ? $names[$r->party_id] : 'নগদ ক্রেতা', $r->damaged ? 'নষ্ট' : 'ভালো', Num::tk($r->total), Num::tk($r->refund)])->all();

        return [[['তারিখ', 'date'], ['মেমো', 'text'], ['কাস্টমার', 'text'], ['মালের অবস্থা', 'text'], ['ফেরত মূল্য', 'money'], ['নগদ ফেরত', 'money']], $rows];
    }

    // ---------- purchases ----------
    private function purchaseList(): array
    {
        $rows = $this->purchases()->join('parties', 'parties.id', '=', 'purchases.party_id')->orderBy('purchases.date')->orderBy('purchases.id')
            ->select('purchases.*', 'parties.name as supplier')
            ->selectRaw('(select coalesce(sum(total), 0) from purchase_returns where purchase_id = purchases.id) as sent_back')->get()
            ->map(fn ($p) => [self::day($p->date), $p->invoice_no ?: (string) $p->id, $p->supplier, Num::tk($p->total), Num::tk($p->sent_back), Num::tk($p->paid), Num::tk($p->total - $p->paid), Num::tk($p->transport + $p->labour)])->all();

        return [[['তারিখ', 'date'], ['চালান', 'text'], ['সাপ্লায়ার', 'text'], ['বিল', 'money'], ['ফেরত', 'money'], ['সাথে পরিশোধ', 'money'], ['কেনার সময় বাকি', 'money'], ['পরিবহন+লেবার', 'money']], $rows];
    }

    private function purchaseSupplier(): array
    {
        $names = $this->names('parties');
        $back = $this->purchases()->join('purchase_returns as pr', 'pr.purchase_id', '=', 'purchases.id')
            ->selectRaw('party_id, sum(pr.total) a')->groupBy('party_id')->pluck('a', 'party_id');
        $rows = $this->purchases()->selectRaw('party_id, count(*) n, sum(total) total, sum(paid) paid')->groupBy('party_id')->get()
            ->map(fn ($r) => [$names[$r->party_id], (int) $r->n, Num::tk($r->total), Num::tk($back[$r->party_id] ?? 0), Num::tk($r->paid), Num::tk($r->total - $r->paid)])->all();

        return [[['সাপ্লায়ার', 'text'], ['চালান', 'num'], ['বিল', 'money'], ['ফেরত', 'money'], ['সাথে পরিশোধ', 'money'], ['কেনার সময় বাকি', 'money']], $rows];
    }

    private function purchaseProduct(): array
    {
        $info = $this->variantInfo();
        $rows = $this->purchases()->join('purchase_items as i', 'i.purchase_id', '=', 'purchases.id')
            ->selectRaw('i.variant_id, sum(i.qty - i.returned_qty) qty, sum(i.total * 1.0 * (i.qty - i.returned_qty) / i.qty) total, sum(i.landed * 1.0 * (i.qty - i.returned_qty) / i.qty) landed')->groupBy('i.variant_id')->get()
            ->map(function ($r) use ($info) {
                $v = $info[$r->variant_id];

                return [self::name($v), Num::show($v->kind, $r->qty), self::unit($v), Num::tk(round($r->total)), Num::tk(round($r->landed))];
            })->all();

        return [[['পণ্য', 'text'], ['পরিমাণ', 'qty'], ['একক', 'text'], ['কেনা দাম', 'money'], ['খরচসহ', 'money']], $rows];
    }

    private function purchaseReturns(): array
    {
        $rows = DB::table('purchase_returns as r')->join('purchases as p', 'p.id', '=', 'r.purchase_id')->join('parties', 'parties.id', '=', 'p.party_id')
            ->whereIn('p.warehouse_id', $this->wh)->whereBetween('r.date', [$this->from, $this->to])->orderBy('r.id')
            ->select('r.*', 'parties.name as supplier', 'p.invoice_no')->get()
            ->map(fn ($r) => [self::day($r->date), $r->invoice_no ?: (string) $r->purchase_id, $r->supplier, Num::tk($r->total), Num::tk($r->refund)])->all();

        return [[['তারিখ', 'date'], ['চালান', 'text'], ['সাপ্লায়ার', 'text'], ['ফেরত মূল্য', 'money'], ['টাকা ফেরত', 'money']], $rows];
    }

    // ---------- stock ----------
    private function stockMap(): array
    {
        $map = [];
        foreach (DB::table('stocks')->whereIn('warehouse_id', $this->wh)->get() as $s) {
            $map[$s->variant_id][$s->warehouse_id] = $s->qty;
        }

        return $map;
    }

    private function stockCurrent(): array
    {
        $map = $this->stockMap();
        $rows = [];
        foreach ($this->variantInfo() as $id => $v) {
            $qty = array_sum($map[$id] ?? []);
            if ($v->active || $qty) {
                $rows[] = [self::name($v), Num::show($v->kind, $qty), self::unit($v), round($qty * ($v->kind === 'loose' ? 1 : $v->weight_g) / 1000, 3)];
            }
        }

        return [[['পণ্য', 'text'], ['স্টক', 'qty'], ['একক', 'text'], ['ওজন (কেজি)', 'num']], $rows];
    }

    private function stockWarehouse(): array
    {
        $names = $this->names('warehouses');
        $map = $this->stockMap();
        $rows = [];
        foreach ($this->variantInfo() as $id => $v) {
            foreach ($map[$id] ?? [] as $w => $qty) {
                if ($qty) {
                    $rows[] = [$names[$w], self::name($v), Num::show($v->kind, $qty), self::unit($v)];
                }
            }
        }
        usort($rows, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return [[['গুদাম', 'text'], ['পণ্য', 'text'], ['স্টক', 'qty'], ['একক', 'text']], $rows];
    }

    private const MOVES = [
        'sale' => 'বিক্রি', 'purchase' => 'কেনা', 'sale_return' => 'বিক্রি ফেরত', 'purchase_return' => 'কেনা ফেরত', 'transfer_out' => 'পাঠানো',
        'transfer_in' => 'গ্রহণ', 'shortage' => 'ঘাটতি', 'repack_out' => 'ভাঙা/প্যাক', 'repack_in' => 'তৈরি', 'adjust' => 'সমন্বয়', 'opening' => 'শুরুর স্টক', 'void' => 'বাতিল', 'revalue' => 'মূল্য সমন্বয়',
    ];

    private function stockLedger(): array
    {
        $info = $this->variantInfo();
        $names = $this->names('warehouses');
        // a very long range keeps the newest 5000 rows
        $rows = $this->between('stock_moves')->whereIn('warehouse_id', $this->wh)->where('qty', '!=', 0)->orderByDesc('date')->orderByDesc('id')->limit(5000)->get()
            ->reverse()->values()->map(fn ($m) => [self::day($m->date), self::name($info[$m->variant_id]), $names[$m->warehouse_id], self::MOVES[$m->type] ?? $m->type,
                Num::show($info[$m->variant_id]->kind, $m->qty), self::unit($info[$m->variant_id])])->all();

        return [[['তারিখ', 'date'], ['পণ্য', 'text'], ['গুদাম', 'text'], ['ধরন', 'text'], ['পরিমাণ (+/−)', 'qty'], ['একক', 'text']], $rows];
    }

    private function stockTransfers(): array
    {
        $info = $this->variantInfo();
        $names = $this->names('warehouses');
        $status = ['sent' => 'পথে', 'received' => 'গৃহীত', 'cancelled' => 'বাতিল'];
        $rows = $this->between('transfers')->join('transfer_items as i', 'i.transfer_id', '=', 'transfers.id')
            ->where(fn ($q) => $q->whereIn('from_warehouse_id', $this->wh)->orWhereIn('to_warehouse_id', $this->wh))
            ->orderBy('transfers.id')->select('transfers.*', 'i.variant_id', 'i.qty', 'i.received_qty')->get()
            ->map(fn ($t) => [self::day($t->date), $names[$t->from_warehouse_id], $names[$t->to_warehouse_id], self::name($info[$t->variant_id]),
                Num::show($info[$t->variant_id]->kind, $t->qty), $t->received_qty === null ? null : Num::show($info[$t->variant_id]->kind, $t->received_qty), $status[$t->status]])->all();

        return [[['তারিখ', 'date'], ['থেকে', 'text'], ['যেখানে', 'text'], ['পণ্য', 'text'], ['পাঠানো', 'qty'], ['গ্রহণ', 'qty'], ['অবস্থা', 'text']], $rows];
    }

    private function stockAdjust(): array
    {
        $info = $this->variantInfo();
        $names = $this->names('warehouses');
        $cost = $this->user->may('view_cost');
        $rows = $this->between('stock_moves')->whereIn('warehouse_id', $this->wh)->whereIn('type', $cost ? ['adjust', 'shortage', 'revalue'] : ['adjust', 'shortage'])->orderBy('id')->get()
            ->map(function ($m) use ($info, $names, $cost) {
                $table = ['stock_op' => 'stock_ops', 'transfer' => 'transfers', 'purchase' => 'purchases', 'purchase_return' => 'purchase_returns', 'sale_return' => 'sale_returns'][$m->ref_type];
                $note = DB::table($table)->where('id', $m->ref_id)->value('note');
                $row = [self::day($m->date), self::name($info[$m->variant_id]), $names[$m->warehouse_id], self::MOVES[$m->type], Num::show($info[$m->variant_id]->kind, $m->qty), $note];

                return $cost ? [...$row, Num::tk($m->cost)] : $row;
            })->all();
        $columns = [['তারিখ', 'date'], ['পণ্য', 'text'], ['গুদাম', 'text'], ['ধরন', 'text'], ['পরিমাণ', 'qty'], ['কারণ', 'text']];

        return [$cost ? [...$columns, ['মূল্য (+/−)', 'money']] : $columns, $rows];
    }

    private function stockLow(): array
    {
        $map = $this->stockMap();
        $rows = [];
        foreach ($this->variantInfo() as $id => $v) {
            $qty = array_sum($map[$id] ?? []);
            if ($v->active && $v->low_stock > 0 && $qty <= $v->low_stock) {
                $rows[] = [self::name($v), Num::show($v->kind, $qty), Num::show($v->kind, $v->low_stock), self::unit($v)];
            }
        }

        return [[['পণ্য', 'text'], ['স্টক', 'qty'], ['সীমা', 'qty'], ['একক', 'text']], $rows];
    }

    private function stockValue(): array
    {
        $map = $this->stockMap();
        $rows = [];
        foreach ($this->variantInfo() as $id => $v) {
            $qty = array_sum($map[$id] ?? []);
            if ($qty) {
                $rows[] = [self::name($v), Num::show($v->kind, $qty), self::unit($v), Num::tk($v->avg_cost),
                    Num::tk(Num::amount($v->kind, $qty, $v->avg_cost)), Num::tk(Num::amount($v->kind, $qty, $v->sale_price))];
            }
        }

        return [[['পণ্য', 'text'], ['স্টক', 'qty'], ['একক', 'text'], ['গড় ক্রয়দর', 'money'], ['ক্রয়মূল্যে', 'money'], ['বিক্রয়মূল্যে', 'money']], $rows, [4, 5]];
    }

    // ---------- dues and payables ----------
    /** Outstanding split by age: payments settle the oldest charges first. */
    public static function aging(int $partyId, int $balance): array
    {
        $buckets = [0, 0, 0, 0];
        $left = $balance;
        $charges = DB::table('party_entries')->where('party_id', $partyId)->where('amount', '>', 0)
            ->whereIn('type', ['sale', 'opening', 'purchase'])
            // cancelled documents do not count as charges
            ->whereNotExists(fn ($q) => $q->from('party_entries as v')->whereColumn('v.ref_type', 'party_entries.ref_type')
                ->whereColumn('v.ref_id', 'party_entries.ref_id')->where('v.type', 'void'))
            ->orderByDesc('date')->orderByDesc('id')->get();
        foreach ($charges as $c) {
            if ($left <= 0) {
                break;
            }
            $days = (strtotime(now()->toDateString()) - strtotime(substr($c->date, 0, 10))) / 86400;
            $take = min($left, $c->amount);
            $buckets[$days <= 30 ? 0 : ($days <= 60 ? 1 : ($days <= 90 ? 2 : 3))] += $take;
            $left -= $take;
        }
        $buckets[3] += max(0, $left);

        return $buckets;
    }

    private function balances(string $type): array
    {
        return DB::table('parties')->where('type', $type)->where('balance', '!=', 0)->orderByDesc('balance')->get()->all();
    }

    private function lastMoney(int $partyId): string
    {
        return self::day(DB::table('payments')->where(['party_id' => $partyId, 'status' => 'active'])->max('date'));
    }

    private function dueCustomers(): array
    {
        $rows = array_map(fn ($p) => [$p->name, $p->mobile, $p->address, Num::tk($p->balance), $this->lastMoney($p->id), self::day($p->promise_date)], $this->balances('customer'));

        return [[['কাস্টমার', 'text'], ['মোবাইল', 'text'], ['ঠিকানা', 'text'], ['বকেয়া (−অগ্রিম)', 'money'], ['শেষ আদায়', 'date'], ['দেওয়ার কথা', 'date']], $rows];
    }

    private function dueAging(): array
    {
        $rows = [];
        foreach ($this->balances('customer') as $p) {
            if ($p->balance > 0) {
                $rows[] = [$p->name, $p->mobile, ...array_map(Num::tk(...), self::aging($p->id, $p->balance)), Num::tk($p->balance)];
            }
        }

        return [[['কাস্টমার', 'text'], ['মোবাইল', 'text'], ['0–30 দিন', 'money'], ['31–60', 'money'], ['61–90', 'money'], ['90+', 'money'], ['মোট', 'money']], $rows];
    }

    private function paymentsOf(string $type): array
    {
        return $this->between('payments')->join('parties', 'parties.id', '=', 'payments.party_id')->join('accounts', 'accounts.id', '=', 'payments.account_id')
            ->join('users', 'users.id', '=', 'payments.user_id')->where('parties.type', $type)->where('payments.status', 'active')->orderBy('payments.id')
            ->select('payments.*', 'parties.name as party', 'accounts.name as account', 'users.name as staff')->get()
            ->map(fn ($p) => [self::day($p->date), (string) $p->id, $p->party, $p->account, $p->staff, Num::tk($p->amount), $p->note])->all();
    }

    private function dueCollections(): array
    {
        return [[['তারিখ', 'date'], ['রসিদ', 'text'], ['কাস্টমার', 'text'], ['মাধ্যম', 'text'], ['আদায়কারী', 'text'], ['টাকা', 'money'], ['নোট', 'text']], $this->paymentsOf('customer')];
    }

    private function payablePayments(): array
    {
        return [[['তারিখ', 'date'], ['নং', 'text'], ['সাপ্লায়ার', 'text'], ['মাধ্যম', 'text'], ['দিয়েছেন', 'text'], ['টাকা', 'money'], ['নোট', 'text']], $this->paymentsOf('supplier')];
    }

    private function payableSuppliers(): array
    {
        $rows = array_map(fn ($p) => [$p->name, $p->mobile, Num::tk($p->balance), $this->lastMoney($p->id)], $this->balances('supplier'));

        return [[['সাপ্লায়ার', 'text'], ['মোবাইল', 'text'], ['দেনা (−অগ্রিম)', 'money'], ['শেষ পেমেন্ট', 'date']], $rows];
    }

    private function statement(string $type, array $labels): array
    {
        $party = $this->party ? DB::table('parties')->where(['id' => $this->party, 'type' => $type])->first() : null;
        if (! $party) {
            Ledger::fail($type === 'customer' ? 'কাস্টমার বাছুন' : 'সাপ্লায়ার বাছুন', 'party_id');
        }
        $running = (int) DB::table('party_entries')->where('party_id', $party->id)->where('date', '<', $this->from)->sum('amount');
        $rows = [[self::day($this->from), $party->name.' — আগের জের', null, null, Num::tk($running)]];
        foreach ($this->between('party_entries')->where('party_id', $party->id)->orderBy('date')->orderBy('id')->get() as $e) {
            $running += $e->amount;
            $rows[] = [self::day($e->date), $e->note, $e->amount > 0 ? Num::tk($e->amount) : null, $e->amount < 0 ? Num::tk(-$e->amount) : null, Num::tk($running)];
        }

        return [[['তারিখ', 'date'], ['বিবরণ', 'text'], [$labels[0], 'money'], [$labels[1], 'money'], ['ব্যালান্স', 'money']], $rows, [2, 3]];
    }

    private function statementCustomer(): array
    {
        return $this->statement('customer', ['নিয়েছেন', 'দিয়েছেন']);
    }

    private function statementSupplier(): array
    {
        return $this->statement('supplier', ['কেনা', 'পরিশোধ']);
    }

    // ---------- profit ----------
    /**
     * Profit = net sales − cost of goods sold − expenses + stock adjustments/shortage + cash differences.
     * Expenses and cash differences are shop-wide, so they are left out when a single warehouse is chosen.
     */
    public function profit(): array
    {
        $allShop = count($this->wh) === DB::table('warehouses')->count();
        $months = [];
        $add = function (string $date, int $i, float $amount) use (&$months) {
            $months[substr($date, 0, 7)] ??= [0, 0, 0, 0];
            $months[substr($date, 0, 7)][$i] += $amount;
        };
        foreach ($this->sales()->selectRaw('date, sum(total) t, sum(cost) c')->groupBy('date')->get() as $r) {
            $add($r->date, 0, $r->t);
            $add($r->date, 1, $r->c);
        }
        foreach ($this->returns()->selectRaw('r.date, sum(r.total) t, sum(r.cost) c')->groupBy('r.date')->get() as $r) {
            $add($r->date, 0, -$r->t);
            $add($r->date, 1, -$r->c);
        }
        if ($allShop) {
            foreach ($this->between('expenses')->where('status', 'active')->selectRaw('date, sum(amount) a')->groupBy('date')->get() as $r) {
                $add($r->date, 2, $r->a);
            }
            foreach ($this->between('account_entries')->where('type', 'cash_diff')->get() as $r) {
                $add($r->date, 3, $r->amount);
            }
        }
        foreach ($this->between('stock_moves')->whereIn('warehouse_id', $this->wh)->whereIn('type', ['adjust', 'shortage', 'revalue'])->get() as $r) {
            $add($r->date, 3, $r->cost);
        }
        // goods returned to a supplier leave at their full cost; the carrying cost in it is not paid back
        foreach (DB::table('purchase_returns as r')->join('purchases as p', 'p.id', '=', 'r.purchase_id')->whereIn('p.warehouse_id', $this->wh)
            ->whereBetween('r.date', [$this->from, $this->to])->select('r.date', 'r.total')->get() as $r) {
            $add($r->date, 3, $r->total);
        }
        foreach ($this->between('stock_moves')->whereIn('warehouse_id', $this->wh)->where('type', 'purchase_return')->get() as $r) {
            $add($r->date, 3, $r->cost);
        }
        ksort($months);

        return $months;
    }

    private function profitSummary(): array
    {
        $rows = [];
        foreach ($this->profit() as $m => [$sales, $cost, $expense, $other]) {
            $rows[] = [date('m/Y', strtotime($m.'-01')), Num::tk($sales), Num::tk($cost), Num::tk($sales - $cost), Num::tk($expense), Num::tk($other), Num::tk($sales - $cost - $expense + $other)];
        }

        return [[['মাস', 'text'], ['নিট বিক্রি', 'money'], ['পণ্যের ক্রয়মূল্য', 'money'], ['মোট লাভ', 'money'], ['খরচ', 'money'], ['ঘাটতি/সমন্বয়', 'money'], ['নিট লাভ', 'money']], $rows];
    }

    private function profitProduct(): array
    {
        $sold = $this->soldByVariant();
        $rows = [];
        foreach ($this->variantInfo() as $id => $v) {
            if (isset($sold[$id])) {
                [$qty, $value, $cost] = $sold[$id];
                $rows[] = [self::name($v), Num::show($v->kind, $qty), Num::tk(round($value)), Num::tk(round($cost)), Num::tk(round($value - $cost))];
            }
        }

        return [[['পণ্য', 'text'], ['পরিমাণ', 'qty'], ['বিক্রি', 'money'], ['ক্রয়মূল্য', 'money'], ['লাভ', 'money']], $rows];
    }

    private function profitBill(): array
    {
        $rows = array_map(fn ($s) => [self::day($s->date), (string) $s->id, $s->customer ?? 'নগদ ক্রেতা', Num::tk($s->total), Num::tk($s->cost), Num::tk($s->total - $s->cost)], $this->billRows('active'));

        return [[['তারিখ', 'date'], ['মেমো', 'text'], ['কাস্টমার', 'text'], ['বিল', 'money'], ['ক্রয়মূল্য', 'money'], ['লাভ', 'money']], $rows];
    }

    // ---------- cash ----------
    private function cashDaily(): array
    {
        $accounts = fn ($q) => $this->account ? $q->where('account_id', $this->account) : $q;
        $running = (int) $accounts(DB::table('account_entries')->where('date', '<', $this->from))->sum('amount');
        $rows = [[self::day($this->from), 'আগের জের', null, null, Num::tk($running)]];
        $days = $accounts($this->between('account_entries'))
            ->selectRaw('date, sum(case when amount > 0 then amount else 0 end) i, sum(case when amount < 0 then -amount else 0 end) o')->groupBy('date')->orderBy('date')->get();
        foreach ($days as $d) {
            $running += $d->i - $d->o;
            $rows[] = [self::day($d->date), 'দিনের লেনদেন', Num::tk($d->i), Num::tk($d->o), Num::tk($running)];
        }

        return [[['তারিখ', 'date'], ['বিবরণ', 'text'], ['জমা', 'money'], ['খরচ/উত্তোলন', 'money'], ['ব্যালান্স', 'money']], $rows, [2, 3]];
    }

    private function cashAccounts(): array
    {
        $rows = [];
        foreach (DB::table('accounts')->orderBy('id')->get() as $a) {
            $open = (int) DB::table('account_entries')->where('account_id', $a->id)->where('date', '<', $this->from)->sum('amount');
            $in = (int) $this->between('account_entries')->where('account_id', $a->id)->where('amount', '>', 0)->sum('amount');
            $out = -(int) $this->between('account_entries')->where('account_id', $a->id)->where('amount', '<', 0)->sum('amount');
            $rows[] = [$a->name, Num::tk($open), Num::tk($in), Num::tk($out), Num::tk($open + $in - $out)];
        }

        return [[['অ্যাকাউন্ট', 'text'], ['শুরুতে', 'money'], ['জমা', 'money'], ['খরচ', 'money'], ['শেষে', 'money']], $rows];
    }

    private function cashClosings(): array
    {
        $accounts = $this->names('accounts');
        $users = $this->names('users');
        $rows = $this->between('day_closings')->orderBy('date')->get()
            ->map(fn ($c) => [self::day($c->date), $accounts[$c->account_id], $users[$c->user_id], Num::tk($c->system_amount), Num::tk($c->counted), Num::tk($c->counted - $c->system_amount), $c->note])->all();

        return [[['তারিখ', 'date'], ['অ্যাকাউন্ট', 'text'], ['স্টাফ', 'text'], ['হিসাবে', 'money'], ['গণনায়', 'money'], ['পার্থক্য', 'money'], ['কারণ', 'text']], $rows, [5]];
    }

    private function expenseCategory(): array
    {
        $rows = $this->between('expenses')->where('status', 'active')->selectRaw('category, count(*) n, sum(amount) a')->groupBy('category')->orderByDesc('a')->get()
            ->map(fn ($r) => [$r->category, (int) $r->n, Num::tk($r->a)])->all();

        return [[['ধরন', 'text'], ['বার', 'num'], ['টাকা', 'money']], $rows];
    }

    private function expenseDate(): array
    {
        $accounts = $this->names('accounts');
        $users = $this->names('users');
        $rows = $this->between('expenses')->where('status', 'active')->orderBy('date')->orderBy('id')->get()
            ->map(fn ($e) => [self::day($e->date), $e->category, $accounts[$e->account_id], $users[$e->user_id], Num::tk($e->amount), $e->note])->all();

        return [[['তারিখ', 'date'], ['ধরন', 'text'], ['অ্যাকাউন্ট', 'text'], ['স্টাফ', 'text'], ['টাকা', 'money'], ['নোট', 'text']], $rows];
    }

    private function staffSales(): array
    {
        $sales = $this->sales()->selectRaw('user_id, count(*) n, sum(total) total, sum(total - paid) due, sum(paid) paid')->groupBy('user_id')->get()->keyBy('user_id');
        $collected = $this->between('payments')->join('parties', 'parties.id', '=', 'payments.party_id')->where('parties.type', 'customer')
            ->where('payments.status', 'active')->selectRaw('user_id, sum(amount) a')->groupBy('user_id')->pluck('a', 'user_id');
        $rows = [];
        foreach ($this->names('users') as $id => $name) {
            $s = $sales[$id] ?? null;
            if ($s || isset($collected[$id])) {
                $rows[] = [$name, (int) ($s->n ?? 0), Num::tk($s->total ?? 0), Num::tk($s->paid ?? 0), Num::tk($s->due ?? 0), Num::tk($collected[$id] ?? 0)];
            }
        }

        return [[['স্টাফ', 'text'], ['বিল', 'num'], ['বিক্রি', 'money'], ['বিলে আদায়', 'money'], ['বাকিতে', 'money'], ['বকেয়া আদায়', 'money']], $rows];
    }

    private function staffChanges(): array
    {
        $labels = ['sale_void' => 'বিল বাতিল', 'purchase_void' => 'চালান বাতিল', 'price_changed' => 'বিক্রিতে দাম বদল', 'price_list_changed' => 'মূল্য তালিকা বদল', 'price_change' => 'কেনার সময় দাম বদল',
            'payment_void' => 'পেমেন্ট বাতিল', 'expense_void' => 'খরচ বাতিল', 'money_move_void' => 'স্থানান্তর বাতিল', 'sale_return' => 'বিক্রি ফেরত', 'stock_adjust' => 'স্টক সমন্বয়'];
        $users = $this->names('users');
        $rows = DB::table('audit_logs')->whereIn('action', array_keys($labels))->whereBetween('created_at', [$this->from.' 00:00:00', $this->to.' 23:59:59'])->orderBy('id')->get()
            ->map(fn ($a) => [date('d/m/Y h:i A', strtotime($a->created_at)), $users[$a->user_id] ?? '', $labels[$a->action], $a->subject,
                collect(json_decode((string) $a->detail, true) ?: [])->filter()->map(fn ($v, $k) => ['reason' => 'কারণ', 'total' => 'টাকা', 'amount' => 'টাকা', 'list' => 'আগের দাম', 'sold' => 'বিক্রি দাম', 'from' => 'আগে', 'to' => 'এখন', 'note' => 'নোট'][$k].': '.$v)->implode(', ')])->all();

        return [[['সময়', 'date'], ['স্টাফ', 'text'], ['কাজ', 'text'], ['বিষয়', 'text'], ['বিস্তারিত', 'text']], $rows];
    }

    private function smsLog(): array
    {
        $status = ['queued' => 'অপেক্ষায়', 'sending' => 'পাঠানো হচ্ছে', 'sent' => 'পাঠানো হয়েছে', 'failed' => 'ব্যর্থ'];
        $rows = DB::table('sms_logs')->whereBetween('created_at', [$this->from.' 00:00:00', $this->to.' 23:59:59'])->orderBy('id')->get()
            ->map(fn ($s) => [date('d/m/Y h:i A', strtotime($s->created_at)), $s->mobile, $s->message, $status[$s->status], $s->response])->all();

        return [[['সময়', 'date'], ['মোবাইল', 'text'], ['বার্তা', 'text'], ['অবস্থা', 'text'], ['উত্তর', 'text']], $rows];
    }
}
