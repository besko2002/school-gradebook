<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('quarter_correction_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quarter_publication_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('revision_number');
            $table->text('reason');
            $table->jsonb('previous_result');
            $table->jsonb('result');
            $table->jsonb('changes');
            $table->jsonb('snapshot');
            $table->foreignId('corrected_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('corrected_at');

            $table->unique(['quarter_publication_id', 'revision_number']);
            $table->index(['quarter_publication_id', 'student_id', 'revision_number']);
        });

        Schema::create('semester_correction_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semester_publication_id')->constrained()->restrictOnDelete();
            $table->foreignId('quarter_correction_revision_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('revision_number');
            $table->text('reason');
            $table->jsonb('previous_result');
            $table->jsonb('result');
            $table->jsonb('snapshot');
            $table->foreignId('corrected_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('corrected_at');

            $table->unique(['semester_publication_id', 'revision_number']);
            $table->index(['semester_publication_id', 'student_id', 'revision_number']);
        });

        // Revisions are append-only too. The shared snapshot trigger already exists.
        foreach (['quarter_correction_revisions', 'semester_correction_revisions'] as $table) {
            DB::unprepared("CREATE TRIGGER immutable_correction BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION reject_grade_snapshot_mutation()");
        }
    }

    public function down(): void
    {
        foreach (['quarter_correction_revisions', 'semester_correction_revisions'] as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS immutable_correction ON {$table}");
        }
        Schema::dropIfExists('semester_correction_revisions');
        Schema::dropIfExists('quarter_correction_revisions');
    }
};
