<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->foreignId('semester_id')->nullable()->constrained('semesters')->restrictOnDelete();
        });

        DB::table('classes')->orderBy('id')->each(function ($classroom) {
            $query = DB::table('semesters')->where('name', $classroom->semester);
            if ($classroom->section_id) {
                $section = DB::table('sections')->find($classroom->section_id);
                if ($section?->semester_id) {
                    $query->where('id', $section->semester_id);
                } elseif ($section?->school_year_id) {
                    $query->where('school_year_id', $section->school_year_id);
                }
            }
            $ids = $query->pluck('id');
            if ($ids->count() === 1) {
                DB::table('classes')->where('id', $classroom->id)->update(['semester_id' => $ids->first()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('classes', fn (Blueprint $table) => $table->dropConstrainedForeignId('semester_id'));
    }
};
