<?php

namespace App\Http\Controllers;

use App\Domain\Reports\Period;
use App\Domain\Reports\ProfitReport;
use App\Enums\ExpenseType;
use App\Models\Expense;
use App\Models\Marketplace;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Расшифровка любого показателя сводки до отдельных операций. Итоги считаются тем же
 * ProfitReport, что и на сводке, а строки - из исходных таблиц, поэтому расхождение сразу видно.
 */
class DetailController extends Controller
{
    public function __invoke(Request $request, ProfitReport $report): View
    {
        $period = Period::fromRequest($request);
        $productId = $request->integer('product') ?: null;
        $marketplaceId = $request->integer('marketplace') ?: null;

        $scope = fn (Builder $q) => $q
            ->when($productId, fn ($q) => $q->where('product_id', $productId))
            ->when($marketplaceId, fn ($q) => $q->where('marketplace_id', $marketplaceId));

        $sales = Sale::query()
            ->tap($scope)
            ->where('sold_at', '>=', $period->fromDate())
            ->where('sold_at', '<', $period->untilDate())
            ->with(['product', 'marketplace', 'allocations.purchase', 'expenses' => fn ($q) => $q->whereNull('return_id')])
            ->orderBy('sold_at')->orderBy('id')
            ->get();

        $returns = SaleReturn::query()
            ->tap($scope)
            ->where('returned_at', '>=', $period->fromDate())
            ->where('returned_at', '<', $period->untilDate())
            ->with(['product', 'marketplace', 'sale', 'allocations.purchase', 'expenses'])
            ->orderBy('returned_at')->orderBy('id')
            ->get();

        // Расходы попадают в период по своей дате, поэтому могут относиться к продаже вне периода
        // или вообще не иметь продажи (хранение, штрафы) - их показываем отдельным списком.
        $looseExpenses = Expense::query()
            ->tap($scope)
            ->where('incurred_at', '>=', $period->fromDate())
            ->where('incurred_at', '<', $period->untilDate())
            ->whereNotIn('id', $sales->flatMap->expenses->pluck('id')->merge($returns->flatMap->expenses->pluck('id')))
            ->with(['product', 'marketplace', 'sale'])
            ->orderBy('incurred_at')
            ->get();

        $rows = $report->rows($period)
            ->when($productId, fn ($c) => $c->where('product_id', $productId))
            ->when($marketplaceId, fn ($c) => $c->where('marketplace_id', $marketplaceId));

        return view('details', [
            'period' => $period,
            'metric' => $request->query('metric'),
            'productId' => $productId,
            'marketplaceId' => $marketplaceId,
            'products' => Product::orderBy('name')->get(),
            'marketplaces' => Marketplace::orderBy('name')->get(),
            'sales' => $sales,
            'returns' => $returns,
            'looseExpenses' => $looseExpenses,
            'total' => $report->total($rows),
            'expenseTypes' => ExpenseType::cases(),
        ]);
    }
}
