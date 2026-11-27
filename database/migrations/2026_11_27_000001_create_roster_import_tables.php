<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('roster_import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('users')->restrictOnDelete();
            $table->string('original_name');
            $table->char('file_hash', 64);
            $table->string('status', 16)->default('previewed');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->timestampTz('previewed_at')->nullable();
            $table->timestampTz('committed_at')->nullable();
            $table->timestamps();

            $table->index(['admin_id', 'created_at']);
            $table->index(['file_hash', 'status']);
        });

        Schema::create('roster_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('roster_import_batches')->cascadeOnDelete();
            $table->unsignedInteger('line_number');
            $table->string('student_number')->nullable();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('class_code')->nullable();
            $table->string('enrollment_status', 16)->nullable();
            $table->string('planned_action', 32)->nullable();
            $table->foreignId('student_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->jsonb('errors')->nullable();
            $table->jsonb('warnings')->nullable();
            $table->text('parse_error')->nullable();
            $table->string('result', 32)->nullable();
            $table->text('result_message')->nullable();
            $table->timestamps();

            $table->unique(['batch_id', 'line_number']);
            $table->index(['batch_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roster_import_rows');
        Schema::dropIfExists('roster_import_batches');
    }
};
