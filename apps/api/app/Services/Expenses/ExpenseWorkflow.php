<?php

namespace App\Services\Expenses;

use App\Exceptions\BusinessRuleException;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectExpenseAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All state changes of a site expense. Each one runs in a transaction on a locked
 * row so two people deciding the same expense cannot both succeed.
 */
class ExpenseWorkflow
{
    /**
     * @param  array<string, mixed>  $data  validated fields
     * @param  list<UploadedFile>  $photos
     */
    public function submit(Project $project, User $user, array $data, array $photos): ProjectExpense
    {
        $this->assertReceiptRule($data, $photos, 0);

        return DB::transaction(function () use ($project, $user, $data, $photos) {
            // Serialise numbering per project.
            Project::query()->whereKey($project->id)->lockForUpdate()->first();

            $expense = ProjectExpense::query()->create([
                ...$this->fields($data, $photos),
                'project_id' => $project->id,
                'number' => $this->nextNumber($project->id),
                'status' => ProjectExpense::STATUS_PENDING,
                'submitted_by' => $user->id,
                'submitted_at' => now(),
            ]);
            $this->storePhotos($expense, $photos);

            return $expense;
        });
    }

    /**
     * Edit a pending expense, or correct a rejected one and send it back for review.
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $photos
     */
    public function revise(ProjectExpense $expense, User $user, array $data, array $photos): ProjectExpense
    {
        return DB::transaction(function () use ($expense, $user, $data, $photos) {
            $row = $this->lock($expense);
            if ($row->submitted_by !== $user->id) {
                throw BusinessRuleException::forbidden();
            }
            if (! $row->isEditable()) {
                throw new BusinessRuleException('This expense has been '.$row->status.' and can no longer be edited.');
            }

            $this->assertReceiptRule($data, $photos, $row->attachments()->count());

            $resubmitting = $row->status === ProjectExpense::STATUS_REJECTED;
            $hasReceipts = $row->attachments()->exists() || $photos !== [];
            $fields = $this->fields($data, $photos);
            if ($hasReceipts) {
                $fields['no_receipt'] = false;
                $fields['no_receipt_reason'] = null;
            }

            $row->update([
                ...$fields,
                ...($resubmitting ? [
                    'status' => ProjectExpense::STATUS_PENDING,
                    'submitted_at' => now(),
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'rejection_reason' => null,
                ] : []),
            ]);
            $this->storePhotos($row, $photos);

            return $row;
        });
    }

    public function withdraw(ProjectExpense $expense, User $user): ProjectExpense
    {
        return DB::transaction(function () use ($expense, $user) {
            $row = $this->lock($expense);
            if ($row->submitted_by !== $user->id) {
                throw BusinessRuleException::forbidden();
            }
            if (! $row->isEditable()) {
                throw new BusinessRuleException('This expense has been '.$row->status.' and can no longer be withdrawn.');
            }
            $row->update(['status' => ProjectExpense::STATUS_WITHDRAWN]);

            return $row;
        });
    }

    public function approve(ProjectExpense $expense, User $reviewer, ?float $approvedAmount = null, ?string $adjustmentReason = null): ProjectExpense
    {
        return DB::transaction(function () use ($expense, $reviewer, $approvedAmount, $adjustmentReason) {
            $row = $this->lockPending($expense);

            $claimed = (float) $row->amount;
            $counted = round($approvedAmount ?? $claimed, 2);
            if ($counted <= 0 || $counted > $claimed + 0.005) {
                throw ValidationException::withMessages(['approved_amount' => 'The approved amount must be above zero and not more than the claimed '.number_format($claimed, 2).'.']);
            }
            $reduced = $counted < $claimed - 0.005;
            if ($reduced && trim((string) $adjustmentReason) === '') {
                throw ValidationException::withMessages(['adjustment_reason' => 'Give a reason for approving less than the claimed amount.']);
            }

            $row->update([
                'status' => ProjectExpense::STATUS_APPROVED,
                'approved_amount' => $counted,
                'adjustment_reason' => $reduced ? $adjustmentReason : null,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ]);

            return $row;
        });
    }

    public function reject(ProjectExpense $expense, User $reviewer, string $reason): ProjectExpense
    {
        return DB::transaction(function () use ($expense, $reviewer, $reason) {
            $row = $this->lockPending($expense);
            $row->update([
                'status' => ProjectExpense::STATUS_REJECTED,
                'rejection_reason' => $reason,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            return $row;
        });
    }

    private function lock(ProjectExpense $expense): ProjectExpense
    {
        return ProjectExpense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
    }

    private function lockPending(ProjectExpense $expense): ProjectExpense
    {
        $row = $this->lock($expense);
        if ($row->status !== ProjectExpense::STATUS_PENDING) {
            throw new BusinessRuleException('This expense is not waiting for approval (it is '.$row->status.').');
        }

        return $row;
    }

    /** A receipt photo is required unless the person says there is none and explains why. */
    private function assertReceiptRule(array $data, array $photos, int $existing): void
    {
        if ($photos !== [] || $existing > 0) {
            return;
        }
        if (empty($data['no_receipt'])) {
            throw ValidationException::withMessages(['photos' => 'Add a receipt photo, or tick "no receipt available" and give a reason.']);
        }
        if (trim((string) ($data['no_receipt_reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['no_receipt_reason' => 'Say why there is no receipt.']);
        }
    }

    /** @return array<string, mixed> */
    private function fields(array $data, array $photos): array
    {
        $noReceipt = $photos === [] && ! empty($data['no_receipt']);

        return [
            'expense_category_id' => $data['expense_category_id'],
            'title' => trim($data['title']),
            'description' => $data['description'] ?? null,
            'vendor_name' => isset($data['vendor_name']) && trim($data['vendor_name']) !== '' ? trim($data['vendor_name']) : null,
            'amount' => $data['amount'],
            'expense_date' => $data['expense_date'],
            'no_receipt' => $noReceipt,
            'no_receipt_reason' => $noReceipt ? ($data['no_receipt_reason'] ?? null) : null,
        ];
    }

    /** @param  list<UploadedFile>  $photos */
    private function storePhotos(ProjectExpense $expense, array $photos): void
    {
        foreach ($photos as $file) {
            ProjectExpenseAttachment::query()->create([
                'project_expense_id' => $expense->id,
                'path' => $file->store("expenses/{$expense->project_id}/{$expense->id}", 'public'),
                'disk' => 'public',
                'meta' => ['original_name' => $file->getClientOriginalName(), 'size' => $file->getSize()],
            ]);
        }
    }

    private function nextNumber(int $projectId): string
    {
        $last = ProjectExpense::query()->where('project_id', $projectId)->orderByDesc('id')->value('number');
        $seq = $last && preg_match('/(\d+)$/', $last, $m) ? ((int) $m[1]) + 1 : 1;

        return 'EX-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
