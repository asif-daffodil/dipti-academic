<?php

namespace App\Http\Controllers;

use App\Domain\Roster\CommitRosterImportAction;
use App\Domain\Roster\PreviewRosterImportAction;
use App\Http\Requests\RosterImportRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RosterImportController extends Controller
{
    public function preview(
        RosterImportRequest $request,
        PreviewRosterImportAction $action,
    ): JsonResponse {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $fallbackBatchId = $request->integer('fallback_batch_id') ?: null;
        $fallbackProgramId = $request->integer('fallback_program_id') ?: null;

        return response()->json($action->execute(
            $file->getRealPath(),
            $file->getClientOriginalName(),
            $fallbackBatchId,
            $fallbackProgramId,
        ));
    }

    public function store(
        RosterImportRequest $request,
        CommitRosterImportAction $action,
    ): RedirectResponse|JsonResponse {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $result = $action->execute(
            filePath: $file->getRealPath(),
            originalFilename: $file->getClientOriginalName(),
            fallbackBatchId: $request->integer('fallback_batch_id') ?: null,
            fallbackProgramId: $request->integer('fallback_program_id') ?: null,
            updateExisting: $request->boolean('update_existing', true),
            offeringId: $request->integer('offering_id') ?: null,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($result);
        }

        return back()->with('success', sprintf(
            'Roster import complete: %d created, %d updated, %d enrollments processed, %d error rows skipped.',
            $result['created_students'],
            $result['updated_students'],
            $result['upserted_enrollments'],
            $result['skipped_errors'],
        ));
    }

    public function downloadErrors(
        RosterImportRequest $request,
        PreviewRosterImportAction $action,
    ): StreamedResponse {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $preview = $action->execute(
            $file->getRealPath(),
            $file->getClientOriginalName(),
            $request->integer('fallback_batch_id') ?: null,
            $request->integer('fallback_program_id') ?: null,
        );

        return response()->streamDownload(function () use ($preview): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Sheet', 'Row', 'Student ID', 'Field', 'Error']);
            foreach ($preview['errors'] as $error) {
                fputcsv($out, [
                    $error['sheet'],
                    $error['row_number'],
                    $error['student_code'] ?? '',
                    $error['field'],
                    $error['message'],
                ]);
            }
            fclose($out);
        }, 'roster-import-errors.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
