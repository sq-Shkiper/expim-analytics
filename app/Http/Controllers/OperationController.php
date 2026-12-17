<?php

namespace App\Http\Controllers;

use App\Domain\Operations\InvalidOperation;
use App\Domain\Operations\OperationService;
use App\Domain\Reports\Period;
use App\Enums\ExpenseType;
use App\Http\Requests\StorePurchaseRequest;
use App\Http\Requests\StoreReturnRequest;
use App\Http\Requests\StoreSaleRequest;
use App\Models\Marketplace;
use App\Models\OperationChange;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OperationController extends Controller
{
    public function __construct(private readonly OperationService $service)
    {
    }

    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);
        $inPeriod = fn (string $column) => fn ($q) => $q
            ->where($column, '>=', $period->fromDate())
            ->where($column, '<', $period->untilDate());

        return view('operations', [
            'period' => $period,
            'products' => Product::orderBy('name')->get(),
            'marketplaces' => Marketplace::orderBy('name')->get(),
            'expenseTypes' => ExpenseType::cases(),
            'purchases' => Purchase::with('product')
                ->withSum('allocations as sold', 'quantity')
                ->withSum(['restorations as restored'], 'quantity')
                ->tap($inPeriod('received_at'))
                ->orderByDesc('received_at')->orderByDesc('id')
                ->get(),
            'sales' => Sale::with(['product', 'marketplace'])
                ->withSum('allocations as cogs', 'total_cost')
                ->withSum(['expenses as expenses_total' => fn ($q) => $q->whereNull('return_id')], 'amount')
                ->withSum('returns as returned', 'quantity')
                ->tap($inPeriod('sold_at'))
                ->orderByDesc('sold_at')->orderByDesc('id')
                ->get(),
            'returns' => SaleReturn::with(['product', 'marketplace', 'sale'])
                ->tap($inPeriod('returned_at'))
                ->orderByDesc('returned_at')->orderByDesc('id')
                ->get(),
            'returnableSales' => $this->returnableSales(),
            'changes' => OperationChange::with('product')->latest('id')->limit(20)->get(),
        ]);
    }

    public function storePurchase(StorePurchaseRequest $request): RedirectResponse
    {
        $this->service->recordPurchase(
            $request->integer('product_id'),
            $request->date('date')->toDateString(),
            $request->integer('quantity'),
            Money::toKopecks($request->input('unit_cost')),
            $request->input('document'),
        );

        return back()->with('status', 'Поступление добавлено, себестоимость и остатки пересчитаны.');
    }

    public function storeSale(StoreSaleRequest $request): RedirectResponse
    {
        return $this->attempt('sale', fn () => $this->service->recordSale(
            $request->integer('product_id'),
            $request->integer('marketplace_id'),
            $request->date('date')->toDateString(),
            $request->integer('quantity'),
            Money::toKopecks($request->input('unit_price')),
            $this->expenses($request),
        ), 'Продажа добавлена, себестоимость и показатели пересчитаны.');
    }

    public function storeReturn(StoreReturnRequest $request): RedirectResponse
    {
        return $this->attempt('return', fn () => $this->service->recordReturn(
            Sale::findOrFail($request->integer('sale_id')),
            $request->date('date')->toDateString(),
            $request->integer('quantity'),
            $request->restocked(),
            $request->reasonText(),
            Money::toKopecks($request->input('logistics')),
        ), 'Возврат оформлен: выручка уменьшена, остатки и себестоимость пересчитаны.');
    }

    public function edit(string $entity, int $id): View
    {
        $model = $this->find($entity, $id);

        return view('operations-edit', [
            'entity' => $entity,
            'model' => $model,
            'marketplaces' => Marketplace::orderBy('name')->get(),
            'expenseTypes' => ExpenseType::cases(),
            'changes' => OperationChange::where('entity', $entity)->where('entity_id', $id)->latest('id')->get(),
        ]);
    }

    public function update(Request $request, string $entity, int $id): RedirectResponse
    {
        $model = $this->find($entity, $id);
        $reason = $request->validate(['change_reason' => ['required', 'string', 'min:3', 'max:255']], [], ['change_reason' => 'причина изменения'])['change_reason'];

        return $this->attempt('edit', match ($entity) {
            'purchase' => function () use ($request, $model, $reason) {
                $d = (new StorePurchaseRequest())->rules();
                unset($d['product_id']);
                $request->validate($d);
                $this->service->updatePurchase($model, $request->date('date')->toDateString(), $request->integer('quantity'),
                    Money::toKopecks($request->input('unit_cost')), $request->input('document'), $reason);
            },
            'sale' => function () use ($request, $model, $reason) {
                $d = (new StoreSaleRequest())->rules();
                unset($d['product_id']);
                $request->validate($d);
                $this->service->updateSale($model, $request->integer('marketplace_id'), $request->date('date')->toDateString(),
                    $request->integer('quantity'), Money::toKopecks($request->input('unit_price')), $this->expenses($request), $reason);
            },
            'return' => function () use ($request, $model, $reason) {
                $form = StoreReturnRequest::createFrom($request);
                $d = $form->rules();
                unset($d['sale_id']);
                $request->validate($d);
                $this->service->updateReturn($model, $request->date('date')->toDateString(), $request->integer('quantity'),
                    $form->restocked(), $form->reasonText(), Money::toKopecks($request->input('logistics')), $reason);
            },
        }, 'Изменения сохранены и записаны в журнал, показатели пересчитаны.', route('operations', ['period' => 'all']));
    }

    public function destroy(Request $request, string $entity, int $id): RedirectResponse
    {
        $model = $this->find($entity, $id);
        $reason = $request->validate(['delete_reason' => ['required', 'string', 'min:3', 'max:255']], [], ['delete_reason' => 'причина удаления'])['delete_reason'];

        return $this->attempt('delete', fn () => match ($entity) {
            'purchase' => $this->service->deletePurchase($model, $reason),
            'sale' => $this->service->deleteSale($model, $reason),
            'return' => $this->service->deleteReturn($model, $reason),
        }, 'Операция удалена, запись в журнале сохранена, показатели пересчитаны.', route('operations', ['period' => 'all']));
    }

    private function attempt(string $bag, Closure $action, string $success, ?string $redirect = null): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidOperation $e) {
            return back()->withInput()->withErrors(['operation' => $e->getMessage()], $bag);
        }

        return ($redirect ? redirect($redirect) : back())->with('status', $success);
    }

    private function find(string $entity, int $id): Purchase|Sale|SaleReturn
    {
        return match ($entity) {
            'purchase' => Purchase::with('product')->findOrFail($id),
            'sale' => Sale::with(['product', 'marketplace', 'expenses'])->findOrFail($id),
            'return' => SaleReturn::with(['product', 'marketplace', 'sale', 'expenses'])->findOrFail($id),
            default => abort(404),
        };
    }

    private function expenses(Request $request): array
    {
        return collect(ExpenseType::cases())
            ->mapWithKeys(fn (ExpenseType $t) => [$t->value => Money::toKopecks($request->input("expenses.{$t->value}"))])
            ->all();
    }

    private function returnableSales()
    {
        return Sale::with(['product', 'marketplace'])
            ->withSum('returns as returned', 'quantity')
            ->orderByDesc('sold_at')->orderByDesc('id')
            ->limit(200)
            ->get()
            ->filter(fn (Sale $s) => $s->quantity > (int) $s->returned);
    }
}
