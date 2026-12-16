<?php

namespace App\Http\Controllers;

use App\Actions\{AcademicStanding, BuildStudentTranscript, QuarterCalculation, QuarterGradebooks};
use App\Models\{Assessment, Classroom, Quarter, QuarterGradebook, QuarterPublication, SemesterPublication};
use App\Support\ClassAccess;
use App\Support\PublishedResults;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QuarterGradebookController extends Controller
{
    public function index(Request $request, Classroom $classroom)
    {
        ClassAccess::teacher($request->user(), $classroom);
        return view('quarters.index', ['classroom' => $classroom,
            'quarters' => Quarter::where('semester_id', $classroom->semester_id)->whereNotNull('semester_id')->orderBy('id')->get(),
            'books' => QuarterGradebook::where('class_id', $classroom->id)->with(['quarter', 'publication'])->get(),
            'reports' => SemesterPublication::where('class_id', $classroom->id)->get(),
        ]);
    }

    public function open(Request $request, Classroom $classroom, QuarterGradebooks $action)
    {
        ClassAccess::teacher($request->user(), $classroom);
        $data = $request->validate(['quarter_id' => 'required|integer|exists:quarters,id']);
        $book = $action->open($classroom, Quarter::findOrFail($data['quarter_id']));
        return redirect()->route('quarters.show', $book);
    }

    public function show(Request $request, QuarterGradebook $book, QuarterCalculation $calculation)
    {
        ClassAccess::teacher($request->user(), $book->classroom);
        $book->load(['quarter', 'assessments.grades.student', 'publication']);
        return view('quarters.show', [
            'book' => $book,
            'results' => $book->publication
                ? PublishedResults::quarterSnapshot($book->publication)['results']
                : $calculation->calculate($book),
        ]);
    }

    public function weights(Request $request, QuarterGradebook $book, QuarterGradebooks $action)
    {
        ClassAccess::teacher($request->user(), $book->classroom);
        $rules = ['weights' => ['required', 'array:'.implode(',', array_keys(Assessment::CATEGORIES))]];
        foreach (Assessment::CATEGORIES as $key => $label) $rules['weights.'.$key] = 'required|integer|min:0|max:100';
        $weights = $request->validate($rules)['weights'];
        $action->weights($book, array_map('intval', $weights));
        return back()->with('success', 'Category weights saved.');
    }

    public function sync(Request $request, QuarterGradebook $book, QuarterGradebooks $action)
    {
        ClassAccess::teacher($request->user(), $book->classroom);
        $action->syncRoster($book);
        return back()->with('success', 'Draft roster synchronized. Removed students are removed from draft assessments; new students need scores.');
    }

    public function assessment(Request $request, QuarterGradebook $book, QuarterGradebooks $action)
    {
        ClassAccess::teacher($request->user(), $book->classroom);
        $data = $request->validate(['title' => 'required|string|min:3|max:255', 'max_score' => 'required|integer|min:1|max:1000000',
            'category' => ['required', Rule::in(array_keys(Assessment::CATEGORIES))]]);
        $action->assessment($book, $data);
        return back()->with('success', 'Quarter assessment created.');
    }

    public function scores(Request $request, Assessment $assessment, QuarterGradebooks $action)
    {
        ClassAccess::teacher($request->user(), $assessment->classroom);
        $data = $request->validate(['grades' => 'required|array|min:1', 'grades.*.student_id' => 'required|integer|distinct', 'grades.*.score' => 'nullable|integer|min:0']);
        $action->scores($assessment, array_map(fn ($entry) => [...$entry, 'score' => $entry['score'] ?? null], $data['grades']));
        return back()->with('success', 'Quarter scores saved.');
    }

    public function updateAssessment(Request $request, Assessment $assessment, QuarterGradebooks $action)
    {
        ClassAccess::teacher($request->user(), $assessment->classroom);
        $data = $request->validate(['title' => 'required|string|min:3|max:255', 'max_score' => 'required|integer|min:1|max:1000000',
            'category' => ['required', Rule::in(array_keys(Assessment::CATEGORIES))]]);
        $action->updateAssessment($assessment, $data);
        return back()->with('success', 'Quarter assessment updated.');
    }

    public function publish(Request $request, QuarterGradebook $book, QuarterGradebooks $action)
    {
        ClassAccess::teacher($request->user(), $book->classroom);
        $publication = $action->publish($book);
        return redirect()->route('quarters.show', $book)->with('success', 'Quarter published. Snapshot #'.$publication->id.' is immutable.');
    }

    public function semester(Request $request, Classroom $classroom, QuarterGradebooks $action)
    {
        ClassAccess::teacher($request->user(), $classroom);
        $publication = $action->semester($classroom);
        return redirect()->route('semester.report', $publication);
    }

    public function studentIndex(Request $request, BuildStudentTranscript $transcripts)
    {
        $user = $request->user();
        $id = $user->id;
        // Membership in the published roster grants own historical report access,
        // even if enrollment subsequently ends. Never return all students' JSON.
        $quarters = QuarterPublication::whereRaw('jsonb_exists(snapshot->\'results\', ?)', [(string) $id])->get();
        $reports = SemesterPublication::whereRaw('jsonb_exists(snapshot->\'results\', ?)', [(string) $id])->get();
        $transcriptSemesters = $transcripts->availableSemesters($user);
        $standing = AcademicStanding::forStudent($user);

        return view('quarters.student-index', compact('quarters', 'reports', 'transcriptSemesters', 'standing'));
    }

    private function visibleResults(Request $request, Classroom $classroom, array $snapshot): array
    {
        if ($request->user()->role === 'admin') {
            return $snapshot['results'];
        }
        if ($request->user()->role === 'teacher') {
            ClassAccess::teacher($request->user(), $classroom);
            return $snapshot['results'];
        }
        abort_unless($request->user()->role === 'student' && isset($snapshot['results'][(string) $request->user()->id]), 403);
        return [$snapshot['results'][(string) $request->user()->id]];
    }

    public function quarterReport(Request $request, QuarterPublication $publication)
    {
        $snapshot = PublishedResults::quarterSnapshot($publication);
        $results = $this->visibleResults($request, $publication->gradebook->classroom, $snapshot);
        return response()->view('quarters.report', compact('publication', 'snapshot', 'results'))->header('Cache-Control', 'private, no-store');
    }

    public function semesterReport(Request $request, SemesterPublication $publication)
    {
        $snapshot = PublishedResults::semesterSnapshot($publication);
        $results = $this->visibleResults($request, $publication->classroom, $snapshot);
        return response()->view('quarters.semester', compact('publication', 'snapshot', 'results'))->header('Cache-Control', 'private, no-store');
    }
}
