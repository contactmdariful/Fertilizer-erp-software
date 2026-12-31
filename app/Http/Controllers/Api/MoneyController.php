<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ledger;
use App\Services\Sms;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MoneyController extends Controller
{
    public function accounts()
    {
        // sellers need the list to choose how money arrived, but not the balances
        $see = $this->me()->may('money') || $this->me()->may('reports');

        return DB::table('accounts')->orderBy('id')->get()->map(fn ($a) => [
            'id' => $a->id, 'name' => $a->name, 'type' => $a->type, 'active' => (bool) $a->active,
            'balance' => $see ? Num::tk($a->balance) : null,
        ]);
    }

    public function saveAccount(Request $r, ?int $id = null)
    {
        $this->ownerOnly();
        $data = $r->validate(['name' => 'required|string|max:80', 'type' => 'required|in:cash,bkash,nagad,bank', 'opening' => 'nullable|numeric', 'active' => 'boolean']);
        $row = ['name' => $data['name'], 'type' => $data['type'], 'active' => $data['active'] ?? true, 'updated_at' => now()];

        return DB::transaction(function () use ($row, $data, $id) {
            if ($id) {
                $old = DB::table('accounts')->where('id', $id)->lockForUpdate()->first();
                abort_unless((bool) $old, 404);
                if (! $row['active'] && (int) $old->balance !== 0) {
                    Ledger::fail('এই অ্যাকাউন্টে টাকার হিসাব আছে। আগে ব্যালান্স শূন্য করুন, তারপর বন্ধ করুন।', 'active');
                }
                DB::table('accounts')->where('id', $id)->update($row);
            } else {
                $id = DB::table('accounts')->insertGetId($row + ['created_at' => now()]);
                Ledger::account($id, Num::paisa($data['opening'] ?? 0), 'opening', 'account', $id, now()->toDateString(), 'শুরুর ব্যালান্স');
            }

            return ['id' => $id];
        });
    }

    public function accountLedger(int $id)
    {
        $this->need('money', 'reports');

        return DB::table('account_entries')->where('account_id', $id)->orderByDesc('date')->orderByDesc('id')->paginate(50)
            ->through(fn ($e) => [
                'date' => $e->date, 'type' => $e->type, 'note' => $e->note,
                'in' => $e->amount > 0 ? Num::tk($e->amount) : null, 'out' => $e->amount < 0 ? Num::tk(-$e->amount) : null,
            ]);
    }

    /** Collect from a customer, or pay a supplier. */
    public function pay(Request $r)
    {
        $data = $r->validate(['party_id' => 'required|integer', 'account_id' => ['required', $this->activeAccount()], 'amount' => 'required|numeric|gt:0|max:100000000', 'note' => 'nullable|string|max:250', 'sms' => 'nullable|boolean']);
        $party = DB::table('parties')->find($data['party_id']);
        abort_unless((bool) $party, 404);
        $customer = $party->type === 'customer';
        $customer ? $this->need('sell', 'money') : $this->need('money');
        $amount = Num::paisa($data['amount']);

        $result = $this->once($r, 'payments', function (string $uuid) use ($r, $data, $party, $customer, $amount) {
            $date = $this->entryDate($r);
            $id = DB::table('payments')->insertGetId([
                'uuid' => $uuid, 'party_id' => $party->id, 'account_id' => $data['account_id'], 'user_id' => $this->me()->id,
                'date' => $date, 'amount' => $amount, 'note' => $data['note'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $note = ($customer ? 'আদায় রসিদ ' : 'পেমেন্ট ').$id;
            Ledger::party($party->id, -$amount, $customer ? 'collection' : 'payment', 'payment', $id, $date, $note);
            Ledger::account((int) $data['account_id'], $customer ? $amount : -$amount, $customer ? 'collection' : 'payment', 'payment', $id, $date, $party->name);

            return $id;
        });
        if (empty($result['repeated']) && $party->sms_enabled && ($data['sms'] ?? true)) {
            Sms::notify($customer ? 'collection' : 'supplier_payment', $party->mobile, [
                'customer' => $party->name, 'amount' => Num::tk($amount), 'due' => Num::tk($party->balance - $amount),
            ], $party->id);
        }

        return $result;
    }

    public function payments(Request $r)
    {
        $type = $r->input('type') === 'supplier' ? 'supplier' : 'customer';
        $type === 'supplier' ? $this->need('money', 'reports') : $this->need('sell', 'money', 'reports');

        return DB::table('payments')->join('parties', 'parties.id', '=', 'payments.party_id')
            ->join('users', 'users.id', '=', 'payments.user_id')->join('accounts', 'accounts.id', '=', 'payments.account_id')
            ->where('parties.type', $type)->orderByDesc('payments.id')
            ->select('payments.*', 'parties.name as party', 'users.name as staff', 'accounts.name as account')->paginate(50)
            ->through(fn ($p) => [
                'id' => $p->id, 'date' => $p->date, 'party' => $p->party, 'account' => $p->account, 'staff' => $p->staff,
                'amount' => Num::tk($p->amount), 'note' => $p->note, 'status' => $p->status,
            ]);
    }

    public function expenses()
    {
        $this->need('money', 'reports');

        return DB::table('expenses')->join('users', 'users.id', '=', 'expenses.user_id')->join('accounts', 'accounts.id', '=', 'expenses.account_id')
            ->orderByDesc('expenses.id')->select('expenses.*', 'users.name as staff', 'accounts.name as account')->paginate(50)
            ->through(fn ($e) => [
                'id' => $e->id, 'date' => $e->date, 'category' => $e->category, 'account' => $e->account, 'staff' => $e->staff,
                'amount' => Num::tk($e->amount), 'note' => $e->note, 'status' => $e->status, 'attachment' => $e->attachment,
            ]);
    }

    public function addExpense(Request $r)
    {
        $this->need('money');
        $data = $r->validate([
            'category' => 'required|string|max:60', 'account_id' => ['required', $this->activeAccount()], 'warehouse_id' => 'nullable|integer',
            'amount' => 'required|numeric|gt:0|max:100000000', 'note' => 'nullable|string|max:250', 'attachment' => 'nullable|image|max:5120',
        ]);
        $warehouse = empty($data['warehouse_id']) ? null : $this->warehouse((int) $data['warehouse_id']);
        $file = $this->storeImage($r->file('attachment'), 'expenses');

        return $this->once($r, 'expenses', function (string $uuid) use ($r, $data, $warehouse, $file) {
            $date = $this->entryDate($r);
            $amount = Num::paisa($data['amount']);
            $id = DB::table('expenses')->insertGetId([
                'uuid' => $uuid, 'category' => $data['category'], 'account_id' => $data['account_id'], 'warehouse_id' => $warehouse,
                'user_id' => $this->me()->id, 'date' => $date, 'amount' => $amount, 'note' => $data['note'] ?? null, 'attachment' => $file,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            Ledger::account((int) $data['account_id'], -$amount, 'expense', 'expense', $id, $date, $data['category']);

            return $id;
        });
    }

    /** Money between own accounts, and the owner putting money in or taking it out. */
    public function move(Request $r)
    {
        $data = $r->validate([
            'type' => 'required|in:transfer,deposit,withdraw', 'amount' => 'required|numeric|gt:0|max:1000000000', 'note' => 'nullable|string|max:250',
            'from_account_id' => ['required_unless:type,deposit', 'nullable', $this->activeAccount()],
            'to_account_id' => ['required_unless:type,withdraw', 'nullable', $this->activeAccount(), 'different:from_account_id'],
        ]);
        $data['type'] === 'transfer' ? $this->need('money') : $this->ownerOnly();

        return $this->once($r, 'money_moves', function (string $uuid) use ($r, $data) {
            $date = $this->entryDate($r);
            $amount = Num::paisa($data['amount']);
            $from = $data['type'] === 'deposit' ? null : (int) $data['from_account_id'];
            $to = $data['type'] === 'withdraw' ? null : (int) $data['to_account_id'];
            $id = DB::table('money_moves')->insertGetId([
                'uuid' => $uuid, 'type' => $data['type'], 'from_account_id' => $from, 'to_account_id' => $to, 'user_id' => $this->me()->id,
                'date' => $date, 'amount' => $amount, 'note' => $data['note'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($from) {
                Ledger::account($from, -$amount, $data['type'], 'money_move', $id, $date, $data['note'] ?? null);
            }
            if ($to) {
                Ledger::account($to, $amount, $data['type'], 'money_move', $id, $date, $data['note'] ?? null);
            }

            return $id;
        });
    }

    public function moves()
    {
        $this->need('money', 'reports');
        $names = DB::table('accounts')->pluck('name', 'id');

        return DB::table('money_moves')->orderByDesc('id')->paginate(50)->through(fn ($m) => [
            'id' => $m->id, 'date' => $m->date, 'type' => $m->type, 'from' => $names[$m->from_account_id] ?? null,
            'to' => $names[$m->to_account_id] ?? null, 'amount' => Num::tk($m->amount), 'note' => $m->note, 'status' => $m->status,
        ]);
    }

    /** Cancel a payment, expense or money move. */
    public function void(Request $r, string $kind, int $id)
    {
        $this->need('void');
        [$table, $ref] = ['payments' => ['payments', 'payment'], 'expenses' => ['expenses', 'expense'], 'moves' => ['money_moves', 'money_move']][$kind];
        $reason = $r->validate(['reason' => 'required|string|min:3|max:250'])['reason'];
        DB::transaction(function () use ($table, $ref, $id, $reason) {
            $row = DB::table($table)->where('id', $id)->lockForUpdate()->first();
            if (! $row || $row->status !== 'active') {
                Ledger::fail('এটি আগেই বাতিল হয়েছে বা পাওয়া যায়নি');
            }
            $this->openDay($row->date);
            Ledger::reverse($ref, $id);
            DB::table($table)->where('id', $id)->update(['status' => 'void', 'void_reason' => $reason, 'updated_at' => now()]);
            Ledger::audit($ref.'_void', $ref.' '.$id, ['reason' => $reason, 'amount' => Num::tk($row->amount)]);
        });

        return ['ok' => true];
    }

    public function closings()
    {
        $this->need('money', 'reports');

        return DB::table('day_closings')->join('accounts', 'accounts.id', '=', 'day_closings.account_id')
            ->join('users', 'users.id', '=', 'day_closings.user_id')->orderByDesc('date')->orderByDesc('day_closings.id')
            ->select('day_closings.*', 'accounts.name as account', 'users.name as staff')->paginate(50)
            ->through(fn ($c) => [
                'date' => $c->date, 'account' => $c->account, 'staff' => $c->staff, 'system' => Num::tk($c->system_amount),
                'counted' => Num::tk($c->counted), 'difference' => Num::tk($c->counted - $c->system_amount), 'note' => $c->note,
            ]);
    }

    /** Record today's counted money; a difference is booked so the account matches the drawer. */
    public function closeDay(Request $r)
    {
        $this->need('money');
        $data = $r->validate(['account_id' => 'required|exists:accounts,id', 'counted' => 'required|numeric|min:0', 'note' => 'nullable|string|max:250']);
        DB::transaction(function () use ($data) {
            $today = now()->toDateString();
            $account = DB::table('accounts')->where('id', $data['account_id'])->lockForUpdate()->first();
            if (DB::table('day_closings')->whereDate('date', $today)->where('account_id', $account->id)->exists()) {
                Ledger::fail('আজকের হিসাব আগেই বন্ধ করা হয়েছে');
            }
            $counted = Num::paisa($data['counted']);
            $diff = $counted - $account->balance;
            if ($diff !== 0 && empty($data['note'])) {
                Ledger::fail('পার্থক্য '.Num::tk($diff).' টাকা। কারণ লিখুন।', 'note');
            }
            $id = DB::table('day_closings')->insertGetId([
                'date' => $today, 'account_id' => $account->id, 'system_amount' => $account->balance, 'counted' => $counted,
                'note' => $data['note'] ?? null, 'user_id' => $this->me()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            Ledger::account($account->id, $diff, 'cash_diff', 'day_closing', $id, $today, $data['note'] ?? null);
            Ledger::audit('day_closed', $account->name, ['difference' => Num::tk($diff)]);
        });

        return ['ok' => true];
    }
}
