<?php

namespace App\Domain\Operations;

use App\Domain\Fifo\Batch;
use App\Domain\Fifo\FifoCalculator;
use App\Domain\Fifo\FifoRecalculator;
use App\Domain\Fifo\Outflow;
use App\Domain\Fifo\Restock;
use App\Enums\ExpenseType;
use App\Events\InventoryChanged;
use App\Models\OperationChange;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Ручной ввод и исправление учётных операций.
 *
 * Любое изменение сначала проверяется на копии данных: если оно оставит какую-то продажу
 * без партии (например, удалить уже проданное поступление), оно отклоняется. Правки и удаления
 * пишутся в журнал с причиной, после изменения FIFO по товару пересобирается.
 */
class OperationService
{
    public function __construct(
        private readonly FifoCalculator $calculator,
        private readonly FifoRecalculator $recalculator,
    ) {
    }

    public function recordPurchase(int $productId, string $date, int $quantity, int $unitCost, ?string $document = null): Purchase
    {
        $purchase = Purchase::create([
            'product_id' => $productId,
            'received_at' => $date,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'document' => $document,
        ]);

        InventoryChanged::dispatch($productId);

        return $purchase;
    }

    /**
     * @param  array<string, int>  $expenses  тип расхода => сумма в копейках
     */
    public function recordSale(int $productId, int $marketplaceId, string $date, int $quantity, int $unitPrice, array $expenses = []): Sale
    {
        // id = PHP_INT_MAX: среди продаж одного дня новая списывается последней.
        $this->guard($productId, outflows: fn (array $o) => [...$o, new Outflow(PHP_INT_MAX, $date, $quantity)]);

        $sale = DB::transaction(function () use ($productId, $marketplaceId, $date, $quantity, $unitPrice, $expenses) {
            $sale = Sale::create([
                'product_id' => $productId,
                'marketplace_id' => $marketplaceId,
                'sold_at' => $date,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
            ]);

            $this->syncExpenses($sale, $expenses);

            return $sale;
        });

        InventoryChanged::dispatch($productId);

        return $sale;
    }

    public function recordReturn(Sale $sale, string $date, int $quantity, bool $restocked, ?string $reason = null, int $logistics = 0): SaleReturn
    {
        $this->assertReturnable($sale, $date, $quantity);

        $return = DB::transaction(function () use ($sale, $date, $quantity, $restocked, $reason, $logistics) {
            $return = SaleReturn::create([
                'sale_id' => $sale->id,
                'product_id' => $sale->product_id,
                'marketplace_id' => $sale->marketplace_id,
                'returned_at' => $date,
                'quantity' => $quantity,
                'restocked' => $restocked,
                'reason' => $reason,
            ]);

            $this->syncReturnLogistics($return, $logistics);

            return $return;
        });

        InventoryChanged::dispatch($sale->product_id);

        return $return;
    }

    public function updatePurchase(Purchase $purchase, string $date, int $quantity, int $unitCost, ?string $document, string $reason): void
    {
        $this->guard($purchase->product_id, batches: fn (array $b) => array_map(
            fn (Batch $x) => $x->id === $purchase->id ? new Batch($x->id, $date, $quantity, $unitCost) : $x,
            $b,
        ));

        $this->audited('purchase', $purchase, $reason, function () use ($purchase, $date, $quantity, $unitCost, $document) {
            $purchase->update(['received_at' => $date, 'quantity' => $quantity, 'unit_cost' => $unitCost, 'document' => $document]);
        });
    }

    public function deletePurchase(Purchase $purchase, string $reason): void
    {
        $this->guard($purchase->product_id, batches: fn (array $b) => array_values(array_filter($b, fn (Batch $x) => $x->id !== $purchase->id)));

        $this->audited('purchase', $purchase, $reason, fn () => $purchase->delete(), deleted: true);
    }

    /**
     * @param  array<string, int>  $expenses
     */
    public function updateSale(Sale $sale, int $marketplaceId, string $date, int $quantity, int $unitPrice, array $expenses, string $reason): void
    {
        $this->assertEditable($sale);

        if ($quantity < $sale->returnedQuantity()) {
            throw new InvalidOperation("По продаже уже оформлен возврат {$sale->returnedQuantity()} шт., количество не может быть меньше.");
        }

        if ($sale->returns()->where('returned_at', '<', $date)->exists()) {
            throw new InvalidOperation('Дата продажи не может быть позже даты возврата по ней.');
        }

        $this->guard($sale->product_id, outflows: fn (array $o) => array_map(
            fn (Outflow $x) => $x->id === $sale->id ? new Outflow($x->id, $date, $quantity) : $x,
            $o,
        ));

        $this->audited('sale', $sale, $reason, function () use ($sale, $marketplaceId, $date, $quantity, $unitPrice, $expenses) {
            $sale->update(['marketplace_id' => $marketplaceId, 'sold_at' => $date, 'quantity' => $quantity, 'unit_price' => $unitPrice]);
            $sale->returns()->update(['marketplace_id' => $marketplaceId]);
            $this->syncExpenses($sale, $expenses);
        });
    }

    public function deleteSale(Sale $sale, string $reason): void
    {
        $this->assertEditable($sale);

        $this->guard(
            $sale->product_id,
            outflows: fn (array $o) => array_values(array_filter($o, fn (Outflow $x) => $x->id !== $sale->id)),
            restocks: fn (array $r) => array_values(array_filter($r, fn (Restock $x) => $x->outflowId !== $sale->id)),
        );

        $this->audited('sale', $sale, $reason, fn () => $sale->delete(), deleted: true);
    }

    public function updateReturn(SaleReturn $return, string $date, int $quantity, bool $restocked, ?string $returnReason, int $logistics, string $reason): void
    {
        $this->assertReturnable($return->sale, $date, $quantity, except: $return);

        $this->guard($return->product_id, restocks: function (array $r) use ($return, $date, $quantity, $restocked) {
            $r = array_values(array_filter($r, fn (Restock $x) => $x->id !== $return->id));

            return $restocked ? [...$r, new Restock($return->id, $date, $return->sale_id, $quantity)] : $r;
        });

        $this->audited('return', $return, $reason, function () use ($return, $date, $quantity, $restocked, $returnReason, $logistics) {
            $return->update(['returned_at' => $date, 'quantity' => $quantity, 'restocked' => $restocked, 'reason' => $returnReason]);
            $this->syncReturnLogistics($return, $logistics);
        });
    }

    public function deleteReturn(SaleReturn $return, string $reason): void
    {
        $this->guard($return->product_id, restocks: fn (array $r) => array_values(array_filter($r, fn (Restock $x) => $x->id !== $return->id)));

        $this->audited('return', $return, $reason, fn () => $return->delete(), deleted: true);
    }

    public function snapshot(string $entity, Purchase|Sale|SaleReturn $model): array
    {
        $model->refresh();

        return match ($entity) {
            'purchase' => [
                'Дата' => $model->received_at->format('d.m.Y'),
                'Количество' => $model->quantity,
                'Цена закупки' => $model->unit_cost,
                'Документ' => $model->document,
            ],
            'sale' => [
                'Площадка' => $model->marketplace->name,
                'Дата' => $model->sold_at->format('d.m.Y'),
                'Количество' => $model->quantity,
                'Цена' => $model->unit_price,
                ...$model->expenses()->whereNull('return_id')->get()
                    ->mapWithKeys(fn ($e) => [$e->type->label() => $e->amount])->all(),
            ],
            'return' => [
                'Дата' => $model->returned_at->format('d.m.Y'),
                'Количество' => $model->quantity,
                'Состояние' => $model->conditionLabel(),
                'Причина' => $model->reason,
                'Обратная логистика' => (int) $model->expenses()->sum('amount'),
            ],
        };
    }

    /**
     * Проверяет изменение на копии операций товара: нехватка остатка не должна вырасти.
     */
    private function guard(int $productId, ?Closure $batches = null, ?Closure $outflows = null, ?Closure $restocks = null): void
    {
        $b = $this->recalculator->batches($productId);
        $o = $this->recalculator->outflows($productId);
        $r = $this->recalculator->restocks($productId);

        $before = $this->calculator->shortage($this->calculator->allocate($b, $o, $r));
        $after = $this->calculator->shortage($this->calculator->allocate(
            $batches ? $batches($b) : $b,
            $outflows ? $outflows($o) : $o,
            $restocks ? $restocks($r) : $r,
        ));

        if ($after > $before) {
            throw new InsufficientStock($after - $before);
        }
    }

    private function assertReturnable(Sale $sale, string $date, int $quantity, ?SaleReturn $except = null): void
    {
        if ($date < $sale->sold_at->toDateString()) {
            throw new InvalidOperation('Дата возврата не может быть раньше даты продажи ('.$sale->sold_at->format('d.m.Y').').');
        }

        $alreadyReturned = $sale->returns()->when($except, fn ($q) => $q->whereKeyNot($except->id))->sum('quantity');
        $available = $sale->quantity - $alreadyReturned;

        if ($quantity > $available) {
            throw new InvalidOperation("По этой продаже можно вернуть не больше {$available} шт.");
        }
    }

    /**
     * Продажи из API правит площадка: ручная правка разошлась бы с её отчётом и была бы перезаписана
     * следующей загрузкой. Возврат по такой продаже оформить можно.
     */
    private function assertEditable(Sale $sale): void
    {
        if ($sale->source === 'api') {
            throw new InvalidOperation('Продажа загружена с площадки и обновляется только импортом.');
        }
    }

    private function audited(string $entity, Purchase|Sale|SaleReturn $model, string $reason, Closure $change, bool $deleted = false): void
    {
        $productId = $model->product_id;
        $before = $this->snapshot($entity, $model);

        DB::transaction(function () use ($entity, $model, $reason, $change, $deleted, $productId, $before) {
            $change();

            OperationChange::create([
                'entity' => $entity,
                'entity_id' => $model->id,
                'product_id' => $productId,
                'action' => $deleted ? 'deleted' : 'updated',
                'before' => $before,
                'after' => $deleted ? null : $this->snapshot($entity, $model),
                'reason' => $reason,
            ]);
        });

        InventoryChanged::dispatch($productId);
    }

    /**
     * @param  array<string, int>  $expenses
     */
    private function syncExpenses(Sale $sale, array $expenses): void
    {
        foreach (ExpenseType::cases() as $type) {
            $amount = $expenses[$type->value] ?? 0;
            $existing = $sale->expenses()->whereNull('return_id')->where('type', $type->value)->first();

            if ($amount > 0) {
                $sale->expenses()->updateOrCreate(
                    ['id' => $existing?->id],
                    [
                        'product_id' => $sale->product_id,
                        'marketplace_id' => $sale->marketplace_id,
                        'incurred_at' => $sale->sold_at,
                        'type' => $type,
                        'amount' => $amount,
                    ],
                );
            } else {
                $existing?->delete();
            }
        }
    }

    private function syncReturnLogistics(SaleReturn $return, int $amount): void
    {
        $existing = $return->expenses()->first();

        if ($amount > 0) {
            $return->expenses()->updateOrCreate(['id' => $existing?->id], [
                'sale_id' => $return->sale_id,
                'product_id' => $return->product_id,
                'marketplace_id' => $return->marketplace_id,
                'incurred_at' => $return->returned_at,
                'type' => ExpenseType::Logistics,
                'amount' => $amount,
            ]);
        } else {
            $existing?->delete();
        }
    }
}
