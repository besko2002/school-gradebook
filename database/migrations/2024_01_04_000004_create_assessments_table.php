<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->onDelete('cascade');
            $table->foreignId('teacher_id')->constrained('users');
            $table->string('title');
            $table->integer('max_score')->unsigned();
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index('class_id');
            $table->index('status');
        });

        DB::statement('ALTER TABLE assessments ADD CONSTRAINT check_max_score_positive CHECK (max_score > 0)');
    }

    public function down(): void {
        Schema::dropIfExists('assessments');
    }
};
