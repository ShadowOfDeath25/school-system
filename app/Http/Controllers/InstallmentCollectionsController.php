<?php

namespace App\Http\Controllers;

use App\Exports\InstallmentCollectionsExport;
use App\Http\Requests\Installment\InstallmentCollectionsRequest;
use App\Services\Installment\InstallmentCollectionsService;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\LaravelPdf\Enums\Orientation;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InstallmentCollectionsController extends Controller
{
    public function __invoke(
        InstallmentCollectionsRequest $request,
        InstallmentCollectionsService $service,
    ): JsonResponse|BinaryFileResponse {
        $filters = $request->validated();
        $export = $request->query('export');

        if ($export === 'excel' || $export === 'pdf') {
            $viewData = $service->getAllRowsForExport($filters);
            $viewData['title'] = 'تقرير متابعة الأقساط — '.$viewData['bucket_label'];

            if ($export === 'excel') {
                return Excel::download(new InstallmentCollectionsExport($viewData), 'installment_collections.xlsx');
            }

            ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

            Pdf::view('reports.installment_collections', $viewData)
                ->format('a4')
                ->orientation(Orientation::Landscape)
                ->footerView('components.pdf-footer')
                ->margins(10, 5, 10, 5)
                ->save(storage_path("app/$filePath"));

            return response()->json([
                'uuid' => $uuid,
                'preview_url' => route('reports.preview', $uuid, true),
            ]);
        }

        return response()->json($service->getCollections($filters));
    }
}
