@extends('layouts.app')

@section('title', 'Сводка')

@section('content')
    @php($q = $period->query())

    <div class="page-head">
        <div>
            <h1>Сводка</h1>
            <p class="muted">{{ $period->label() }} · продано {{ $total->units }} шт.{{ $total->returned_units ? ', возвращено '.$total->returned_units.' шт.' : '' }}</p>
        </div>
        @include('partials.period')
    </div>

    @if ($total->shortage_units > 0)
        <div class="alert alert--warn">
            {{ $total->shortage_units }} шт. продано без поступления на складе: себестоимость по ним не определена и прибыль завышена.
            <a href="{{ route('details', $q) }}">Найти продажи</a>
        </div>
    @endif

    <section class="kpis">
        <a class="kpi" href="{{ route('details', $q + ['metric' => 'revenue']) }}">
            <span class="kpi__label">Выручка</span>
            <span class="kpi__value">@rub($total->revenue)</span>
            @if ($total->returns_amount)
                <span class="kpi__hint">возвраты −@rub($total->returns_amount) · {{ $total->returned_units }} шт.</span>
            @endif
        </a>
        <a class="kpi" href="{{ route('details', $q + ['metric' => 'cogs']) }}">
            <span class="kpi__label">Себестоимость (FIFO)</span>
            <span class="kpi__value">@rub($total->cogs)</span>
        </a>
        <a class="kpi" href="{{ route('details', $q + ['metric' => 'expenses']) }}">
            <span class="kpi__label">Расходы маркетплейсов</span>
            <span class="kpi__value">@rub($total->expenses())</span>
        </a>
        <a class="kpi kpi--accent" href="{{ route('details', $q + ['metric' => 'profit']) }}">
            <span class="kpi__label">Прибыль</span>
            <span @class(['kpi__value', 'neg' => $total->profit() < 0])>@rub($total->profit())</span>
            <span class="kpi__hint">маржинальность @pct($total->margin())</span>
        </a>
        <a class="kpi" href="{{ route('stock') }}">
            <span class="kpi__label">Деньги в остатках</span>
            <span class="kpi__value">@rub($stock->sum('value'))</span>
            <span class="kpi__hint">{{ $stock->sum('quantity') }} шт. на {{ $stockDate->format('d.m.Y') }}</span>
        </a>
    </section>

    @if ($rows->isEmpty())
        <div class="card empty">За период нет продаж и расходов.</div>
    @else
        <div class="grid-2">
            <section class="card">
                <h2>Какие товары приносят прибыль</h2>
                @include('partials.profit-table', ['items' => $byProduct, 'nameField' => 'product_name', 'link' => fn ($r) => ['product' => $r->product_id]])
            </section>

            <section class="card">
                <h2>Площадки</h2>
                @include('partials.profit-table', ['items' => $byMarketplace, 'nameField' => 'marketplace_name', 'link' => fn ($r) => ['marketplace' => $r->marketplace_id]])
            </section>
        </div>

        <div class="grid-2">
            <section class="card">
                <h2>Где самые высокие расходы</h2>
                <table class="table">
                    <thead>
                    <tr>
                        <th>Площадка</th>
                        @foreach ($expenseTypes as $type)
                            <th class="num">{{ $type->label() }}</th>
                        @endforeach
                        <th class="num">Всего</th>
                        <th class="num" title="Доля расходов в выручке площадки">% выручки</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($byMarketplace as $row)
                        <tr>
                            <td>{{ $row->marketplace_name }}</td>
                            @foreach ($expenseTypes as $type)
                                @php($v = $row->{$type->value})
                                <td class="num">
                                    <span class="heat" style="--h: {{ $maxExpense ? round($v / $maxExpense, 2) : 0 }}">@rub($v)</span>
                                </td>
                            @endforeach
                            <td class="num strong">
                                <a href="{{ route('details', $q + ['marketplace' => $row->marketplace_id, 'metric' => 'expenses']) }}">@rub($row->expenses())</a>
                            </td>
                            <td class="num">@pct($row->revenue ? $row->expenses() / $row->revenue * 100 : null)</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </section>

            <section class="card">
                <h2>Деньги в остатках <span class="muted small">на {{ $stockDate->format('d.m.Y') }}</span></h2>
                @if ($stock->isEmpty())
                    <p class="muted">Остатков нет.</p>
                @else
                    <table class="table">
                        <thead><tr><th>Товар</th><th class="num">Кол-во</th><th class="num">Стоимость</th><th></th></tr></thead>
                        <tbody>
                        @php($maxStock = $stock->max('value'))
                        @foreach ($stock as $item)
                            <tr>
                                <td>{{ $item->product_name }}</td>
                                <td class="num">{{ $item->quantity }}</td>
                                <td class="num">@rub($item->value)</td>
                                <td class="bar-cell"><span class="bar" style="width: {{ $maxStock ? round($item->value / $maxStock * 100) : 0 }}%"></span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <a class="more" href="{{ route('stock') }}">Партии и цены закупки →</a>
                @endif
            </section>
        </div>

        <section class="card">
            <h2>Товар × площадка</h2>
            <table class="table">
                <thead>
                <tr>
                    <th>Товар</th><th>Площадка</th><th class="num">Шт.</th><th class="num">Выручка</th>
                    <th class="num">Себестоимость</th><th class="num">Расходы</th><th class="num">Прибыль</th><th class="num">Маржа</th><th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ $row->product_name }}</td>
                        <td>{{ $row->marketplace_name }}</td>
                        <td class="num">{{ $row->units }}</td>
                        <td class="num">@rub($row->revenue)</td>
                        <td class="num">@rub($row->cogs)</td>
                        <td class="num">@rub($row->expenses())</td>
                        <td @class(['num strong', 'neg' => $row->profit() < 0])>@rub($row->profit())</td>
                        <td class="num">@pct($row->margin())</td>
                        <td class="num"><a href="{{ route('details', $q + ['product' => $row->product_id, 'marketplace' => $row->marketplace_id]) }}">расчёт</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif
@endsection
