<?php

namespace Tests\Unit;

use App\Domain\Fifo\Allocation;
use App\Domain\Fifo\Batch;
use App\Domain\Fifo\FifoCalculator;
use App\Domain\Fifo\Outflow;
use PHPUnit\Framework\TestCase;

class FifoCalculatorTest extends TestCase
{
    public function test_sale_takes_oldest_batches_first(): void
    {
        $allocations = (new FifoCalculator())->allocate(
            [new Batch(2, '2026-12-03', 3, 1000_00), new Batch(1, '2026-12-01', 1, 800_00)],
            [new Outflow(10, '2026-12-05', 2), new Outflow(11, '2026-12-06', 1)],
        );

        $this->assertSame(
            [[10, 1, 1, 800_00], [10, 2, 1, 1000_00], [11, 2, 1, 1000_00]],
            array_map(fn (Allocation $a) => [$a->outflowId, $a->batchId, $a->quantity, $a->unitCost], $allocations),
        );
    }

    public function test_sale_cannot_use_batch_received_later(): void
    {
        $calculator = new FifoCalculator();

        $allocations = $calculator->allocate(
            [new Batch(1, '2026-12-10', 5, 600_00)],
            [new Outflow(10, '2026-12-05', 2)],
        );

        $this->assertSame(2, $calculator->shortage($allocations));
        $this->assertNull($allocations[0]->batchId);
    }
}
