<?php

namespace App\Http\Controllers;

use App\Domain\Pricing\CostInputs;
use App\Domain\Pricing\PriceCalculator;
use App\Domain\Pricing\PricingContext;
use App\Domain\Pricing\PricingService;
use App\Models\Marketplace;
use App\Models\PriceChange;
use App\Models\PricingRule;
use App\Models\ProductMarketplace;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PricingController extends Controller
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly PriceCalculator $calculator,
    ) {
    }

    public function index(Request $request): View
    {
        $previewMargin = $request->filled('margin') ? (float) str_replace(',', '.', $request->query('margin')) : null;

        $rows = $this->pricing->contexts()->map(function (PricingContext $ctx) use ($previewMargin) {
            $current = $ctx->currentPrice ? $this->calculator->economics($ctx->inputs(), $ctx->currentPrice) : null;
            $preview = null;

            if ($previewMargin !== null && ! $ctx->hasIndividualRule()) {
                $price = $this->pricing->recommendedPrice($ctx, $previewMargin);
                $preview = $price ? $this->calculator->economics($ctx->inputs(), $price) : false;
            }

            return (object) [
                'ctx' => $ctx,
                'current' => $current,
                'recommended' => $this->pricing->recommendedPrice($ctx),
                'preview' => $preview,
            ];
        });

        return view('pricing.index', [
            'rows' => $rows,
            'marketplaces' => Marketplace::orderBy('name')->get(),
            'previewMargin' => $previewMargin,
            'selected' => array_map('intval', (array) $request->query('listings', [])),
            'history' => PricingService::historyPeriod(),
            'changes' => PriceChange::with(['product', 'marketplace'])->latest('id')->limit(10)->get(),
        ]);
    }

    public function show(ProductMarketplace $listing): View
    {
        $ctx = $this->pricing->context($listing);
        $form = $this->defaults($ctx);

        return view('pricing.show', [
            'ctx' => $ctx,
            'form' => $form,
            'result' => $this->calculate($ctx, $form),
            'changes' => PriceChange::where('product_id', $listing->product_id)
                ->where('marketplace_id', $listing->marketplace_id)
                ->latest('id')->limit(20)->get(),
        ]);
    }

    public function preview(Request $request, ProductMarketplace $listing): Response
    {
        $ctx = $this->pricing->context($listing);

        return response()->view('pricing._result', [
            'ctx' => $ctx,
            'result' => $this->calculate($ctx, $this->form($request, $ctx)),
        ]);
    }

    public function apply(Request $request, ProductMarketplace $listing): RedirectResponse
    {
        $ctx = $this->pricing->context($listing);
        $result = $this->calculate($ctx, $this->form($request, $ctx));

        if ($result['error']) {
            return back()->withInput()->withErrors(['price' => $result['error']]);
        }

        $change = $this->pricing->applyPrice($listing, $result['scenario']->price, 'manual', $result['scenario']->unit->margin(), $request->input('comment'));

        return back()->with('status', $change
            ? 'Цена '.Money::format($result['scenario']->price).' применена и поставлена в очередь на выгрузку.'
            : 'Цена не изменилась.');
    }

    public function saveRule(Request $request, ProductMarketplace $listing): RedirectResponse
    {
        $ctx = $this->pricing->context($listing);
        $form = $this->form($request, $ctx);
        $result = $this->calculate($ctx, $form);

        if ($result['error']) {
            return back()->withInput()->withErrors(['price' => $result['error']]);
        }

        // Ставку сохраняем, только если её изменили: иначе она продолжит подтягиваться из истории продаж.
        $auto = $this->defaults($this->pricing->context($listing, withRules: false));
        $changed = fn (string $field) => abs($form[$field] - $auto[$field]) > 0.001 ? $form[$field] : null;
        $kopecks = fn (?float $rubles) => $rubles === null ? null : Money::toKopecks($rubles);

        $this->pricing->saveRule($listing, [
            'mode' => $form['mode'],
            'target_margin' => $form['mode'] === PricingRule::MODE_MARGIN ? $form['margin'] : null,
            'fixed_price' => $form['mode'] === PricingRule::MODE_PRICE ? $result['scenario']->price : null,
            'commission_rate' => $changed('commission'),
            'advertising_rate' => $changed('advertising'),
            'logistics_per_unit' => $kopecks($changed('logistics')),
            'other_per_unit' => $kopecks($changed('other')),
            'comment' => $request->input('comment'),
        ]);

        $this->pricing->applyPrice($listing, $result['scenario']->price, 'individual', $result['scenario']->unit->margin(), $request->input('comment'));

        return redirect()->route('pricing.show', $listing)->with('status', 'Индивидуальный расчёт сохранён, цена применена. Массовые изменения этот товар больше не затрагивают.');
    }

    public function deleteRule(ProductMarketplace $listing): RedirectResponse
    {
        $this->pricing->deleteRule($listing);

        return redirect()->route('pricing.show', $listing)->with('status', 'Индивидуальный расчёт удалён, товар считается по настройкам площадки.');
    }

    public function mass(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'margin' => ['required', 'numeric', 'min:-50', 'max:90'],
            'listings' => ['required', 'array', 'min:1'],
            'listings.*' => ['integer', 'exists:product_marketplace,id'],
        ], [
            'margin.required' => 'Укажите маржу для массового изменения.',
            'listings.required' => 'Отметьте товары, к которым применить цену.',
        ]);

        $r = $this->pricing->massApply($data['listings'], (float) $data['margin']);

        return redirect()->route('pricing.index')->with('status', sprintf(
            'Цены обновлены: %d. Пропущено с индивидуальным расчётом: %d. Маржа недостижима: %d.',
            $r['applied'], $r['skipped'], $r['impossible'],
        ));
    }

    public function updateMarketplace(Request $request, Marketplace $marketplace): RedirectResponse
    {
        $data = $request->validate([
            'target_margin' => ['required', 'numeric', 'min:0', 'max:90'],
            'min_margin' => ['required', 'numeric', 'min:-50', 'max:90'],
            'commission_rate' => ['required', 'numeric', 'min:0', 'max:90'],
            'advertising_rate' => ['required', 'numeric', 'min:0', 'max:90'],
            'logistics_per_unit' => ['required', 'numeric', 'min:0'],
            'price_rounding' => ['required', Rule::in([1, 10, 50, 100])],
        ]);

        $data['logistics_per_unit'] = Money::toKopecks($data['logistics_per_unit']);
        $marketplace->update($data);

        return back()->with('status', "Настройки {$marketplace->name} сохранены.");
    }

    /**
     * Значения формы по умолчанию: правило товара, иначе цена по целевой марже.
     */
    private function defaults(PricingContext $ctx): array
    {
        $mode = $ctx->rule?->mode ?? PricingRule::MODE_MARGIN;

        return [
            'mode' => $mode,
            'margin' => $ctx->targetMargin(),
            'price' => ($mode === PricingRule::MODE_PRICE ? $ctx->rule->fixed_price : $ctx->currentPrice) / 100,
            'commission' => $ctx->commission->value,
            'advertising' => $ctx->advertising->value,
            'logistics' => $ctx->logistics->value / 100,
            'other' => $ctx->other->value / 100,
            'unit_cost' => $ctx->unitCost->value / 100,
        ];
    }

    private function form(Request $request, PricingContext $ctx): array
    {
        $defaults = $this->defaults($ctx);
        $num = fn (string $key) => $request->filled($key) ? (float) str_replace([' ', ','], ['', '.'], $request->input($key)) : $defaults[$key];

        return [
            'mode' => $request->input('mode') === PricingRule::MODE_PRICE ? PricingRule::MODE_PRICE : PricingRule::MODE_MARGIN,
            'margin' => $num('margin'),
            'price' => max(0, $num('price')),
            'commission' => min(95, max(0, $num('commission'))),
            'advertising' => min(95, max(0, $num('advertising'))),
            'logistics' => max(0, $num('logistics')),
            'other' => max(0, $num('other')),
            'unit_cost' => max(0, $num('unit_cost')),
        ];
    }

    /**
     * @return array{scenario: ?\App\Domain\Pricing\Scenario, error: ?string, form: array, inputs: CostInputs}
     */
    private function calculate(PricingContext $ctx, array $form): array
    {
        $inputs = new CostInputs(
            Money::toKopecks($form['unit_cost']),
            $form['commission'],
            $form['advertising'],
            Money::toKopecks($form['logistics']),
            Money::toKopecks($form['other']),
        );

        $price = $form['mode'] === PricingRule::MODE_MARGIN
            ? $this->calculator->priceForMargin($inputs, $form['margin'], $ctx->marketplace->price_rounding)
            : Money::toKopecks($form['price']);

        $error = match (true) {
            $price === null => sprintf('Маржа %s%% недостижима: комиссия и реклама уже забирают %s%% цены.',
                $form['margin'], $inputs->percentOfPrice()),
            $price <= 0 => 'Укажите цену больше нуля.',
            default => null,
        };

        return [
            'scenario' => $error ? null : $this->pricing->scenario($ctx, $price, $inputs),
            'error' => $error,
            'form' => $form,
            'inputs' => $inputs,
        ];
    }
}
