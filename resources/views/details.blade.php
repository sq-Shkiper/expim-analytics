@extends('layouts.app')

@section('title', 'Детализация')

@php
    $metricLabels = ['revenue' => 'Выручка', 'cogs' => 'Себестоимость', 'expenses' => 'Расходы', 'profit' => 'Прибыль'];
    $extra = array_filter(['product' => $productId, 'marketplace' => $marketplaceId, 'metric' => $metric]);
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Детализация{{ isset($metricLabels[$metric]) ? ': '.mb_strtolower($metricLabels[$metric]) : '' }}</h1>
            <p class="muted">Из каких операций сложились показатели сводки · {{ $period->label() }}</p>
        </div>
        @include('partials.period', ['extra' => $extra])
    </div>

    <form method="get" class="filters">
        @foreach ($period->query() as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        @if ($metric)
            <input type="hidden" name="metric" value="{{ $metric }}">
        @endif
        <select name="product" onchange="this.form.submit()">
            <option value="">Все товары</option>
            @foreach ($products as $product)
                <option value="{{ $product->id }}" @selected($productId === $product->id)>{{ $product->name }}</option>
            @endforeach
        </select>
        <select name="marketplace" onchange="this.form.submit()">
            <option value="">Все площадки</option>
            @foreach ($marketplaces as $marketplace)
                <option value="{{ $marketplace->id }}" @selected($marketplaceId === $marketplace->id)>{{ $marketplace->name }}</option>
            @endforeach
        </select>
        @if ($productId || $marketplaceId)
            <a href="{{ route('details', $period->query() + array_filter(['metric' => $metric])) }}" class="muted">сбросить</a>
        @endif
    </form>

    <section class="formula card">
        <div @class(['formula__item', 'hl' => $metric === 'revenue'])><span>Выручка</span><b>@rub($total->revenue)</b></div>
        <div class="formula__op">−</div>
        <div @class(['formula__item', 'hl' => $metric === 'cogs'])><span>Себестоимость FIFO</span><b>@rub($total->cogs)</b></div>
        <div class="formula__op">−</div>
        <div @class(['formula__item', 'hl' => $metric === 'expenses'])><span>Расходы</span><b>@rub($total->expenses())</b></div>
        <div class="formula__op">=</div>
        <div @class(['formula__item', 'hl' => in_array($metric, ['profit', null], true)])><span>Прибыль</span><b @class(['neg' => $total->profit() < 0])>@rub($total->profit())</b></div>
        <div class="formula__item"><span>Маржинальность</span><b>@pct($total->margin())</b></div>
    </section>

    <section class="card">
        <h2>Продажи за период</h2>
        @if ($sales->isEmpty())
            <p class="muted">Продаж нет.</p>
        @else
            <table class="table table--detail">
                <thead>
                <tr>
                    <th>Дата</th><th>Товар</th><th>Площадка</th>
                    <th @class(['num', 'hl' => $metric === 'revenue'])>Выручка</th>
                    <th @class(['hl' => $metric === 'cogs'])>Себестоимость по партиям</th>
                    <th @class(['hl' => $metric === 'expenses'])>Расходы</th>
                    <th @class(['num', 'hl' => $metric === 'profit'])>Прибыль</th>
                    <th class="num">Маржа</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($sales as $sale)
                    @php
                        $cogs = $sale->allocations->sum('total_cost');
                        $exp = $sale->expenses->sum('amount');
                        $profit = $sale->revenue() - $cogs - $exp;
                    @endphp
                    <tr>
                        <td class="nowrap">{{ $sale->sold_at->format('d.m.Y') }}</td>
                        <td>{{ $sale->product->name }}</td>
                        <td>{{ $sale->marketplace->name }}@if ($sale->source !== 'manual') <span class="tag">API</span>@endif</td>
                        <td class="num">
                            <b>@rub($sale->revenue())</b>
                            <div class="sub">{{ $sale->quantity }} × @rub($sale->unit_price)</div>
                        </td>
                        <td>
                            <b>@rub($cogs)</b>
                            @foreach ($sale->allocations as $a)
                                <div @class(['sub', 'neg' => $a->isShortage()])>
                                    @if ($a->isShortage())
                                        {{ $a->quantity }} шт. - нет партии на складе
                                    @else
                                        {{ $a->quantity }} × @rub($a->unit_cost) · партия от {{ $a->purchase->received_at->format('d.m') }}
                                    @endif
                                </div>
                            @endforeach
                        </td>
                        <td>
                            <b>@rub($exp)</b>
                            @foreach ($sale->expenses as $e)
                                <div class="sub">{{ $e->type->label() }}: @rub($e->amount)</div>
                            @endforeach
                        </td>
                        <td @class(['num strong', 'neg' => $profit < 0])>@rub($profit)</td>
                        <td class="num">@pct($sale->revenue() ? $profit / $sale->revenue() * 100 : null)</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    @if ($looseExpenses->isNotEmpty())
        <section class="card">
            <h2>Расходы без продажи в этом периоде</h2>
            <p class="muted small">Начислены в периоде, но относятся к продаже за другой период или к товару в целом (хранение, штрафы).</p>
            <table class="table">
                <thead><tr><th>Дата</th><th>Товар</th><th>Площадка</th><th>Статья</th><th class="num">Сумма</th><th>Продажа</th></tr></thead>
                <tbody>
                @foreach ($looseExpenses as $e)
                    <tr>
                        <td>{{ $e->incurred_at->format('d.m.Y') }}</td>
                        <td>{{ $e->product->name }}</td>
                        <td>{{ $e->marketplace->name }}</td>
                        <td>{{ $e->type->label() }}</td>
                        <td class="num">@rub($e->amount)</td>
                        <td>{{ $e->sale ? 'от '.$e->sale->sold_at->format('d.m.Y') : '-' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif
@endsection
