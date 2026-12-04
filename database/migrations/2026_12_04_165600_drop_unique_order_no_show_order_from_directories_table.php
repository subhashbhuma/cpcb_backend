<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('directories')) {
            return;
        }

        Schema::table('directories', function (Blueprint $table) {
            if ($this->indexExists('directories', 'directories_order_no_show_order_unique')) {
                $table->dropUnique('directories_order_no_show_order_unique');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('directories')) {
            return;
        }

        Schema::table('directories', function (Blueprint $table) {
            if (
                Schema::hasColumn('directories', 'order_no')
                && Schema::hasColumn('directories', 'show_order')
                && !$this->indexExists('directories', 'directories_order_no_show_order_unique')
            ) {
                $table->unique(['order_no', 'show_order'], 'directories_order_no_show_order_unique');
            }
        });
    }

    private function indexExists(string $table, string $name): bool
    {
        try {
            $indexes = Schema::getIndexes($table);
        } catch (\Throwable) {
            return false;
        }

        return collect($indexes)
            ->contains(fn (array $index) => ($index['name'] ?? null) === $name);
    }
};
