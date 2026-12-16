<?php

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Finance\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExpenseEvidenceController
{
    public function __invoke(Request $request, Expense $expense, Media $media): BinaryFileResponse
    {
        abort_unless((bool) $request->user()?->can('view', $expense), 403);
        abort_unless($media->model_type === 'expense' && (int) $media->model_id === (int) $expense->getKey() && $media->collection_name === 'expense-receipts', 404);
        abort_unless(Storage::disk($media->disk)->exists($media->getPathRelativeToRoot()), 404);

        return $request->boolean('download')
            ? response()->download($media->getPath(), $media->file_name)
            : response()->file($media->getPath());
    }
}
