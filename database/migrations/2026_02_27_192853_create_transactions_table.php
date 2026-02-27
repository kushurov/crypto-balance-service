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
            $table->foreignId('wallet_id')->constrained()->onDelete('cascade');
            $table->string('type', 20);
            $table->string('status', 20);
            $table->decimal('amount', 28, 18);
            $table->decimal('fee', 28, 18)->default(0);
            $table->string('tx_hash')->nullable();
            $table->unsignedInteger('confirmations')->default(0);
            $table->unsignedInteger('confirmations_required')->default(0);
            $table->string('address')->nullable();
            $table->string('risk_level', 10)->default('low');
            $table->text('risk_comment')->nullable();
            $table->timestamps();

            $table->index(['wallet_id', 'type']);
            $table->index('tx_hash');
            $table->index('status');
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
