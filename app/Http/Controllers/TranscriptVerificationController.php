<?php

namespace App\Http\Controllers;

use App\Models\TranscriptVerification;
use Illuminate\Http\Request;

class TranscriptVerificationController extends Controller
{
    public function show(Request $request, string $code)
    {
        $normalized = strtoupper(trim($code));
        $record = TranscriptVerification::where('code', $normalized)->first();

        if (!$record) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'verified' => false,
                    'code' => $normalized,
                    'message' => 'No official transcript verification record matches this code.',
                ], 404);
            }

            return response()->view('transcripts.verify', [
                'verified' => false,
                'code' => $normalized,
                'record' => null,
                'metadata' => null,
            ], 404);
        }

        $metadata = $record->metadata ?? [];
        // Expose only non-sensitive official verification proof (no email, full student name, or raw breakdown).
        $payload = [
            'verified' => true,
            'code' => $record->code,
            'digest' => $record->digest,
            'issued_at' => $record->issued_at?->toIso8601String(),
            'student_initials' => $metadata['student_initials'] ?? 'S.',
            'student_number_masked' => $metadata['student_number_masked'] ?? '—',
            'term' => $metadata['term_label'] ?? '—',
            'school_year' => $metadata['school_year'] ?? null,
            'course_count' => $metadata['course_count'] ?? 0,
            'total_credits' => $metadata['total_credits'] ?? '0.00',
            'gpa' => $metadata['gpa'] ?? null,
            'standing' => $metadata['standing'] ?? null,
            'publication_ids' => $metadata['publication_ids'] ?? [],
            'revision_ids' => $metadata['revision_ids'] ?? [],
        ];

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json($payload);
        }

        return response()->view('transcripts.verify', [
            'verified' => true,
            'code' => $record->code,
            'record' => $record,
            'metadata' => $payload,
        ]);
    }
}
