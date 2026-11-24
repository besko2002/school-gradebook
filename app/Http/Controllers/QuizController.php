<?php

namespace App\Http\Controllers;

use App\Actions\SaveQuizAttempt;
use App\Models\Classroom;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Support\ClassAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizController extends Controller
{
    public function create(Request $request, Classroom $classroom)
    {
        ClassAccess::teacher($request->user(), $classroom);
        return view('learning.quiz-form', ['classroom' => $classroom, 'quiz' => new Quiz]);
    }

    public function edit(Request $request, Quiz $quiz)
    {
        ClassAccess::teacher($request->user(), $quiz->classroom);
        abort_if($quiz->published_at, 409, 'Published quizzes are immutable. Create a new quiz instead.');
        return view('learning.quiz-form', ['classroom' => $quiz->classroom, 'quiz' => $quiz]);
    }

    public function store(Request $request, Classroom $classroom)
    {
        ClassAccess::teacher($request->user(), $classroom);
        $quiz = new Quiz(['class_id' => $classroom->id, 'created_by' => $request->user()->id]);
        $this->saveQuiz($request, $quiz);
        return redirect()->route('learning.index', $classroom)->with('success', 'Quiz saved as draft.');
    }

    public function update(Request $request, Quiz $quiz)
    {
        ClassAccess::teacher($request->user(), $quiz->classroom);
        $this->saveQuiz($request, $quiz);
        return redirect()->route('learning.index', $quiz->classroom)->with('success', 'Quiz updated.');
    }

    private function saveQuiz(Request $request, Quiz $quiz): void
    {
        $data = $request->validate([
            'title' => 'required|string|max:255', 'duration_minutes' => 'required|integer|min:1|max:180',
            'questions' => 'required|array|list|min:1|max:100',
            'questions.*.prompt' => 'required|string|max:2000',
            'questions.*.choices' => 'required|array|list|min:2|max:6',
            'questions.*.choices.*' => 'required|string|max:1000',
            'questions.*.correct' => 'required|integer|min:0|max:5',
        ]);
        foreach ($data['questions'] as $index => $question) {
            if ((int) $question['correct'] >= count($question['choices'])) {
                throw ValidationException::withMessages(['questions.'.$index.'.correct' => 'Choose an existing choice.']);
            }
        }
        DB::transaction(function () use ($request, $quiz, $data) {
            $classroom = Classroom::whereKey($quiz->class_id)->lockForUpdate()->firstOrFail();
            ClassAccess::teacher($request->user(), $classroom);
            $locked = $quiz->exists ? Quiz::whereKey($quiz->id)->lockForUpdate()->firstOrFail() : $quiz;
            abort_if($locked->published_at, 409, 'Published quizzes cannot be edited.');
            $locked->fill($data)->save();
        });
    }

    public function publish(Request $request, Quiz $quiz)
    {
        DB::transaction(function () use ($request, $quiz) {
            $classroom = Classroom::whereKey($quiz->class_id)->lockForUpdate()->firstOrFail();
            ClassAccess::teacher($request->user(), $classroom);
            $locked = Quiz::whereKey($quiz->id)->lockForUpdate()->firstOrFail();
            $locked->update(['published_at' => $locked->published_at ?? now()]);
        });
        return back()->with('success', 'Quiz published. Questions and duration are now locked.');
    }

    public function review(Request $request, Quiz $quiz, SaveQuizAttempt $save)
    {
        ClassAccess::teacher($request->user(), $quiz->classroom);
        foreach ($quiz->attempts()->whereNull('submitted_at')->where('deadline_at', '<=', now()->toIso8601String())->get() as $attempt) {
            $save->handle($attempt);
        }
        return view('learning.review', ['quiz' => $quiz, 'attempts' => $quiz->attempts()->with('student')->get()]);
    }

    public function start(Request $request, Quiz $quiz)
    {
        ClassAccess::student($request->user(), $quiz->classroom);
        abort_unless($quiz->published_at, 404);
        $attempt = DB::transaction(function () use ($request, $quiz) {
            $locked = Quiz::whereKey($quiz->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->published_at, 404);
            return QuizAttempt::firstOrCreate(['quiz_id' => $quiz->id, 'student_id' => $request->user()->id], [
                'started_at' => now(), 'deadline_at' => now()->addMinutes($locked->duration_minutes), 'answers' => [],
            ]);
        });
        return redirect()->route('attempts.show', $attempt);
    }

    private function authorizeAttempt(Request $request, QuizAttempt $attempt): void
    {
        abort_unless($attempt->student_id === $request->user()->id, 403);
        ClassAccess::student($request->user(), $attempt->quiz->classroom);
        abort_unless($attempt->quiz->published_at, 404);
    }

    public function showAttempt(Request $request, QuizAttempt $attempt, SaveQuizAttempt $save)
    {
        $this->authorizeAttempt($request, $attempt);
        $attempt = $save->handle($attempt);
        $questions = $attempt->submitted_at ? [] : $attempt->quiz->studentQuestions();
        return response()->view('learning.attempt', compact('attempt', 'questions'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function saveAttempt(Request $request, QuizAttempt $attempt, SaveQuizAttempt $save)
    {
        $this->authorizeAttempt($request, $attempt);
        // Late or repeated requests ignore their payload entirely.
        $answers = null;
        if (!$attempt->submitted_at && now()->lessThan($attempt->deadline_at)) {
            $answers = $request->validate(['answers' => 'sometimes|array|max:100'])['answers'] ?? [];
        }
        $save->handle($attempt, $answers, $request->routeIs('attempts.submit'));
        return redirect()->route('attempts.show', $attempt)->with('success', 'Attempt saved.');
    }

    public function release(Request $request, QuizAttempt $attempt, SaveQuizAttempt $save)
    {
        DB::transaction(function () use ($request, $attempt, $save) {
            $classroom = Classroom::whereKey($attempt->quiz->class_id)->lockForUpdate()->firstOrFail();
            ClassAccess::teacher($request->user(), $classroom);
            $locked = $save->handle($attempt);
            abort_unless($locked->submitted_at, 422, 'Only submitted attempts can be released.');
            if (!$locked->released_at) {
                $locked->update(['released_at' => now(), 'released_by' => $request->user()->id]);
            }
        });
        return back()->with('success', 'Result released to student.');
    }
}
