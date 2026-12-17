<?php

namespace App\Http\Controllers;

use App\Domain\Operations\InsufficientStock;
use App\Domain\Operations\OperationService;
use App\Domain\Reports\Period;
use App\Enums\ExpenseType;
use App\Http\Requests\StorePurchaseRequest;
use App\Http\Requests\StoreSaleRequest;
use App\Models\Marketplace;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OperationController extends Controller
{
    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);

        return view('operations', [
            'period' => $period,
            'products' => Product::orderBy('name')->get(),
            'marketplaces' => Marketplace::orderBy('name')->get(),
            'expenseTypes' => ExpenseType::cases(),
            'purchases' => Purchase::with('product')
                ->withSum('allocations as sold', 'quantity')
                ->where('received_at', '>=', $period->fromDate())
                ->where('received_at', '<', $period->untilDate())
                ->orderByDesc('received_at')->orderByDesc('id')
                ->get(),
            'sales' => Sale::with(['product', 'marketplace'])
                ->withSum('allocations as cogs', 'total_cost')
                ->withSum('expenses as expenses_total', 'amount')
                ->where('sold_at', '>=', $period->fromDate())
                ->where('sold_at', '<', $period->untilDate())
                ->orderByDesc('sold_at')->orderByDesc('id')
                ->get(),
        ]);
    }

    public function storePurchase(StorePurchaseRequest $request, OperationService $service): RedirectResponse
    {
        $service->recordPurchase(
            $request->integer('product_id'),
            $request->date('date')->toDateString(),
            $request->integer('quantity'),
            Money::toKopecks($request->input('unit_cost')),
            $request->input('document'),
        );

        return back()->with('status', 'Поступление добавлено, себестоимость и остатки пересчитаны.');
    }

    public function storeSale(StoreSaleRequest $request, OperationService $service): RedirectResponse
    {
        $expenses = collect(ExpenseType::cases())
            ->mapWithKeys(fn (ExpenseType $t) => [$t->value => Money::toKopecks($request->input("expenses.{$t->value}"))])
            ->all();

        try {
            $service->recordSale(
                $request->integer('product_id'),
                $request->integer('marketplace_id'),
                $request->date('date')->toDateString(),
                $request->integer('quantity'),
                Money::toKopecks($request->input('unit_price')),
                $expenses,
            );
        } catch (InsufficientStock $e) {
            return back()->withInput()->withErrors(['quantity' => $e->getMessage()], 'sale');
        }

        return back()->with('status', 'Продажа добавлена, себестоимость и показатели пересчитаны.');
    }
}
