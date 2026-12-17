<?php

namespace App\Integrations\Marketplaces;

use App\Events\InventoryChanged;
use App\Models\Expense;
use App\Models\Marketplace;
use App\Models\MarketplaceOperation;
use App\Models\MarketplaceSyncRun;
use App\Models\ProductMarketplace;
use App\Models\Sale;
use App\Models\SaleReturn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Загрузка операций площадки за период.
 *
 * Повторная загрузка того же периода безопасна: операции ищутся по внешнему ID,
 * неизменившиеся (тот же хэш) пропускаются, изменённые задним числом перезаписываются,
 * и по затронутым товарам пересчитывается FIFO.
 */
class MarketplaceImporter
{
    public function import(MarketplaceClient $client, CarbonImmutable $from, CarbonImmutable $to): MarketplaceSyncRun
    {
        $marketplace = Marketplace::where('code', $client->code())->firstOrFail();

        $run = MarketplaceSyncRun::create([
            'marketplace_id' => $marketplace->id,
            'period_from' => $from->toDateString(),
            'period_to' => $to->toDateString(),
            'status' => 'running',
            'received' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'started_at' => now(),
        ]);

        try {
            $changed = $this->storeRaw($client, $marketplace, $run);
            $affected = DB::transaction(fn () => $this->apply($client, $marketplace, $changed, $run));

            foreach ($affected as $productId) {
                InventoryChanged::dispatch($productId);
            }

            $run->status = $run->skipped > 0 && $run->error ? 'partial' : 'ok';
        } catch (Throwable $e) {
            $run->status = 'failed';
            $run->error = $e->getMessage();
        }

        $run->finished_at = now();
        $run->save();

        return $run;
    }

    /**
     * @return MarketplaceOperation[] новые и изменённые операции
     */
    private function storeRaw(MarketplaceClient $client, Marketplace $marketplace, MarketplaceSyncRun $run): array
    {
        $changed = [];

        foreach ($client->operations(CarbonImmutable::parse($run->period_from), CarbonImmutable::parse($run->period_to)) as $raw) {
            $run->received++;
            $hash = hash('sha256', json_encode($raw, JSON_UNESCAPED_UNICODE));

            $operation = MarketplaceOperation::firstOrNew([
                'marketplace_id' => $marketplace->id,
                'external_id' => $client->externalId($raw),
            ]);

            if ($operation->exists && $operation->payload_hash === $hash) {
                continue;
            }

            $operation->exists ? $run->updated++ : $run->created++;

            $operation->fill([
                'sync_run_id' => $run->id,
                'type' => $client->operationType($raw),
                'operation_date' => $client->operationDate($raw),
                'payload' => $raw,
                'payload_hash' => $hash,
                'processed_at' => null,
            ])->save();

            $changed[] = $operation;
        }

        return $changed;
    }

    /**
     * @param  MarketplaceOperation[]  $operations
     * @return int[] ID товаров, по которым нужен пересчёт
     */
    private function apply(MarketplaceClient $client, Marketplace $marketplace, array $operations, MarketplaceSyncRun $run): array
    {
        $products = ProductMarketplace::where('marketplace_id', $marketplace->id)->pluck('product_id', 'external_id');
        $normalized = collect($operations)->flatMap(fn (MarketplaceOperation $op) => $client->normalize($op->payload));
        $affected = [];
        $unknown = [];

        // Сначала продажи, потом возвраты и расходы: строка логистики WB может прийти раньше строки продажи.
        foreach ($normalized->sortBy(fn (NormalizedOperation $n) => $n->isSale() ? 0 : 1) as $item) {
            $productId = $products[$item->productExternalId] ?? null;

            if ($productId === null) {
                $unknown[$item->productExternalId] = true;
                $run->skipped++;

                continue;
            }

            $affected[$productId] = $productId;

            if ($item->isSale()) {
                Sale::updateOrCreate(
                    ['marketplace_id' => $marketplace->id, 'external_id' => $item->externalId],
                    ['product_id' => $productId, 'sold_at' => $item->date, 'quantity' => $item->quantity, 'unit_price' => $item->amount, 'source' => 'api'],
                );

                continue;
            }

            if ($item->isReturn()) {
                $saleId = Sale::where('marketplace_id', $marketplace->id)->where('external_id', $item->saleExternalId)->value('id');

                if ($saleId === null) {
                    $unknown['продажа '.$item->saleExternalId] = true;
                    $run->skipped++;

                    continue;
                }

                SaleReturn::updateOrCreate(
                    ['marketplace_id' => $marketplace->id, 'external_id' => $item->externalId],
                    [
                        'sale_id' => $saleId, 'product_id' => $productId, 'returned_at' => $item->date,
                        'quantity' => $item->quantity, 'restocked' => true, 'reason' => 'Возврат покупателем', 'source' => 'api',
                    ],
                );

                continue;
            }

            Expense::updateOrCreate(
                ['marketplace_id' => $marketplace->id, 'external_id' => $item->externalId],
                [
                    'product_id' => $productId,
                    'sale_id' => $item->saleExternalId
                        ? Sale::where('marketplace_id', $marketplace->id)->where('external_id', $item->saleExternalId)->value('id')
                        : null,
                    'incurred_at' => $item->date,
                    'type' => $item->expenseType,
                    'amount' => $item->amount,
                    'source' => 'api',
                ],
            );
        }

        if ($unknown !== []) {
            $run->error = 'Не найдено в системе: '.implode(', ', array_keys($unknown));
        }

        MarketplaceOperation::whereIn('id', array_map(fn ($op) => $op->id, $operations))->update(['processed_at' => now()]);

        return array_values($affected);
    }
}
