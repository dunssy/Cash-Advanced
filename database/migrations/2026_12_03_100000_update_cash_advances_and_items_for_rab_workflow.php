<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_advances', function (Blueprint $table) {
            if (!Schema::hasColumn('cash_advances', 'atasan_id')) {
                $table->foreignId('atasan_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('cash_advances', 'atasan_approved_by')) {
                $table->foreignId('atasan_approved_by')->nullable()->after('approved_by')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('cash_advances', 'atasan_approved_at')) {
                $table->timestamp('atasan_approved_at')->nullable()->after('atasan_approved_by');
            }
            if (!Schema::hasColumn('cash_advances', 'atasan_approval_notes')) {
                $table->text('atasan_approval_notes')->nullable()->after('atasan_approved_at');
            }
            if (!Schema::hasColumn('cash_advances', 'disbursement_proof')) {
                $table->string('disbursement_proof')->nullable()->after('disbursement_ref');
            }
        });

        Schema::table('cash_advance_items', function (Blueprint $table) {
            if (!Schema::hasColumn('cash_advance_items', 'original_quantity')) {
                $table->decimal('original_quantity', 10, 2)->nullable()->after('quantity');
            }
            if (!Schema::hasColumn('cash_advance_items', 'original_unit_price')) {
                $table->decimal('original_unit_price', 15, 2)->nullable()->after('unit_price');
            }
            if (!Schema::hasColumn('cash_advance_items', 'original_subtotal')) {
                $table->decimal('original_subtotal', 15, 2)->nullable()->after('subtotal');
            }
            if (!Schema::hasColumn('cash_advance_items', 'reviewer_notes')) {
                $table->text('reviewer_notes')->nullable()->after('notes');
            }
            if (!Schema::hasColumn('cash_advance_items', 'updated_by')) {
                $table->foreignId('updated_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('cash_advances', function (Blueprint $table) {
            foreach (['atasan_id', 'atasan_approved_by'] as $fkCol) {
                if (Schema::hasColumn('cash_advances', $fkCol)) {
                    $table->dropConstrainedForeignId($fkCol);
                }
            }
            foreach (['atasan_approved_at', 'atasan_approval_notes', 'disbursement_proof'] as $col) {
                if (Schema::hasColumn('cash_advances', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('cash_advance_items', function (Blueprint $table) {
            if (Schema::hasColumn('cash_advance_items', 'updated_by')) {
                $table->dropConstrainedForeignId('updated_by');
            }
            foreach (['original_quantity', 'original_unit_price', 'original_subtotal', 'reviewer_notes'] as $col) {
                if (Schema::hasColumn('cash_advance_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
