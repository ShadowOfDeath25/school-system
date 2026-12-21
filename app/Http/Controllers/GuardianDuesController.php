<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardianDuesLookupRequest;
use App\Models\Guardian;
use App\Services\GuardianDuesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\LaravelPdf\Facades\Pdf;

use function storage_path;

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

    public function dues(Request $request): JsonResponse
    {
        $request->validate([
            'guardian_id' => ['required', 'exists:parents,id'],
            'academic_year' => ['required', 'exists:academic_years,name'],
        ]);

        $guardian = Guardian::findOrFail($request->input('guardian_id'));
        $dues = app(GuardianDuesService::class)->getGuardianDues($guardian, $request->input('academic_year'));

        if ($request->query('export') === 'pdf') {
            $uuid = Str::uuid()->toString();
            $filePath = "reports/$uuid.pdf";

            Pdf::view('reports.guardian_dues', [
                'parent' => $guardian,
                'children' => $dues['children'],
                'total' => $dues['total'],
                'title' => 'مصاريف ولي الأمر',
            ])
                ->format('a4')
                ->footerView('components.pdf-footer')
                ->margins(10, 5, 10, 5)
                ->save(storage_path("app/$filePath"));

            return response()->json(['uuid' => $uuid, 'preview_url' => route('reports.preview', $uuid, true)]);
        }

        return response()->json([
            'parent' => [
                'id' => $guardian->id,
                'name' => $guardian->name,
                'nid' => $guardian->nid,
                'phone_number' => $guardian->phone_number,
            ],
            'children' => $dues['children'],
            'total' => $dues['total'],
        ]);
    }
}
