<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add multichain metadata columns to networks table safely without altering existing rows.
     */
    public function up(): void
    {
        Schema::table('networks', function (Blueprint $table) {
            if (!Schema::hasColumn('networks', 'chain_id')) {
                $table->unsignedBigInteger('chain_id')->nullable()->after('simbol');
            }
            if (!Schema::hasColumn('networks', 'explorer_url')) {
                $table->string('explorer_url', 500)->nullable()->after('rpc_url');
            }
            if (!Schema::hasColumn('networks', 'indexer_url')) {
                $table->string('indexer_url', 500)->nullable()->after('explorer_url');
            }
            if (!Schema::hasColumn('networks', 'provider')) {
                $table->string('provider', 50)->nullable()->after('indexer_url');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('networks', function (Blueprint $table) {
            foreach (['provider', 'indexer_url', 'explorer_url', 'chain_id'] as $column) {
                if (Schema::hasColumn('networks', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
