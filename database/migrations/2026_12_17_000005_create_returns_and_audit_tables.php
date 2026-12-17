<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('marketplace_id')->constrained();
            $table->date('returned_at');
            $table->unsignedInteger('quantity');
            // true - товар вернулся годным и снова продаётся, false - брак или утерян, себестоимость остаётся убытком.
            $table->boolean('restocked');
            $table->string('reason')->nullable();
            $table->string('source', 16)->default('manual');
            $table->string('external_id', 128)->nullable();
            $table->timestamps();

            $table->unique(['marketplace_id', 'external_id']);
            $table->index(['returned_at', 'product_id']);
        });

        // Строки с return_id - единицы, которые возврат положил обратно в партию.
        Schema::table('fifo_allocations', function (Blueprint $table) {
            $table->foreignId('return_id')->nullable()->after('purchase_id')->constrained('returns')->cascadeOnDelete();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('return_id')->nullable()->after('sale_id')->constrained('returns')->cascadeOnDelete();
        });

        // Журнал правок учётных данных: что было, что стало и почему.
        Schema::create('operation_changes', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 16);
            $table->unsignedBigInteger('entity_id');
            $table->foreignId('product_id')->constrained();
            $table->string('action', 16);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason');
            $table->timestamp('created_at');

            $table->index(['entity', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operation_changes');

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('return_id');
        });

        Schema::table('fifo_allocations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('return_id');
        });

        Schema::dropIfExists('returns');
    }
};
