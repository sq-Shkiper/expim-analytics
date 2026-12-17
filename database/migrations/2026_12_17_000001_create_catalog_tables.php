<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplaces', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 64)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Один товар - несколько карточек на площадках: у Ozon свой SKU, у WB свой nmID.
        Schema::create('product_marketplace', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 64);
            $table->string('external_article', 128)->nullable();
            $table->timestamps();

            $table->unique(['marketplace_id', 'external_id']);
            $table->unique(['product_id', 'marketplace_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_marketplace');
        Schema::dropIfExists('products');
        Schema::dropIfExists('marketplaces');
    }
};
