<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_id')->constrained();
            $table->date('period_from');
            $table->date('period_to');
            $table->string('status', 16);
            $table->unsignedInteger('received')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
        });

        // Сырые ответы API храним как есть: по ним можно пересобрать продажи и расходы
        // после исправления маппинга, а хэш показывает, что площадка изменила операцию задним числом.
        Schema::create('marketplace_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_id')->constrained();
            $table->foreignId('sync_run_id')->nullable()->constrained('marketplace_sync_runs')->nullOnDelete();
            $table->string('external_id', 128);
            $table->string('type', 64);
            $table->date('operation_date');
            $table->json('payload');
            $table->char('payload_hash', 64);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['marketplace_id', 'external_id']);
            $table->index('operation_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_operations');
        Schema::dropIfExists('marketplace_sync_runs');
    }
};
