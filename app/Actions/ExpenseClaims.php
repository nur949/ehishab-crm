<?php

namespace App\Actions;

use App\Enums\ClaimStatus;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Support\PrivateFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Submitting, reviewing and paying engineer cost claims. */
class ExpenseClaims
{
    public function submit(array $data, array $files, User $by): ExpenseClaim
    {
        // Files go to disk first; if the database write fails they are removed again.
        $stored = array_map(fn ($file) => PrivateFiles::store($file, 'claims')['path'], $files);

        try {
            return DB::transaction(function () use ($data, $stored, $by) {
                $claim = new ExpenseClaim($data);
                $claim->user_id = $data['user_id'];
                $claim->created_by = $by->id;
                $claim->receipts = $stored ?: null;
                $claim->total = collect($data['items'])->sum(fn ($i) => round((float) $i['amount'], 2));
                $claim->status = ClaimStatus::Submitted;
                $claim->save();
                $claim->items()->createMany(array_map(fn ($i) => [
                    'category' => $i['category'],
                    'amount' => round((float) $i['amount'], 2),
                    'note' => $i['note'] ?? null,
                ], $data['items']));

                return $claim;
            });
        } catch (\Throwable $e) {
            array_map([PrivateFiles::class, 'delete'], $stored);
            throw $e;
        }
    }

    public function approve(ExpenseClaim $claim, ?float $amount, ?string $note, User $by): void
    {
        DB::transaction(function () use ($claim, $amount, $note, $by) {
            $claim = $this->lock($claim, [ClaimStatus::Submitted, ClaimStatus::Rejected]);
            if ($amount !== null && $amount > (float) $claim->total) {
                throw ValidationException::withMessages(['approved_amount' => 'Approved amount cannot be more than the claim of '.money($claim->total).'.']);
            }
            $claim->forceFill([
                'status' => ClaimStatus::Approved,
                'approved_amount' => $amount ?? $claim->total,
                'review_note' => $note,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
            ])->save();
        });
    }

    public function reject(ExpenseClaim $claim, string $note, User $by): void
    {
        DB::transaction(function () use ($claim, $note, $by) {
            $this->lock($claim, [ClaimStatus::Submitted, ClaimStatus::Approved])->forceFill([
                'status' => ClaimStatus::Rejected,
                'approved_amount' => null,
                'review_note' => $note,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
            ])->save();
        });
    }

    public function pay(ExpenseClaim $claim, array $data, User $by): void
    {
        DB::transaction(function () use ($claim, $data, $by) {
            $claim = $this->lock($claim, [ClaimStatus::Approved]);
            $claim->forceFill([
                'status' => ClaimStatus::Paid,
                'paid_on' => $data['paid_on'],
                'paid_method' => $data['paid_method'],
                'paid_reference' => $data['paid_reference'] ?? null,
                'reviewed_by' => $claim->reviewed_by ?? $by->id,
            ])->save();
        });
    }

    public function delete(ExpenseClaim $claim): void
    {
        $receipts = $claim->receipts ?? [];
        $claim->delete();
        array_map([PrivateFiles::class, 'delete'], $receipts);
    }

    /** Re-read under a row lock so two managers cannot pay the same claim twice. */
    private function lock(ExpenseClaim $claim, array $allowed): ExpenseClaim
    {
        $fresh = ExpenseClaim::lockForUpdate()->findOrFail($claim->id);
        if (! in_array($fresh->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'This claim is already '.strtolower($fresh->status->label()).'. Refresh the page.']);
        }

        return $fresh;
    }
}
