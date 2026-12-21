<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardianDuesLookupRequest;
use App\Models\Guardian;
use Illuminate\Http\JsonResponse;

class GuardianDuesController extends Controller
{
    public function search(GuardianDuesLookupRequest $request): JsonResponse
    {
        $query = $request->validated('query');

        $matches = Guardian::query()
            ->where('nid', $query)
            ->orWhere('phone_number', $query)
            ->limit(10)
            ->get(['id', 'name', 'nid', 'phone_number', 'relationship']);

        if ($matches->isEmpty()) {
            return response()->json([
                'message' => 'لم يتم العثور على ولي أمر بهذه البيانات',
                'matches' => [],
            ], 404);
        }

        return response()->json(['matches' => $matches]);
    }
}
