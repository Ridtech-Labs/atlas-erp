<?php

declare(strict_types=1);

namespace App\Finance\Actions\Expenses;

use App\Core\Shared\Exceptions\BusinessException;
use App\Finance\Models\ExpenseCategory;
use App\Fleet\Models\FleetAsset;
use App\Operations\Models\Job;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class ExpenseData
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{expense_category_id:int,expense_date:string,description:string,amount:string,currency:string,recipient_name:?string,job_id:?int,fleet_asset_id:?int,notes:?string}
     */
    public static function attributes(array $data, int $tenantId, int $companyId): array
    {
        $expenseDate = self::date($data['expense_date'] ?? null, 'Enter a valid expense date.');
        $categoryId = self::id($data['expense_category_id'] ?? null, 'Select an expense category.');

        $category = ExpenseCategory::query()
            ->whereKey($categoryId)
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->first();

        if (! $category instanceof ExpenseCategory) {
            throw new BusinessException('Select an active expense category for the active company.', 422);
        }

        $jobId = self::nullableId($data['job_id'] ?? null);
        if ($jobId !== null && ! Job::query()->whereKey($jobId)->where('tenant_id', $tenantId)->where('company_id', $companyId)->exists()) {
            throw new BusinessException('Select a Job from the active company.', 422);
        }

        $fleetAssetId = self::nullableId($data['fleet_asset_id'] ?? null);
        if ($fleetAssetId !== null && ! FleetAsset::query()->whereKey($fleetAssetId)->where('tenant_id', $tenantId)->where('company_id', $companyId)->exists()) {
            throw new BusinessException('Select a Fleet Asset from the active company.', 422);
        }

        return [
            'expense_category_id' => $category->getKey(),
            'expense_date' => $expenseDate,
            'description' => self::requiredText($data['description'] ?? null, 'Enter an expense description.', 65535),
            'amount' => self::money($data['amount'] ?? null),
            'currency' => self::currency($data['currency'] ?? null),
            'recipient_name' => self::optionalText($data['recipient_name'] ?? null, 255),
            'job_id' => $jobId,
            'fleet_asset_id' => $fleetAssetId,
            'notes' => self::optionalText($data['notes'] ?? null, 65535),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{paid_at:string,payment_method:string,payment_reference:?string}
     */
    public static function payment(array $data, string $expenseDate): array
    {
        $paidAt = self::date($data['paid_at'] ?? null, 'Enter a valid payment date.');

        if ($paidAt < $expenseDate || $paidAt > now()->toDateString()) {
            throw new BusinessException('Payment date must be on or after the expense date and cannot be in the future.', 422);
        }

        $method = self::requiredText($data['payment_method'] ?? null, 'Select or enter a payment method.', 100);
        $reference = self::optionalText($data['payment_reference'] ?? null, 255);

        if (Str::lower($method) !== 'cash' && $reference === null) {
            throw new BusinessException('Record a payment reference for non-cash payments.', 422);
        }

        return ['paid_at' => $paidAt, 'payment_method' => $method, 'payment_reference' => $reference];
    }

    public static function reason(mixed $value, string $message): string
    {
        return self::requiredText($value, $message, 65535);
    }

    private static function date(mixed $value, string $message): string
    {
        try {
            return filled($value) ? Carbon::parse((string) $value)->toDateString() : throw new \InvalidArgumentException;
        } catch (\Throwable) {
            throw new BusinessException($message, 422);
        }
    }

    private static function money(mixed $value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        if (! preg_match('/^(0|[1-9]\d*)(?:\.(\d{1,2}))?$/', $value, $matches)
            || ($matches[1] === '0' && (int) ($matches[2] ?? 0) === 0)) {
            throw new BusinessException('Enter a positive expense amount with up to two decimal places.', 422);
        }

        return sprintf('%s.%02d', $matches[1], (int) ($matches[2] ?? 0));
    }

    private static function currency(mixed $value): string
    {
        $currency = Str::upper(trim((string) $value));
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new BusinessException('Enter a valid three-letter currency code.', 422);
        }

        return $currency;
    }

    private static function id(mixed $value, string $message): int
    {
        $id = self::nullableId($value);
        if ($id === null) {
            throw new BusinessException($message, 422);
        }

        return $id;
    }

    private static function nullableId(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    private static function requiredText(mixed $value, string $message, int $limit): string
    {
        $value = is_string($value) ? Str::squish($value) : '';
        if ($value === '' || mb_strlen($value) > $limit) {
            throw new BusinessException($message, 422);
        }

        return $value;
    }

    private static function optionalText(mixed $value, int $limit): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $limit);
    }
}
