<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_advances', function (Blueprint $table) {
            if (! Schema::hasColumn('cash_advances', 'project_start_date')) {
                $table->date('project_start_date')->nullable()->after('purpose');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cash_advances', function (Blueprint $table) {
            if (Schema::hasColumn('cash_advances', 'project_start_date')) {
                $table->dropColumn('project_start_date');
            }
        });
    }
};
