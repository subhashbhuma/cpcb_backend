<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('latest_cpcbs', function (Blueprint $table) {
            if (!Schema::hasColumn('latest_cpcbs', 'file_or_link')) {
                $column = $table->string('file_or_link')->default('file');
                if (Schema::hasColumn('latest_cpcbs', 'division_id')) {
                    $column->after('division_id');
                }
            }

            if (!Schema::hasColumn('latest_cpcbs', 'url')) {
                $column = $table->string('url', 2048)->nullable();
                if (Schema::hasColumn('latest_cpcbs', 'file_name_hi')) {
                    $column->after('file_name_hi');
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('latest_cpcbs', function (Blueprint $table) {
            $columnsToDrop = [];
            if (Schema::hasColumn('latest_cpcbs', 'file_or_link')) {
                $columnsToDrop[] = 'file_or_link';
            }
            if (Schema::hasColumn('latest_cpcbs', 'url')) {
                $columnsToDrop[] = 'url';
            }
            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
