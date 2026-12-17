@if ($result['error'])
    <div class="card"><div class="alert alert--warn" style="margin:0">{{ $result['error'] }}</div></div>
@else
    @php
        $s = $result['scenario'];
        $u = $s->unit;
        $parts = [
            ['Себестоимость', $u->cost, 'cost'],
            ['Комиссия', $u->commission, 'exp'],
            ['Реклама', $u->advertising, 'exp'],
            ['Логистика', $u->logistics, 'exp'],
            ['Прочее', $u->other, 'exp'],
        ];
        $delta = fn (int $a, int $b) => $a - $b;
    @endphp

    <section @class(['card result-head', 'is-loss' => $s->isLoss(), 'is-low' => ! $s->isLoss() && $s->belowMinimum()])>
        <div>
            <span class="muted">Цена</span>
            <b class="big">@rub($s->price)</b>
        </div>
        <div>
            <span class="muted">Прибыль с 1 шт.</span>
            <b @class(['big', 'neg' => $u->profit() < 0])>@rub($u->profit())</b>
        </div>
        <div>
            <span class="muted">Маржа</span>
            <b @class(['big', 'neg' => $s->belowMinimum()])>@pct($u->margin())</b>
        </div>
        <div class="chips-col">
            @if ($s->targetPrice)
                <button type="button" class="chip" data-set-price="{{ $s->targetPrice / 100 }}">при целевой @pct($ctx->targetMargin()): @rub($s->targetPrice)</button>
            @endif
            @if ($s->minPrice)
                <button type="button" class="chip" data-set-price="{{ $s->minPrice / 100 }}">минимальная (@pct($s->minMargin)): @rub($s->minPrice)</button>
            @endif
            @if ($ctx->currentPrice)
                <button type="button" class="chip" data-set-price="{{ $ctx->currentPrice / 100 }}">текущая: @rub($ctx->currentPrice)</button>
            @endif
        </div>
    </section>

    @if ($s->isLoss())
        <div class="alert alert--warn">При этой цене каждая продажа убыточна.</div>
    @elseif ($s->belowMinimum())
        <div class="alert alert--warn">Маржа ниже минимальной для {{ $ctx->marketplace->name }} (@pct($s->minMargin)).</div>
    @endif

    <section class="card">
        <h2>Из чего складывается цена</h2>
        <div class="stack">
            @foreach ($parts as [$label, $value, $kind])
                @if ($value > 0)
                    <span class="stack__part stack__part--{{ $kind }}" style="flex: {{ $value }}" title="{{ $label }}"></span>
                @endif
            @endforeach
            @if ($u->profit() > 0)
                <span class="stack__part stack__part--profit" style="flex: {{ $u->profit() }}" title="Прибыль"></span>
            @endif
        </div>
        <table class="table">
            <tbody>
            @foreach ($parts as [$label, $value, $kind])
                <tr>
                    <td><span class="dot dot--{{ $kind }}"></span>{{ $label }}</td>
                    <td class="num">@rub($value)</td>
                    <td class="num muted">@pct($s->price ? $value / $s->price * 100 : null)</td>
                </tr>
            @endforeach
            <tr>
                <td class="strong"><span class="dot dot--profit"></span>Прибыль</td>
                <td @class(['num strong', 'neg' => $u->profit() < 0])>@rub($u->profit())</td>
                <td class="num strong">@pct($u->margin())</td>
            </tr>
            </tbody>
        </table>
    </section>

    <section class="card">
        <h2>Если продать весь остаток по этой цене</h2>
        @if (empty($s->stock))
            <p class="muted">Остатка на складе нет.</p>
        @else
            <table class="table">
                <thead>
                <tr><th>Партия</th><th class="num">Шт.</th><th class="num">Себест.</th><th class="num">Прибыль с шт.</th><th class="num">Маржа</th><th class="num">Прибыль</th></tr>
                </thead>
                <tbody>
                @foreach ($s->stock as $row)
                    <tr>
                        <td>от {{ \Carbon\Carbon::parse($row['batch']->received_at)->format('d.m.Y') }}</td>
                        <td class="num">{{ $row['batch']->remaining }}</td>
                        <td class="num">@rub($row['batch']->unit_cost)</td>
                        <td @class(['num', 'neg' => $row['economics']->profit() < 0])>@rub($row['economics']->profit())</td>
                        <td class="num">@pct($row['economics']->margin())</td>
                        <td @class(['num strong', 'neg' => $row['economics']->profit() < 0])>@rub($row['batch']->remaining * $row['economics']->profit())</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td>Итого, выручка @rub($s->stockRevenue())</td>
                    <td class="num">{{ $ctx->stockQuantity() }}</td>
                    <td></td><td></td>
                    <td class="num">@pct($s->stockMargin())</td>
                    <td @class(['num strong', 'neg' => $s->stockProfit() < 0])>@rub($s->stockProfit())</td>
                </tr>
                </tbody>
            </table>
            <p class="muted small">Партии списываются по FIFO: сначала старые, у каждой своя себестоимость, поэтому маржа по партиям разная.</p>
        @endif
    </section>

    <section class="card">
        <h2>Продажи за {{ $ctx->historyPeriod->from->format('d.m') }}-{{ $ctx->historyPeriod->to->format('d.m.Y') }}: факт и по новой цене</h2>
        @if ($s->actual->units === 0)
            <p class="muted">Продаж товара на этой площадке за период не было.</p>
        @else
            <table class="table">
                <thead><tr><th></th><th class="num">Факт</th><th class="num">По новой цене</th><th class="num">Разница</th></tr></thead>
                <tbody>
                @foreach ([['Выручка', 'revenue'], ['Себестоимость FIFO', 'cogs']] as [$label, $field])
                    <tr>
                        <td>{{ $label }}</td>
                        <td class="num">@rub($s->actual->{$field})</td>
                        <td class="num">@rub($s->whatIf->{$field})</td>
                        <td class="num">@rub($delta($s->whatIf->{$field}, $s->actual->{$field}))</td>
                    </tr>
                @endforeach
                <tr>
                    <td>Расходы площадки</td>
                    <td class="num">@rub($s->actual->expenses())</td>
                    <td class="num">@rub($s->whatIf->expenses())</td>
                    <td class="num">@rub($delta($s->whatIf->expenses(), $s->actual->expenses()))</td>
                </tr>
                <tr class="total">
                    @php($dp = $delta($s->whatIf->profit(), $s->actual->profit()))
                    <td>Прибыль</td>
                    <td class="num">@rub($s->actual->profit())</td>
                    <td class="num strong">@rub($s->whatIf->profit())</td>
                    <td @class(['num strong', 'pos' => $dp > 0, 'neg' => $dp < 0])>{{ $dp > 0 ? '+' : '' }}@rub($dp)</td>
                </tr>
                <tr>
                    <td>Маржа</td>
                    <td class="num">@pct($s->actual->margin())</td>
                    <td class="num">@pct($s->whatIf->margin())</td>
                    <td></td>
                </tr>
                </tbody>
            </table>
            <p class="muted small">При том же количестве продаж ({{ $s->actual->units }} шт.). Как изменится спрос от цены, прототип не прогнозирует.</p>
        @endif
    </section>
@endif
