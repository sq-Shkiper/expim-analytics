<?php

namespace App\Http\Controllers;

use App\Domain\Reports\Period;
use App\Domain\Reports\ProfitReport;
use App\Domain\Reports\StockReport;
use App\Enums\ExpenseType;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ProfitReport $report, StockReport $stockReport): View
    {
        $period = Period::fromRequest($request);
        $rows = $report->rows($period);

        $stockDate = min($period->to, CarbonImmutable::today())->toDateString();
        $stock = $stockReport->byProduct($stockDate);

        $byMarketplace = $report->groupBy($rows, 'marketplace_id', 'marketplace_name');

        return view('dashboard', [
            'period' => $period,
            'total' => $report->total($rows),
            'rows' => $rows->sortByDesc(fn ($row) => $row->profit())->values(),
            'byProduct' => $report->groupBy($rows, 'product_id', 'product_name'),
            'byMarketplace' => $byMarketplace,
            'expenseTypes' => ExpenseType::cases(),
            'maxExpense' => $byMarketplace->flatMap(fn ($row) => array_map(fn ($t) => $row->{$t->value}, ExpenseType::cases()))->max() ?? 0,
            'stock' => $stock,
            'stockDate' => CarbonImmutable::parse($stockDate),
        ]);
    }
}
