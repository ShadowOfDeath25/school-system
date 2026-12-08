<?php

namespace App\Http\Controllers;

use App\Http\Requests\SecretNumber\StoreSecretNumberRequest;
use App\Http\Requests\SecretNumber\UpdateSecretNumberRequest;
use App\Http\Resources\SecretNumberResource;
use App\Models\SecretNumber;
use App\Services\SecretRunService;
use App\Traits\HasCRUD;
use App\Traits\HasFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SecretNumberController extends Controller
{
    use HasCRUD, HasFilters;

    protected array $filterable = [
        'academic_year', 'language', 'semester',
    ];

    protected array $searchable = [
        'group_number',
    ];

    protected string $model = SecretNumber::class;

    protected string $storeRequest = StoreSecretNumberRequest::class;

    protected string $resource = SecretNumberResource::class;

    public function store(Request $request, SecretRunService $service)
    {
        $validated = app($this->storeRequest)->validated();

        try {
            $run = $service->create($validated);

            return new ($this->resource)($run);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'فشل إنشاء الران',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return response()->json([
            'message' => 'لا يمكن تعديل نطاق الأرقام السرية. قم بحذف النطاق وإضافته من جديد',
        ], 405);
    }

    public function destroy(string $id): JsonResponse
    {
        $record = SecretNumber::findOrFail($id);
        $record->delete();

        return response()->json([
            'message' => 'تم حذف الران بنجاح',
        ]);
    }

    /**
     * Get assignment count for a secret number run.
     */
    public function assignments(string $id): JsonResponse
    {
        $run = SecretNumber::findOrFail($id);
        $count = $run->assignments()->count();

        return response()->json([
            'secret_number_id' => $run->id,
            'assigned_count' => $count,
        ]);
    }
}
