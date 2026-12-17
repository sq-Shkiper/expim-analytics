<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Настройки ценообразования площадки: применяются, если у товара нет индивидуального расчёта,
        // а ставки - если по товару на площадке ещё нет истории продаж.
        Schema::table('marketplaces', function (Blueprint $table) {
            $table->decimal('target_margin', 5, 2)->default(25);
            $table->decimal('min_margin', 5, 2)->default(10);
            $table->decimal('commission_rate', 5, 2)->default(15);
            $table->decimal('advertising_rate', 5, 2)->default(5);
            $table->unsignedBigInteger('logistics_per_unit')->default(100_00);
            $table->unsignedInteger('price_rounding')->default(10);
        });

        Schema::table('product_marketplace', function (Blueprint $table) {
            $table->unsignedBigInteger('price')->nullable();
            $table->timestamp('price_updated_at')->nullable();
        });

        // Индивидуальный расчёт товара на площадке. Пустое поле ставки - брать из истории продаж.
        Schema::create('pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 16);
            $table->decimal('target_margin', 5, 2)->nullable();
            $table->unsignedBigInteger('fixed_price')->nullable();
            $table->decimal('commission_rate', 5, 2)->nullable();
            $table->decimal('advertising_rate', 5, 2)->nullable();
            $table->unsignedBigInteger('logistics_per_unit')->nullable();
            $table->unsignedBigInteger('other_per_unit')->nullable();
            $table->string('comment')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'marketplace_id']);
        });

        Schema::create('price_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('old_price')->nullable();
            $table->unsignedBigInteger('new_price');
            $table->decimal('margin', 6, 2)->nullable();
            $table->string('source', 16);
            $table->string('comment')->nullable();
            // Заполняется после отправки цены в API площадки; до этого изменение в очереди на выгрузку.
            $table->timestamp('exported_at')->nullable();
            $table->timestamp('created_at');

            $table->index(['product_id', 'marketplace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_changes');
        Schema::dropIfExists('pricing_rules');

        Schema::table('product_marketplace', function (Blueprint $table) {
            $table->dropColumn(['price', 'price_updated_at']);
        });

        Schema::table('marketplaces', function (Blueprint $table) {
            $table->dropColumn(['target_margin', 'min_margin', 'commission_rate', 'advertising_rate', 'logistics_per_unit', 'price_rounding']);
        });
    }
};
