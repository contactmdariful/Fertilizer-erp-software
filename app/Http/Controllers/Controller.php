<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ledger;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

abstract class Controller
{
    protected function me(): User
    {
        return auth()->user();
    }

    protected function need(string ...$anyOf): void
    {
        foreach ($anyOf as $p) {
            if ($this->me()->may($p)) {
                return;
            }
        }
        abort(403, 'এই কাজের অনুমতি আপনার নেই');
    }

    protected function ownerOnly(): void
    {
        abort_unless($this->me()->isOwner(), 403, 'শুধু মালিক এই কাজ করতে পারবেন');
    }

    protected function warehouse(int $id): int
    {
        abort_unless(in_array($id, $this->me()->warehouseIds()), 403, 'এই গুদামে আপনার অনুমতি নেই');

        abort_unless(DB::table('warehouses')->where('id', $id)->where('active', true)->exists(), 422, 'এই গুদামটি বন্ধ আছে');

        return $id;
    }

    /** Money can only move through an account that is switched on. */
    protected function activeAccount(): Exists
    {
        return Rule::exists('accounts', 'id')->where('active', true);
    }

    /** Entry date: today unless given; closed days are locked for everyone but the owner. */
    protected function entryDate(Request $r): string
    {
        $r->validate(['date' => 'nullable|date|before_or_equal:today']);
        $date = $r->filled('date') ? date('Y-m-d', strtotime($r->input('date'))) : now()->toDateString();
        $this->openDay($date);

        return $date;
    }

    protected function openDay(string $date): void
    {
        // Today stays open so selling can go on after the evening count; earlier closed days are locked.
        $closed = (string) DB::table('day_closings')->max('date');
        if (! $this->me()->isOwner() && $date < now()->toDateString() && $date <= substr($closed, 0, 10)) {
            Ledger::fail('এই দিনের হিসাব বন্ধ করা হয়েছে। মালিককে জানান।');
        }
    }

    /** A request repeated with the same uuid returns the first result instead of writing twice. */
    protected function once(Request $r, string $table, callable $write): array
    {
        $r->validate(['uuid' => 'required|uuid']);
        $uuid = $r->input('uuid');
        if ($row = DB::table($table)->where('uuid', $uuid)->first()) {
            return ['id' => $row->id, 'repeated' => true];
        }
        try {
            return ['id' => DB::transaction(fn () => $write($uuid), 3)];
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            if ($row = DB::table($table)->where('uuid', $uuid)->first()) {
                return ['id' => $row->id, 'repeated' => true];
            }
            throw $e;
        }
    }

    protected function storeImage(?UploadedFile $file, string $folder): ?string
    {
        return $file?->store($folder, 'local');
    }
}
