<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('students')) {
            return;
        }

        // Normalize blank strings to NULL so UNIQUE constraints do not collide on empty values
        DB::table('students')->where('nis', '')->update(['nis' => null]);
        DB::table('students')->where('nisn', '')->update(['nisn' => null]);
        DB::table('students')->where('va_number', '')->update(['va_number' => null]);

        $existingIndexes = collect(Schema::getIndexes('students'))
            ->pluck('name')
            ->all();

        // Check duplicate counts dynamically before adding UNIQUE constraints
        $hasDupUnitNis = DB::table('students')
            ->select('unit_id', 'nis')
            ->whereNotNull('nis')
            ->groupBy('unit_id', 'nis')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        $hasDupVa = DB::table('students')
            ->select('va_number')
            ->whereNotNull('va_number')
            ->groupBy('va_number')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        Schema::table('students', function (Blueprint $table) use ($existingIndexes, $hasDupUnitNis, $hasDupVa) {
            if (!in_array('students_unit_nis_unique', $existingIndexes, true) && !in_array('students_unit_nis_idx', $existingIndexes, true)) {
                if (!$hasDupUnitNis) {
                    $table->unique(['unit_id', 'nis'], 'students_unit_nis_unique');
                } else {
                    $table->index(['unit_id', 'nis'], 'students_unit_nis_idx');
                }
            }

            if (!$hasDupVa && !in_array('students_va_number_unique', $existingIndexes, true)) {
                if (in_array('students_va_number_index', $existingIndexes, true)) {
                    $table->dropIndex('students_va_number_index');
                }
                $table->unique(['va_number'], 'students_va_number_unique');
            }

            if (!in_array('students_unit_nisn_idx', $existingIndexes, true)) {
                $table->index(['unit_id', 'nisn'], 'students_unit_nisn_idx');
            }

            if (!in_array('students_unit_full_name_idx', $existingIndexes, true)) {
                $table->index(['unit_id', 'full_name'], 'students_unit_full_name_idx');
            }

            if (!in_array('students_unit_created_idx', $existingIndexes, true)) {
                $table->index(['unit_id', 'created_at'], 'students_unit_created_idx');
            }

            if (!in_array('students_unit_year_class_idx', $existingIndexes, true)) {
                $table->index(['unit_id', 'academic_year_id', 'classroom_id'], 'students_unit_year_class_idx');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('students')) {
            return;
        }

        $existingIndexes = collect(Schema::getIndexes('students'))
            ->pluck('name')
            ->all();

        Schema::table('students', function (Blueprint $table) use ($existingIndexes) {
            if (in_array('students_unit_nis_unique', $existingIndexes, true)) {
                $table->dropUnique('students_unit_nis_unique');
            }
            if (in_array('students_unit_nis_idx', $existingIndexes, true)) {
                $table->dropIndex('students_unit_nis_idx');
            }
            if (in_array('students_va_number_unique', $existingIndexes, true)) {
                $table->dropUnique('students_va_number_unique');
                if (!in_array('students_va_number_index', $existingIndexes, true)) {
                    $table->index(['va_number'], 'students_va_number_index');
                }
            }
            if (in_array('students_unit_nisn_idx', $existingIndexes, true)) {
                $table->dropIndex('students_unit_nisn_idx');
            }
            if (in_array('students_unit_full_name_idx', $existingIndexes, true)) {
                $table->dropIndex('students_unit_full_name_idx');
            }
            if (in_array('students_unit_created_idx', $existingIndexes, true)) {
                $table->dropIndex('students_unit_created_idx');
            }
            if (in_array('students_unit_year_class_idx', $existingIndexes, true)) {
                $table->dropIndex('students_unit_year_class_idx');
            }
        });
    }
};
