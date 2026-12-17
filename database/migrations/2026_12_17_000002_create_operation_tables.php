<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Все денежные суммы хранятся в копейках (bigint), чтобы FIFO и отчёты не накапливали ошибку округления.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->date('received_at');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_cost');
            $table->string('document', 128)->nullable();
            $table->timestamps();

            $table->index(['product_id', 'received_at']);
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('marketplace_id')->constrained();
            $table->date('sold_at');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->string('source', 16)->default('manual');
            $table->string('external_id', 128)->nullable();
            $table->timestamps();

            $table->unique(['marketplace_id', 'external_id']);
            $table->index(['sold_at', 'product_id']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('marketplace_id')->constrained();
            $table->date('incurred_at');
            $table->string('type', 32);
            $table->unsignedBigInteger('amount');
            $table->string('source', 16)->default('manual');
            $table->string('external_id', 128)->nullable();
            $table->timestamps();

            $table->unique(['marketplace_id', 'external_id']);
            $table->index(['incurred_at', 'product_id']);
        });

        // Производная таблица: полностью пересобирается FifoRecalculator по товару,
        // поэтому правки задним числом не требуют ручных корректировок.
        Schema::create('fifo_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_cost');
            $table->unsignedBigInteger('total_cost');
            $table->timestamps();

            $table->index('sale_id');
            $table->index('purchase_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fifo_allocations');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('purchases');
    }
};
