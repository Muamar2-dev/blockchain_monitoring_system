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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('wallet_id')
                  ->constrained('wallets')
                  ->cascadeOnDelete();

            $table->string('transaction_hash', 255)->unique();
            $table->string('from_address', 255);
            $table->string('to_address', 255);
            $table->decimal('value', 30, 18);
            $table->decimal('gas_fee', 30, 18)->nullable();
            $table->unsignedBigInteger('block_number')->nullable();
            $table->string('status', 50);
            $table->timestamp('transaction_timestamp')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};