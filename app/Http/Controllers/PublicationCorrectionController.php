<?php

namespace App\Http\Controllers;

use App\Actions\CorrectPublishedGrade;
use App\Models\{QuarterCorrectionRevision, QuarterPublication, SemesterPublication, User};
use App\Support\PublishedResults;
use Illuminate\Http\Request;

class PublicationCorrectionController extends Controller
{
    public function show(Request $request, QuarterPublication $publication)
    {
        $this->authorizeCorrection($request, $publication);
        $publication->load(['gradebook.classroom', 'gradebook.quarter']);
        $snapshot = PublishedResults::quarterSnapshot($publication);
        $students = collect($snapshot['results'])->sortBy('name')->values();

        $selectedId = $request->validate([
            'student_id' => ['nullable', 'integer', 'min:1'],
        ])['student_id'] ?? null;
        $selected = null;
        $current = null;
        $revisions = collect();
        $semesterCurrent = null;
        $assessmentTitles = [];
        if ($selectedId) {
            abort_unless(isset($snapshot['results'][(string) $selectedId]), 422, 'That student is not in this published quarter.');
            $selected = User::whereKey($selectedId)->where('role', 'student')->firstOrFail();
            $current = $snapshot['results'][(string) $selectedId];
            $assessmentTitles = collect($current['categories'])
                ->flatMap(fn ($category) => collect($category['scores'])->mapWithKeys(
                    fn ($item) => [(int) $item['assessment_id'] => $item['title']]
                ))
                ->all();
            $revisions = QuarterCorrectionRevision::where('quarter_publication_id', $publication->id)
                ->where('student_id', $selected->id)
                ->with('correctedBy')
                ->orderByDesc('revision_number')
                ->get();
        }

        $semesterPublication = SemesterPublication::where('class_id', $publication->gradebook->class_id)
            ->where('semester_id', $snapshot['semester_id'])
            ->first();
        if ($semesterPublication && $selected) {
            $semesterCurrent = PublishedResults::semesterSnapshot($semesterPublication)['results'][(string) $selected->id] ?? null;
        }

        return view('quarters.correction', compact(
            'publication', 'snapshot', 'students', 'selected', 'current', 'revisions', 'semesterPublication', 'semesterCurrent', 'assessmentTitles'
        ));
    }

    public function store(Request $request, QuarterPublication $publication, CorrectPublishedGrade $correction)
    {
        $this->authorizeCorrection($request, $publication);
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:users,id'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'scores' => ['required', 'array', 'min:1'],
            'scores.*' => ['required', 'integer', 'min:0'],
        ]);

        $student = User::whereKey($data['student_id'])->where('role', 'student')->firstOrFail();
        $revision = $correction->correct($publication, $student, $data['scores'], $data['reason'], $request->user());

        return redirect()->route('publication.corrections.show', [
            'publication' => $publication,
            'student_id' => $student->id,
        ])->with('success', "Correction revision #{$revision->revision_number} recorded for {$student->name}. Original snapshots are unchanged.");
    }

    private function authorizeCorrection(Request $request, QuarterPublication $publication): void
    {
        $user = $request->user();
        $publication->loadMissing('gradebook.classroom');
        $allowed = $user && (
            $user->role === 'admin'
            || ($user->role === 'teacher' && $publication->gradebook->classroom->teacher_id === $user->id)
        );
        abort_unless($allowed, 403);
    }
}
