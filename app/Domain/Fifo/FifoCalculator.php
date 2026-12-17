<?php

namespace App\Domain\Fifo;

/**
 * Распределяет продажи по партиям в порядке поступления и возвращает в партии единицы,
 * пришедшие обратно на склад.
 *
 * Не обращается к БД, поэтому одинаково используется для пересчёта и для проверки
 * «хватит ли остатка», если изменить операции задним числом.
 */
final class FifoCalculator
{
    private const BATCH = 0;
    private const OUTFLOW = 1;
    private const RESTOCK = 2;

    /**
     * @param  Batch[]  $batches
     * @param  Outflow[]  $outflows
     * @param  Restock[]  $restocks
     * @return Allocation[]
     */
    public function allocate(array $batches, array $outflows, array $restocks = []): array
    {
        // В один день: сначала поступления, потом продажи, потом возвраты.
        $events = [
            ...array_map(fn (Batch $b) => [$b->date, self::BATCH, $b->id, $b], $batches),
            ...array_map(fn (Outflow $o) => [$o->date, self::OUTFLOW, $o->id, $o], $outflows),
            ...array_map(fn (Restock $r) => [$r->date, self::RESTOCK, $r->id, $r], $restocks),
        ];
        usort($events, fn ($a, $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

        /** @var array<int, array{batch: Batch, left: int}> $stock партии с остатком, ключ - id партии */
        $stock = [];
        /** @var array<int, Allocation[]> $taken списания каждой продажи, чтобы возврат знал, куда класть */
        $taken = [];
        $allocations = [];

        foreach ($events as [, $type, , $event]) {
            match ($type) {
                self::BATCH => $stock[$event->id] = ['batch' => $event, 'left' => $event->quantity],
                self::OUTFLOW => $this->takeFromStock($event, $stock, $taken, $allocations),
                self::RESTOCK => $this->putBack($event, $stock, $taken, $allocations),
            };
        }

        return $allocations;
    }

    /**
     * @param  Allocation[]  $allocations
     */
    public function shortage(array $allocations): int
    {
        return array_sum(array_map(
            fn (Allocation $a) => $a->isShortage() ? $a->quantity : 0,
            $allocations,
        ));
    }

    private function takeFromStock(Outflow $outflow, array &$stock, array &$taken, array &$allocations): void
    {
        $need = $outflow->quantity;
        $this->sortStock($stock);

        foreach ($stock as $batchId => &$entry) {
            if ($need === 0) {
                break;
            }

            $take = min($need, $entry['left']);
            if ($take === 0) {
                continue;
            }

            $allocation = new Allocation($outflow->id, $batchId, $take, $entry['batch']->unitCost);
            $allocations[] = $taken[$outflow->id][] = $allocation;
            $entry['left'] -= $take;
            $need -= $take;
        }
        unset($entry);

        if ($need > 0) {
            $allocations[] = $taken[$outflow->id][] = new Allocation($outflow->id, null, $need, 0);
        }
    }

    /**
     * Возвращённые единицы кладутся в те партии, из которых их списала продажа, начиная с последней:
     * так себестоимость возврата совпадает с себестоимостью, которую продажа уже учла.
     */
    private function putBack(Restock $restock, array &$stock, array &$taken, array &$allocations): void
    {
        $left = $restock->quantity;

        foreach (array_reverse(array_keys($taken[$restock->outflowId] ?? [])) as $i) {
            if ($left === 0) {
                break;
            }

            $source = $taken[$restock->outflowId][$i];
            $qty = min($left, $source->quantity);

            if ($source->batchId !== null) {
                $stock[$source->batchId]['left'] += $qty;
            }

            $allocations[] = new Allocation($restock->outflowId, $source->batchId, $qty, $source->unitCost, $restock->id);
            $taken[$restock->outflowId][$i] = new Allocation($source->outflowId, $source->batchId, $source->quantity - $qty, $source->unitCost);
            $left -= $qty;
        }
    }

    private function sortStock(array &$stock): void
    {
        uasort($stock, fn ($a, $b) => [$a['batch']->date, $a['batch']->id] <=> [$b['batch']->date, $b['batch']->id]);
    }
}
