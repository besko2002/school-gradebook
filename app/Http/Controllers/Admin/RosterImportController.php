<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ImportRoster;
use App\Http\Controllers\Controller;
use App\Models\RosterImportBatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RosterImportController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.roster-import.index', [
            'batches' => RosterImportBatch::where('admin_id', $request->user()->id)
                ->withCount('rows')
                ->latest()
                ->limit(20)
                ->get(),
        ]);
    }

    public function template()
    {
        return response()->streamDownload(function () {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ImportRoster::HEADERS, ',', '"', '');
            fclose($stream);
        }, 'roster-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function preview(Request $request, ImportRoster $import)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $parsed = $import->parse($request->file('file'));
        $inspected = $import->inspect($parsed['rows']);
        $batch = $import->persistPreview($request->user(), $parsed, $inspected);
        $batch->loadCount('rows');

        $sameFile = RosterImportBatch::where('admin_id', $request->user()->id)
            ->where('file_hash', $parsed['file_hash'])
            ->where('status', 'committed')
            ->whereKeyNot($batch->id)
            ->latest('committed_at')
            ->first();

        return redirect()->route('admin.roster-import.show', $batch)
            ->with('success', "Preview ready: {$batch->valid_rows} importable row(s), {$batch->error_rows} row(s) with errors. Nothing has been written yet.")
            ->with('same_file_notice', $sameFile
                ? 'An identical file was already committed on '.$sameFile->committed_at?->toDayDateTimeString().'. Re-importing is safe but creates no duplicate accounts or enrollments.'
                : null);
    }

    public function show(Request $request, RosterImportBatch $batch)
    {
        $this->authorizeBatch($request, $batch);
        $batch->load(['rows.student', 'rows.classroom']);
        $sameFile = RosterImportBatch::where('admin_id', $request->user()->id)
            ->where('file_hash', $batch->file_hash)
            ->where('status', 'committed')
            ->whereKeyNot($batch->id)
            ->latest('committed_at')
            ->first();

        return view('admin.roster-import.show', [
            'batch' => $batch,
            'tokens' => [],
            'sameFile' => $sameFile,
        ]);
    }

    public function confirm(Request $request, RosterImportBatch $batch, ImportRoster $import)
    {
        $this->authorizeBatch($request, $batch);

        try {
            $result = $import->confirm($batch, $request->user());
        } catch (\Illuminate\Database\QueryException $exception) {
            // Unique keys still protect concurrent provisioning/enrollment. Never
            // report success for a rolled-back transaction; let the admin retry.
            return redirect()->route('admin.roster-import.show', $batch)
                ->with('error', 'Another roster change raced this confirmation. Nothing was saved. Check the rows and confirm again.');
        }

        if ($result['status'] === 'already_committed') {
            return redirect()->route('admin.roster-import.show', $batch)
                ->with('error', 'This import was already committed. Activation links are shown only once, at the original confirmation.');
        }

        $result['batch']->load(['rows.student', 'rows.classroom']);
        if ($result['status'] === 'blocked') {
            return redirect()->route('admin.roster-import.show', $result['batch'])
                ->with('error', 'The roster changed after preview. Nothing was saved. Review the updated row errors and upload a fresh preview.');
        }

        session()->flash('success', 'Roster import committed. Activation links, where generated, are shown once below.');
        return view('admin.roster-import.show', [
            'batch' => $result['batch'],
            'tokens' => $result['tokens'],
            'sameFile' => null,
        ]);
    }

    private function authorizeBatch(Request $request, RosterImportBatch $batch): void
    {
        abort_unless($batch->admin_id === $request->user()->id, 404);
    }
}
