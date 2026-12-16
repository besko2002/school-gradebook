<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->decimal('credit_hours', 5, 2)->default(1.00);
        });

        Schema::create('grading_scales', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->default('Standard 4.0');
            $table->string('letter', 8);
            $table->decimal('min_percentage', 5, 2);
            $table->decimal('max_percentage', 5, 2);
            $table->decimal('gpa_points', 4, 2);
            $table->boolean('is_default')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['name', 'letter']);
            $table->index(['is_default', 'min_percentage']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX IF NOT EXISTS quarter_publications_snapshot_gin_idx ON quarter_publications USING GIN (snapshot)');
            DB::statement('CREATE INDEX IF NOT EXISTS semester_publications_snapshot_gin_idx ON semester_publications USING GIN (snapshot)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS semester_publications_snapshot_gin_idx');
            DB::statement('DROP INDEX IF EXISTS quarter_publications_snapshot_gin_idx');
        }

        Schema::dropIfExists('grading_scales');

        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn('credit_hours');
        });
    }
};
