<?php

namespace App\Http\Controllers;

use App\Http\Requests\ControlSheet\ConfirmControlSheetRequest;
use App\Http\Requests\ControlSheet\ExportControlSheetRequest;
use App\Http\Requests\ControlSheet\PreviewControlSheetRequest;
use App\Services\ControlSheetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ControlSheetController extends Controller
{
    public function __construct(
        private ControlSheetService $controlSheetService,
    ) {}

    public function components(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'grade' => ['required', 'integer', 'min:1', 'max:11'],
            'language' => ['nullable', 'string'],
        ]);

        return response()->json(
            $this->controlSheetService->getAvailableComponents(
                (int) $validated['grade'],
                $validated['language'] ?? null,
            )
        );
    }

    public function options(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'grade' => ['required', 'integer', 'min:1', 'max:11'],
            'language' => ['nullable', 'string'],
            'semester' => ['nullable', 'string', 'in:both,الأول,الاول,الثاني'],
            'grade_subject_ids' => ['nullable', 'array'],
            'grade_subject_ids.*' => ['integer', 'exists:grade_subject,id'],
        ]);

        return response()->json(
            $this->controlSheetService->getAvailableOptions(
                (int) $validated['grade'],
                $validated['language'] ?? null,
                $validated['semester'] ?? null,
                $validated['grade_subject_ids'] ?? [],
            )
        );
    }

    public function export(ExportControlSheetRequest $request): BinaryFileResponse
    {
        ['path' => $path, 'filename' => $filename] = $this->controlSheetService->export($request->validated());

        return response()
            ->download($path, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    public function preview(PreviewControlSheetRequest $request): JsonResponse
    {
        $result = $this->controlSheetService->previewImport(
            $request->file('file'),
            (int) $request->user()->id,
        );

        return response()->json($result);
    }

    public function confirm(ConfirmControlSheetRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->controlSheetService->confirmImport(
            importToken: $validated['import_token'],
            userId: (int) $request->user()->id,
            allowBlanks: (bool) ($validated['allow_blanks'] ?? false),
            conflictResolutions: $validated['conflict_resolutions'] ?? [],
        );

        return response()->json($result);
    }
}
