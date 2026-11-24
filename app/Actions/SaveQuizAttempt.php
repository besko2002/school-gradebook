<?php

namespace App\Actions;

use App\Models\QuizAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SaveQuizAttempt
{
    public function handle(QuizAttempt $attempt, ?array $payload = null, bool $submit = false): QuizAttempt
    {
        return DB::transaction(function () use ($attempt, $payload, $submit) {
            $locked = QuizAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($locked->submitted_at) {
                return $locked;
            }
            $expired = now()->greaterThanOrEqualTo($locked->deadline_at);
            if (!$expired && $payload !== null) {
                $rules = ['answers' => 'present|array|max:100'];
                foreach ($payload as $index => $answer) {
                    abort_unless(ctype_digit((string) $index) && isset($locked->quiz->questions[(int) $index]), 422, 'Unknown question.');
                    $rules['answers.'.$index] = 'required|integer|min:0|max:'.(count($locked->quiz->questions[(int) $index]['choices']) - 1);
                }
                Validator::make(['answers' => $payload], $rules)->validate();
                $locked->answers = array_replace($locked->answers ?? [], $payload);
            }
            if ($expired || $submit) {
                $score = 0;
                foreach ($locked->quiz->questions as $index => $question) {
                    if (isset($locked->answers[$index]) && (int) $locked->answers[$index] === (int) $question['correct']) {
                        $score++;
                    }
                }
                $locked->score = $score;
                // Expired work is finalized at its deadline, never accepting late answers.
                $locked->submitted_at = $expired ? $locked->deadline_at : now();
            }
            $locked->save();
            return $locked;
        });
    }
}
