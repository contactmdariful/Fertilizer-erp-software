<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ledger;
use App\Services\Sms;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PartyController extends Controller
{
    private function guard(string $type): void
    {
        if ($type === 'supplier') {
            $this->need('purchase', 'money', 'reports');
        }
    }

    public static function present(object $p): array
    {
        return [
            'id' => $p->id, 'type' => $p->type, 'name' => $p->name, 'mobile' => $p->mobile, 'address' => $p->address,
            'balance' => Num::tk($p->balance), 'credit_limit' => Num::tk($p->credit_limit), 'promise_date' => $p->promise_date,
            'sms_enabled' => (bool) $p->sms_enabled, 'active' => (bool) $p->active,
        ];
    }

    public function index(Request $r)
    {
        $type = $r->input('type') === 'supplier' ? 'supplier' : 'customer';
        $this->guard($type);
        $q = trim((string) $r->input('q'));
        $page = DB::table('parties')->where('type', $type)
            // money owed is shown even for a party that has been switched off
            ->when(! $r->boolean('all') && ! $r->boolean('due'), fn ($x) => $x->where('active', true))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('name', 'like', "%$q%")->orWhere('mobile', 'like', "%$q%")))
            ->when($r->boolean('due'), fn ($x) => $x->where('balance', '>', 0)->orderByDesc('balance'))
            ->orderBy('name')->paginate(max(1, min(500, $r->integer('per_page', 50))));

        return $page->through(fn ($p) => self::present($p));
    }

    public function store(Request $r, ?int $id = null)
    {
        $data = $r->validate([
            'type' => 'required|in:customer,supplier', 'name' => 'required|string|max:120',
            'mobile' => ['nullable', 'regex:/^01\d{9}$/'], 'address' => 'nullable|string|max:250',
            'credit_limit' => 'nullable|numeric|min:0', 'promise_date' => 'nullable|date',
            'opening' => 'nullable|numeric', 'sms_enabled' => 'boolean', 'active' => 'boolean', 'allow_duplicate' => 'boolean',
        ], ['mobile.regex' => '11 সংখ্যার মোবাইল নম্বর দিন']);
        $type = $data['type'];
        $this->need($type === 'supplier' ? 'purchase' : 'sell', 'money');
        $old = $id ? DB::table('parties')->where('id', $id)->first() : null;
        abort_if($id && (! $old || $old->type !== $type), 404);

        if (! empty($data['mobile']) && empty($data['allow_duplicate'])) {
            $same = DB::table('parties')->where(['type' => $type, 'mobile' => $data['mobile']])->where('id', '!=', $id ?? 0)->value('name');
            if ($same) {
                Ledger::fail("এই নম্বরে আগে থেকেই আছেন: $same", 'mobile');
            }
        }
        $row = [
            'name' => $data['name'], 'mobile' => $data['mobile'] ?? null, 'address' => $data['address'] ?? null,
            'promise_date' => $data['promise_date'] ?? null, 'sms_enabled' => $data['sms_enabled'] ?? true, 'updated_at' => now(),
        ];
        // Limits, opening balances and switching off are sensitive
        if ($this->me()->isOwner()) {
            $row['credit_limit'] = Num::paisa($data['credit_limit'] ?? 0);
            $row['active'] = $data['active'] ?? true;
        }

        // the shop's usual credit limit applies to a new customer unless another is given
        // (the owner typing 0 means no limit)
        if (! $id && $type === 'customer' && (! $this->me()->isOwner() || ! isset($data['credit_limit']))) {
            $default = (float) DB::table('settings')->where('key', 'default_credit_limit')->value('value');
            if ($default > 0) {
                $row['credit_limit'] = Num::paisa($default);
            }
        }

        return DB::transaction(function () use ($row, $data, $id, $type) {
            if ($id) {
                DB::table('parties')->where('id', $id)->update($row);
            } else {
                $id = DB::table('parties')->insertGetId($row + ['type' => $type, 'created_at' => now()]);
                if (! empty($data['opening'])) {
                    $this->ownerOnly();
                    Ledger::party($id, Num::paisa($data['opening']), 'opening', 'party', $id, now()->toDateString(), 'শুরুর ব্যালান্স');
                }
            }

            return self::present(DB::table('parties')->find($id));
        });
    }

    public function show(int $id)
    {
        $p = DB::table('parties')->find($id);
        abort_unless((bool) $p, 404);
        $this->guard($p->type);
        $running = 0;
        $entries = DB::table('party_entries')->where('party_id', $id)->orderBy('date')->orderBy('id')->get()
            ->map(function ($e) use (&$running) {
                $running += $e->amount;

                return [
                    'date' => $e->date, 'type' => $e->type, 'note' => $e->note, 'ref_type' => $e->ref_type, 'ref_id' => $e->ref_id,
                    'plus' => $e->amount > 0 ? Num::tk($e->amount) : null, 'minus' => $e->amount < 0 ? Num::tk(-$e->amount) : null,
                    'balance' => Num::tk($running),
                ];
            })->reverse()->values();

        return ['party' => self::present($p), 'entries' => $entries];
    }

    /** Send due reminders to chosen customers. */
    public function remind(Request $r)
    {
        $this->need('money', 'credit_sale');
        $ids = $r->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer'])['ids'];
        if (! Sms::config()['enabled']) {
            Ledger::fail('SMS চালু নেই');
        }
        $count = 0;
        foreach (DB::table('parties')->where('type', 'customer')->whereIn('id', $ids)->where('balance', '>', 0)->where('sms_enabled', true)->get() as $p) {
            $count += Sms::notify('reminder', $p->mobile, ['customer' => $p->name, 'due' => Num::tk($p->balance)], $p->id, force: true) ? 1 : 0;
        }

        return ['queued' => $count];
    }
}
