<?php

declare(strict_types=1);

namespace App\Finance\Actions\Expenses;

use App\Administration\Enums\PermissionName;
use App\Administration\Services\AdministrationAccessService;
use App\Administration\Services\AdministrationActivityLogger;
use App\Core\Shared\Exceptions\BusinessException;
use App\Finance\Actions\Expenses\Concerns\AuthorizesExpense;
use App\Finance\Models\Expense;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class AddExpenseEvidenceAction
{
    use AuthorizesExpense;

    private const ALLOWED_MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    public function __construct(
        private readonly AdministrationAccessService $access,
        private readonly AdministrationActivityLogger $logger,
    ) {}

    /** @param list<string> $attachmentPaths */
    public function execute(Expense $expense, array $attachmentPaths, User $actor): Expense
    {
        $this->authorizeExpense($actor, $expense, PermissionName::ExpensesManageEvidence, $this->access);
        $this->attach($expense, $attachmentPaths, $actor, true);

        return $expense->refresh();
    }

    /** @param list<string> $attachmentPaths */
    public function attach(Expense $expense, array $attachmentPaths, User $actor, bool $log): void
    {
        foreach ($attachmentPaths as $path) {
            if ($path === '') {
                continue;
            }

            $this->validateFile($path);
            $expense->addMedia(Storage::disk('local')->path($path))
                ->preservingOriginal()
                ->toMediaCollection('expense-receipts');
        }

        if ($log && $attachmentPaths !== []) {
            $this->logger->log('expense.evidence_added', 'Expense supporting evidence added', $actor, $expense, [
                'tenant_id' => $expense->tenant_id,
                'company_id' => $expense->company_id,
                'expense_number' => $expense->expense_number,
                'attachment_count' => count($attachmentPaths),
            ]);
        }
    }

    private function validateFile(string $path): void
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            throw new BusinessException('An uploaded expense attachment could not be found.', 422);
        }

        $size = $disk->size($path);
        $mime = $disk->mimeType($path);

        if ($size > 10 * 1024 * 1024 || ! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            throw new BusinessException('Expense attachments must be PDF, JPEG, or PNG files no larger than 10 MB.', 422);
        }
    }
}
