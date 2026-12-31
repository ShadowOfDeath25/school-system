<?php

namespace App\Http\Controllers;

use App\Exports\GuardianInstallmentsExport;
use App\Http\Requests\Installment\GuardianInstallmentsRequest;
use App\Models\Guardian;
use App\Services\Installment\GuardianInstallmentsService;
use App\Services\Installment\InstallmentScheduleGenerator;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\LaravelPdf\Enums\Orientation;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class GuardianInstallmentsController extends Controller
{
    public function __invoke(
        GuardianInstallmentsRequest $request,
        GuardianInstallmentsService $service,
    ): JsonResponse|BinaryFileResponse {
        $validated = $request->validated();
        $guardian = Guardian::findOrFail((int) $validated['guardian_id']);
        $asOf = ! empty($validated['as_of'])
            ? Carbon::createFromFormat('Y-m-d', Carbon::parse($validated['as_of'])->toDateString(), InstallmentScheduleGenerator::BUSINESS_TIMEZONE)->startOfDay()
            : null;

        $data = $service->getGuardianInstallments(
            guardian: $guardian,
            academicYear: $validated['academic_year'],
            statusFilter: $validated['status'] ?? 'all',
            asOf: $asOf,
        );

        $export = $request->query('export');
        if ($export === 'excel' || $export === 'pdf') {
            $viewData = [
                ...$data,
                'title' => 'أقساط ولي الأمر',
            ];

            if ($export === 'excel') {
                return Excel::download(new GuardianInstallmentsExport($viewData), 'guardian_installments.xlsx');
            }

            ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

            Pdf::view('reports.guardian_installments', $viewData)
                ->format('a4')
                ->orientation(Orientation::Portrait)
                ->footerView('components.pdf-footer')
                ->margins(10, 5, 10, 5)
                ->save(storage_path("app/$filePath"));

            return response()->json([
                'uuid' => $uuid,
                'preview_url' => route('reports.preview', $uuid, true),
            ]);
        }

        return response()->json($data);
    }
}
