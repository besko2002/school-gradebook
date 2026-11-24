<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('quarter_gradebooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('quarter_id')->constrained()->restrictOnDelete();
            $table->jsonb('weights');
            $table->jsonb('roster');
            $table->timestamps();
            $table->unique(['class_id', 'quarter_id']);
        });
        Schema::table('assessments', function (Blueprint $table) {
            $table->foreignId('quarter_gradebook_id')->nullable()->constrained()->restrictOnDelete();
        });
        Schema::create('quarter_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quarter_gradebook_id')->unique()->constrained()->restrictOnDelete();
            $table->jsonb('snapshot');
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at');
        });
        Schema::create('semester_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->jsonb('snapshot');
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at');
            $table->unique(['class_id', 'semester_id']);
        });
        // Reports are append-only even if a future controller accidentally attempts a rewrite.
        DB::unprepared("CREATE OR REPLACE FUNCTION reject_grade_snapshot_mutation() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'Published grade snapshots are immutable'; END; $$ LANGUAGE plpgsql");
        foreach (['quarter_publications', 'semester_publications'] as $table) {
            DB::unprepared("CREATE TRIGGER immutable_snapshot BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION reject_grade_snapshot_mutation()");
        }
        // No automatic assignment: legacy assessment dates/labels are not reliable quarter evidence.
    }

    public function down(): void
    {
        Schema::dropIfExists('semester_publications');
        Schema::dropIfExists('quarter_publications');
        DB::unprepared('DROP FUNCTION IF EXISTS reject_grade_snapshot_mutation()');
        Schema::table('assessments', fn (Blueprint $table) => $table->dropConstrainedForeignId('quarter_gradebook_id'));
        Schema::dropIfExists('quarter_gradebooks');
    }
};
