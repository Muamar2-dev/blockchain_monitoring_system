<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add chain_family and decimals to networks table safely and backfill existing EVM networks.
     */
    public function up(): void
    {
        Schema::table('networks', function (Blueprint $table) {
            if (!Schema::hasColumn('networks', 'chain_family')) {
                $table->string('chain_family', 30)->default('evm')->after('simbol');
            }
            if (!Schema::hasColumn('networks', 'decimals')) {
                $table->unsignedTinyInteger('decimals')->default(18)->after('chain_id');
            }
        });

        DB::table('networks')
            ->whereNull('chain_family')
            ->orWhere('chain_family', '')
            ->update(['chain_family' => 'evm']);

        DB::table('networks')
            ->whereNull('decimals')
            ->update(['decimals' => 18]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('networks', function (Blueprint $table) {
            foreach (['decimals', 'chain_family'] as $column) {
                if (Schema::hasColumn('networks', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
