<?php

namespace App\Http\Controllers;

use App\Actions\TransferQuizScores;
use App\Models\{Assessment, QuarterGradebook, Quiz};
use App\Support\ClassAccess;
use Illuminate\Http\Request;

class QuizTransferController extends Controller
{
    public function show(Request $request, Quiz $quiz, TransferQuizScores $transfer)
    {
        ClassAccess::teacher($request->user(), $quiz->classroom);
        $data = $request->validate(['quarter_gradebook_id' => 'nullable|integer|exists:quarter_gradebooks,id']);
        $preview = isset($data['quarter_gradebook_id'])
            ? $transfer->execute($quiz, QuarterGradebook::findOrFail($data['quarter_gradebook_id'])) : null;
        return $this->render($quiz, $preview, false);
    }

    public function store(Request $request, Quiz $quiz, TransferQuizScores $transfer)
    {
        ClassAccess::teacher($request->user(), $quiz->classroom);
        $data = $request->validate(['quarter_gradebook_id' => 'required|integer|exists:quarter_gradebooks,id']);
        $preview = $transfer->execute($quiz, QuarterGradebook::findOrFail($data['quarter_gradebook_id']), true);
        // Render results directly; a full roster should not be stored in a cookie session.
        return $this->render($quiz, $preview, true);
    }

    private function render(Quiz $quiz, ?array $preview, bool $imported)
    {
        $books = QuarterGradebook::where('class_id', $quiz->class_id)->whereDoesntHave('publication')->with('quarter')->orderBy('id')->get();
        $linked = Assessment::where('source_quiz_id', $quiz->id)->first();
        return response()->view('learning.quiz-transfer', compact('quiz', 'books', 'preview', 'imported', 'linked'))
            ->header('Cache-Control', 'private, no-store');
    }
}
