<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('assessments', function (Blueprint $table) {
            // One quiz can contribute to only one gradebook assessment (not one per retry).
            $table->foreignId('source_quiz_id')->nullable()->unique()->constrained('quizzes')->restrictOnDelete();
        });
        Schema::table('grades', function (Blueprint $table) {
            $table->foreignId('imported_quiz_attempt_id')->nullable()->constrained('quiz_attempts')->restrictOnDelete();
            $table->timestampTz('quiz_imported_at')->nullable();
            $table->foreignId('quiz_imported_by')->nullable()->constrained('users')->restrictOnDelete();
            // Keep intentional manual clearing distinguishable from an untouched blank.
            $table->timestampTz('manual_score_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('grades', function (Blueprint $table) {
            $table->dropConstrainedForeignId('imported_quiz_attempt_id');
            $table->dropConstrainedForeignId('quiz_imported_by');
            $table->dropColumn(['quiz_imported_at', 'manual_score_at']);
        });
        Schema::table('assessments', fn (Blueprint $table) => $table->dropConstrainedForeignId('source_quiz_id'));
    }
};
