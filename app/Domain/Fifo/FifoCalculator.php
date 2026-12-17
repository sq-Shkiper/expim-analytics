<?php

namespace App\Domain\Fifo;

/**
 * Распределяет продажи по партиям в порядке поступления.
 *
 * Не обращается к БД, поэтому одинаково используется для пересчёта и для проверки
 * «хватит ли остатка», если добавить продажу задним числом.
 */
final class FifoCalculator
{
    /**
     * @param  Batch[]  $batches
     * @param  Outflow[]  $outflows
     * @return Allocation[]
     */
    public function allocate(array $batches, array $outflows): array
    {
        usort($batches, fn (Batch $a, Batch $b) => [$a->date, $a->id] <=> [$b->date, $b->id]);
        usort($outflows, fn (Outflow $a, Outflow $b) => [$a->date, $a->id] <=> [$b->date, $b->id]);

        $queue = [];
        $next = 0;
        $allocations = [];

        foreach ($outflows as $outflow) {
            // Продажа может списать только партии, поступившие в тот же день или раньше.
            while ($next < count($batches) && $batches[$next]->date <= $outflow->date) {
                $queue[] = ['batch' => $batches[$next], 'left' => $batches[$next]->quantity];
                $next++;
            }

            $need = $outflow->quantity;

            while ($need > 0 && $queue !== []) {
                $take = min($need, $queue[0]['left']);
                $allocations[] = new Allocation($outflow->id, $queue[0]['batch']->id, $take, $queue[0]['batch']->unitCost);
                $queue[0]['left'] -= $take;
                $need -= $take;

                if ($queue[0]['left'] === 0) {
                    array_shift($queue);
                }
            }

            if ($need > 0) {
                $allocations[] = new Allocation($outflow->id, null, $need, 0);
            }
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
}
