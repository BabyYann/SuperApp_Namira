<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('spmb_applicants', function (Blueprint $table) {
            if (! Schema::hasColumn('spmb_applicants', 'status_before_withdrawal')) {
                $table->string('status_before_withdrawal', 40)->nullable()->after('status');
            }
            if (! Schema::hasColumn('spmb_applicants', 'withdrawn_at')) {
                $table->timestamp('withdrawn_at')->nullable()->after('enrolled_by');
            }
            if (! Schema::hasColumn('spmb_applicants', 'withdrawn_by')) {
                $table->foreignId('withdrawn_by')->nullable()->after('withdrawn_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('spmb_applicants', 'withdrawal_reason')) {
                $table->string('withdrawal_reason', 150)->nullable()->after('withdrawn_by');
            }
            if (! Schema::hasColumn('spmb_applicants', 'withdrawal_notes')) {
                $table->text('withdrawal_notes')->nullable()->after('withdrawal_reason');
            }
            if (! Schema::hasColumn('spmb_applicants', 'restored_at')) {
                $table->timestamp('restored_at')->nullable()->after('withdrawal_notes');
            }
            if (! Schema::hasColumn('spmb_applicants', 'restored_by')) {
                $table->foreignId('restored_by')->nullable()->after('restored_at')->constrained('users')->nullOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('spmb_applicants', function (Blueprint $table) {
            foreach (['restored_by', 'withdrawn_by'] as $fkCol) {
                if (Schema::hasColumn('spmb_applicants', $fkCol)) {
                    $table->dropConstrainedForeignId($fkCol);
                }
            }

            $dropCols = array_values(array_filter([
                'status_before_withdrawal',
                'withdrawn_at',
                'withdrawal_reason',
                'withdrawal_notes',
                'restored_at',
            ], fn (string $col) => Schema::hasColumn('spmb_applicants', $col)));

            if (! empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
