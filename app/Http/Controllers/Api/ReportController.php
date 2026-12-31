<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ledger;
use App\Services\Reports;
use App\Support\Num;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

class ReportController extends Controller
{
    private function allowed(string $key): bool
    {
        [$group, , $cost] = Reports::LIST[$key];
        $u = $this->me();
        if (! $u->may('reports') || ($cost && ! $u->may('view_cost'))) {
            return false;
        }

        return match ($group) {
            'স্টাফ', 'SMS' => $u->isOwner(),
            default => true,
        };
    }

    public function list()
    {
        return collect(Reports::LIST)->filter(fn ($r, $key) => $this->allowed($key))
            ->map(fn ($r, $key) => ['key' => $key, 'group' => $r[0], 'title' => $r[1]])->values();
    }

    private function engine(Request $r): Reports
    {
        $r->validate(['from' => 'nullable|date', 'to' => 'nullable|date', 'warehouse_id' => 'nullable|integer', 'party_id' => 'nullable|integer', 'account_id' => 'nullable|integer']);

        return new Reports(
            $this->me(),
            date('Y-m-d', strtotime($r->input('from') ?: now()->startOfMonth()->toDateString())),
            date('Y-m-d', strtotime($r->input('to') ?: now()->toDateString())),
            $r->integer('warehouse_id') ?: null, $r->integer('party_id') ?: null, $r->integer('account_id') ?: null,
        );
    }

    private function report(Request $r, string $key): array
    {
        // a statement of one party may be printed by anyone who handles that party's money
        $statement = str_starts_with($key, 'statement_') && $this->me()->may($key === 'statement_customer' ? 'sell' : 'money');
        abort_unless(isset(Reports::LIST[$key]), 404);
        abort_unless($statement || $this->allowed($key), 403, 'এই রিপোর্ট দেখার অনুমতি নেই');

        return $this->engine($r)->run($key);
    }

    public function show(Request $r, string $key)
    {
        return $this->report($r, $key);
    }

    public function export(Request $r, string $key, string $format)
    {
        if (! str_starts_with($key, 'statement_')) {
            $this->need('export');
        }
        $report = $this->report($r, $key);
        Ledger::audit('export', $report['title'], ['note' => $format]);

        return $format === 'pdf' ? $this->pdf($report) : $this->excel([$report], $report['title']);
    }

    /** Every permitted account in one workbook. */
    public function exportAll(Request $r)
    {
        $this->need('export');
        $keys = ['sales_bills', 'sales_product', 'purchase_list', 'stock_current', 'stock_value', 'due_customers', 'due_collections',
            'payable_suppliers', 'payable_payments', 'cash_accounts', 'cash_daily', 'expense_date', 'profit_summary', 'profit_product'];
        $engine = $this->engine($r);
        $reports = array_map(fn ($k) => $engine->run($k), array_values(array_filter($keys, fn ($k) => $this->allowed($k))));
        abort_unless((bool) $reports, 403);
        Ledger::audit('export', 'সব হিসাব');

        return $this->excel($reports, 'সব হিসাব');
    }

    private function shop(): string
    {
        return (string) (DB::table('settings')->where('key', 'shop_name')->value('value') ?: 'সার খাতা');
    }

    private function period(array $report): string
    {
        return date('d/m/Y', strtotime($report['from'])).' – '.date('d/m/Y', strtotime($report['to']));
    }

    private function excel(array $reports, string $name)
    {
        $sheets = array_map(function (array $rep) {
            $rows = [[$this->shop()], [$rep['title'].' ('.$this->period($rep).')'], array_column($rep['columns'], 'label'), ...$rep['rows']];
            $bold = [0, 1, 2];
            if ($rep['total']) {
                $bold[] = count($rows);
                $rows[] = $rep['total'];
            }

            return ['name' => $rep['title'], 'rows' => $rows, 'bold' => $bold,
                'widths' => array_map(fn ($c) => $c['type'] === 'text' ? 26 : 15, $rep['columns'])];
        }, $reports);
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        Xlsx::write($path, $sheets);

        return response()->download($path, $name.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    private function pdf(array $report)
    {
        if (count($report['rows']) > 3000) {
            Ledger::fail('PDF-এর জন্য তথ্য অনেক বেশি। তারিখের পরিসর ছোট করুন বা Excel নিন।');
        }
        $mpdf = self::mpdf(count($report['columns']) > 5 ? 'A4-L' : 'A4');
        $cell = function ($value, string $type, string $tag = 'td') {
            $numeric = in_array($type, ['money', 'qty', 'num']);
            $text = $value === null ? '' : ($type === 'money' && is_numeric($value) ? number_format((float) $value, 2) : (string) $value);

            return "<$tag".($numeric ? ' style="text-align:right"' : '').'>'.e($text)."</$tag>";
        };
        $types = array_column($report['columns'], 'type');
        $html = '<style>body{font-family:hindsiliguri;font-size:9.5pt;color:#102A43}h1{font-size:15pt;margin:0}p{margin:2px 0 8px;color:#52667A}'
            .'table{width:100%;border-collapse:collapse}th,td{border:0.2mm solid #cbd5e1;padding:4px 6px;text-align:left}th{background:#EEF2F6}tfoot td{font-weight:bold;background:#F4F6F9}</style>'
            .'<h1>'.e($this->shop()).'</h1><p>'.e($report['title']).' · '.e($this->period($report)).'</p><table repeat_header="1"><thead><tr>';
        foreach ($report['columns'] as $c) {
            $html .= $cell($c['label'], 'text', 'th');
        }
        $html .= '</tr></thead><tbody>';
        foreach ($report['rows'] as $row) {
            $html .= '<tr>';
            foreach ($row as $i => $v) {
                $html .= $cell($v, $types[$i]);
            }
            $html .= '</tr>';
        }
        if (! $report['rows']) {
            $html .= '<tr><td colspan="'.count($types).'">এই সময়ে কোনো তথ্য নেই</td></tr>';
        }
        if ($report['total']) {
            $html .= '<tr>';
            foreach ($report['total'] as $i => $v) {
                $html .= '<td style="font-weight:bold;text-align:'.(is_string($v) ? 'left' : 'right').'">'.($v === null ? '' : e($types[$i] === 'money' && ! is_string($v) ? number_format($v, 2) : (string) $v)).'</td>';
            }
            $html .= '</tr>';
        }
        $mpdf->SetFooter('{DATE d/m/Y}|'.$this->shop().'|{PAGENO}/{nbpg}');
        $mpdf->WriteHTML($html.'</tbody></table>');

        return response($mpdf->Output('', 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename*=UTF-8''".rawurlencode($report['title'].'.pdf'),
        ]);
    }

    public static function mpdf(mixed $format): Mpdf
    {
        $dirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fonts = (new FontVariables)->getDefaults()['fontdata'];
        $temp = storage_path('framework/mpdf');
        if (! is_dir($temp)) {
            mkdir($temp, 0775, true);
        }

        return new Mpdf([
            'mode' => 'utf-8', 'format' => $format, 'tempDir' => $temp, 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 14,
            'fontDir' => [...$dirs, resource_path('fonts')],
            'fontdata' => $fonts + ['hindsiliguri' => ['R' => 'HindSiliguri-Regular.ttf', 'B' => 'HindSiliguri-Bold.ttf', 'useOTL' => 0xFF]],
            'default_font' => 'hindsiliguri',
        ]);
    }

    public function dashboard(Request $r)
    {
        $engine = $this->engine($r);
        $u = $this->me();
        $mine = $u->warehouseIds();
        $wh = $r->integer('warehouse_id') && in_array($r->integer('warehouse_id'), $mine) ? [$r->integer('warehouse_id')] : $mine;
        $from = date('Y-m-d', strtotime($r->input('from') ?: now()->toDateString()));
        $to = date('Y-m-d', strtotime($r->input('to') ?: now()->toDateString()));
        $sales = DB::table('sales')->whereIn('warehouse_id', $wh)->where('status', 'active')->whereBetween('date', [$from, $to]);
        $money = $u->may('money') || $u->may('reports');

        $returned = (int) DB::table('sale_returns')->whereIn('warehouse_id', $wh)->whereBetween('date', [$from, $to])->sum('total');
        $cards = [
            'sales' => Num::tk((int) (clone $sales)->sum('total') - $returned),
            'bills' => (clone $sales)->count(),
            'due_new' => Num::tk((clone $sales)->sum(DB::raw('total - paid'))),
            'collection' => Num::tk(DB::table('account_entries')->whereIn('type', ['sale', 'collection', 'void'])->whereIn('ref_type', ['sale', 'payment'])
                ->whereBetween('date', [$from, $to])
                ->when(! $money, fn ($q) => $q->where('user_id', $u->id))
                ->where(fn ($q) => $q->where('ref_type', 'sale')->orWhereIn('ref_id', DB::table('payments')->join('parties', 'parties.id', '=', 'payments.party_id')->where('parties.type', 'customer')->select('payments.id')))
                ->sum('amount')),
            'customer_due' => Num::tk(DB::table('parties')->where('type', 'customer')->where('balance', '>', 0)->sum('balance')),
        ];
        if ($money) {
            $cards['supplier_due'] = Num::tk(DB::table('parties')->where('type', 'supplier')->where('balance', '>', 0)->sum('balance'));
            $cards['cash'] = Num::tk(DB::table('accounts')->sum('balance'));
        }
        if ($u->may('view_cost')) {
            $profit = (new Reports($u, $from, $to, $r->integer('warehouse_id') ?: null))->profit();
            $cards['profit'] = Num::tk(array_sum(array_map(fn ($m) => $m[0] - $m[1] - $m[2] + $m[3], $profit)));
        }

        // last 14 days of net sales for the chart
        $since = now()->subDays(13)->toDateString();
        $byDay = DB::table('sales')->whereIn('warehouse_id', $wh)->where('status', 'active')->where('date', '>=', $since)
            ->selectRaw('date, sum(total) a')->groupBy('date')->pluck('a', 'date')->mapWithKeys(fn ($a, $d) => [substr($d, 0, 10) => $a]);
        $chart = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = now()->subDays($i);
            $chart[] = ['label' => $d->format('d/m'), 'value' => Num::tk($byDay[$d->toDateString()] ?? 0)];
        }

        $top = DB::table('sales')->join('sale_items as i', 'i.sale_id', '=', 'sales.id')->join('variants as v', 'v.id', '=', 'i.variant_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')->whereIn('sales.warehouse_id', $wh)->where('sales.status', 'active')->whereBetween('sales.date', [$from, $to])
            ->selectRaw('p.name, v.label, v.kind, sum(i.qty - i.returned_qty) qty, sum(i.total) total')->groupBy('v.id', 'p.name', 'v.label', 'v.kind')->orderByDesc('total')->limit(6)->get()
            ->map(fn ($t) => ['name' => $t->name.' · '.$t->label, 'qty' => Num::show($t->kind, $t->qty).($t->kind === 'loose' ? ' কেজি' : 'টি'), 'total' => Num::tk($t->total)]);

        $stock = DB::table('warehouses as w')->leftJoin('stocks as s', 's.warehouse_id', '=', 'w.id')->leftJoin('variants as v', 'v.id', '=', 's.variant_id')
            ->whereIn('w.id', $wh)->selectRaw("w.id, w.name, sum(case when v.kind = 'loose' then s.qty else s.qty * v.weight_g end) grams")->groupBy('w.id', 'w.name')->orderBy('w.id')->get()
            ->map(fn ($s) => ['name' => $s->name, 'tons' => round($s->grams / 1_000_000, 3)]);

        $low = $u->may('reports') || $u->may('stock') || $u->may('purchase') ? $engine->run('stock_low')['rows'] : [];

        $old = [];
        foreach (DB::table('parties')->where('type', 'customer')->where('balance', '>', 0)->get() as $p) {
            $aged = Reports::aging($p->id, $p->balance);
            $over = $aged[1] + $aged[2] + $aged[3];
            if ($over > 0) {
                $old[] = ['id' => $p->id, 'name' => $p->name, 'mobile' => $p->mobile, 'due' => Num::tk($p->balance), 'old' => Num::tk($over)];
            }
        }
        usort($old, fn ($a, $b) => $b['old'] <=> $a['old']);

        $recent = DB::table('sales')->leftJoin('parties', 'parties.id', '=', 'sales.party_id')->whereIn('warehouse_id', $wh)->orderByDesc('sales.id')->limit(6)
            ->select('sales.*', 'parties.name as customer')->get()
            ->map(fn ($s) => ['id' => $s->id, 'customer' => $s->customer ?? 'নগদ ক্রেতা', 'total' => Num::tk($s->total), 'due' => Num::tk($s->total - $s->paid), 'status' => $s->status, 'time' => date('d/m h:i A', strtotime($s->created_at))]);

        $pending = DB::table('transfers')->where('status', 'sent')->whereIn('to_warehouse_id', $mine)->count();

        return ['cards' => $cards, 'chart' => $chart, 'top' => $top, 'stock' => $stock, 'low' => $low,
            'old_dues' => array_slice($old, 0, 6), 'recent' => $recent, 'pending_transfers' => $pending];
    }
}
