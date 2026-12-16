<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('transcript_verifications', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('digest', 64)->unique();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semesters')->restrictOnDelete();
            $table->foreignId('school_year_id')->nullable()->constrained('school_years')->restrictOnDelete();
            $table->jsonb('metadata');
            $table->timestampTz('issued_at');
            $table->timestamps();

            $table->index(['student_id', 'semester_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transcript_verifications');
    }
};
