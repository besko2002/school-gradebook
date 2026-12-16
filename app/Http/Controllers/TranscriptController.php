<?php

namespace App\Http\Controllers;

use App\Actions\BuildStudentTranscript;
use App\Models\Semester;
use Illuminate\Http\Request;

class TranscriptController extends Controller
{
    public function student(Request $request, Semester $semester, BuildStudentTranscript $builder)
    {
        $transcript = $builder->forSemester($request->user(), $semester);
        abort_unless($transcript !== null, 404, 'No published semester grades found for this term.');

        return response()->view('transcripts.show', [
            'transcript' => $transcript,
            'semester' => $semester,
            'backUrl' => route('student.reports'),
            'backLabel' => 'Back to published reports',
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
