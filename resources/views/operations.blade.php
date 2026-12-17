@extends('layouts.app')

@section('title', 'Операции')

@section('content')
    <div class="page-head">
        <div>
            <h1>Операции</h1>
            <p class="muted">Поступления и продажи · {{ $period->label() }}</p>
        </div>
        @include('partials.period')
    </div>

    <div class="grid-2">
        <form method="post" action="{{ route('purchases.store') }}" class="card form">
            @csrf
            <h2>Новое поступление</h2>
            @if ($errors->purchase->any())
                <div class="alert alert--warn">{{ $errors->purchase->first() }}</div>
            @endif
            <div class="form__row">
                <label>Товар
                    <select name="product_id" required>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected(old('product_id') == $product->id)>{{ $product->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Дата <input type="date" name="date" value="{{ old('date', now()->toDateString()) }}" required></label>
            </div>
            <div class="form__row">
                <label>Количество <input type="number" name="quantity" min="1" value="{{ old('quantity', 1) }}" required></label>
                <label>Цена закупки, ₽ <input type="number" name="unit_cost" min="0.01" step="0.01" value="{{ old('unit_cost') }}" required></label>
            </div>
            <label>Документ <input type="text" name="document" maxlength="128" value="{{ old('document') }}" placeholder="необязательно"></label>
            <button class="btn" type="submit">Добавить поступление</button>
        </form>

        <form method="post" action="{{ route('sales.store') }}" class="card form">
            @csrf
            <h2>Новая продажа</h2>
            @if ($errors->sale->any())
                <div class="alert alert--warn">{{ $errors->sale->first() }}</div>
            @endif
            <div class="form__row">
                <label>Товар
                    <select name="product_id" required>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected(old('product_id') == $product->id)>{{ $product->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Площадка
                    <select name="marketplace_id" required>
                        @foreach ($marketplaces as $marketplace)
                            <option value="{{ $marketplace->id }}" @selected(old('marketplace_id') == $marketplace->id)>{{ $marketplace->name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="form__row">
                <label>Дата <input type="date" name="date" value="{{ old('date', now()->toDateString()) }}" required></label>
                <label>Количество <input type="number" name="quantity" min="1" value="{{ old('quantity', 1) }}" required></label>
                <label>Цена за ед., ₽ <input type="number" name="unit_price" min="0.01" step="0.01" value="{{ old('unit_price') }}" required></label>
            </div>
            <div class="form__row">
                @foreach ($expenseTypes as $type)
                    <label>{{ $type->label() }}, ₽ <input type="number" name="expenses[{{ $type->value }}]" min="0" step="0.01" value="{{ old('expenses.'.$type->value) }}" placeholder="0"></label>
                @endforeach
            </div>
            <button class="btn" type="submit">Добавить продажу</button>
        </form>
    </div>

    <div class="grid-2">
        <section class="card">
            <h2>Поступления</h2>
            <table class="table">
                <thead><tr><th>Дата</th><th>Товар</th><th class="num">Кол-во</th><th class="num">Цена</th><th class="num">Сумма</th><th class="num">Осталось</th></tr></thead>
                <tbody>
                @forelse ($purchases as $p)
                    <tr>
                        <td>{{ $p->received_at->format('d.m.Y') }}</td>
                        <td>{{ $p->product->name }}</td>
                        <td class="num">{{ $p->quantity }}</td>
                        <td class="num">@rub($p->unit_cost)</td>
                        <td class="num">@rub($p->quantity * $p->unit_cost)</td>
                        <td class="num">{{ $p->quantity - (int) $p->sold }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Поступлений нет.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>

        <section class="card">
            <h2>Продажи</h2>
            <table class="table">
                <thead><tr><th>Дата</th><th>Площадка</th><th>Товар</th><th class="num">Кол-во</th><th class="num">Выручка</th><th class="num">Прибыль</th></tr></thead>
                <tbody>
                @forelse ($sales as $s)
                    @php($profit = $s->revenue() - (int) $s->cogs - (int) $s->expenses_total)
                    <tr>
                        <td>{{ $s->sold_at->format('d.m.Y') }}</td>
                        <td>{{ $s->marketplace->name }}</td>
                        <td>{{ $s->product->name }}</td>
                        <td class="num">{{ $s->quantity }}</td>
                        <td class="num">@rub($s->revenue())</td>
                        <td @class(['num', 'neg' => $profit < 0])>@rub($profit)</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Продаж нет.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    </div>
@endsection
