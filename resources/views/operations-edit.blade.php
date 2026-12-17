@extends('layouts.app')

@php
    $titles = ['purchase' => 'Поступление', 'sale' => 'Продажа', 'return' => 'Возврат'];
    $date = match ($entity) {
        'purchase' => $model->received_at,
        'sale' => $model->sold_at,
        'return' => $model->returned_at,
    };
    $allErrors = collect([$errors->getBag('default'), $errors->edit, $errors->delete])->flatMap->all();
@endphp

@section('title', 'Изменение операции')

@section('content')
    <div class="page-head">
        <div>
            <p class="muted small"><a href="{{ route('operations', ['period' => 'all']) }}">← Операции</a></p>
            <h1>{{ $titles[$entity] }} · {{ $model->product->name }} · {{ $date->format('d.m.Y') }}</h1>
            <p class="muted">
                Исправление задним числом: после сохранения себестоимость по FIFO, остатки и отчёты пересчитаются.
                Изменение, после которого какая-то продажа осталась бы без партии, не сохранится.
            </p>
        </div>
    </div>

    @if ($allErrors->isNotEmpty())
        <div class="alert alert--warn">{{ $allErrors->first() }}</div>
    @endif

    <div class="grid-2">
        <form method="post" action="{{ route('operations.update', [$entity, $model->id]) }}" class="card form">
            @csrf
            @method('PUT')
            <h2>Изменить</h2>

            @if ($entity === 'purchase')
                <div class="form__row">
                    <label>Дата <input type="date" name="date" value="{{ old('date', $model->received_at->toDateString()) }}" required></label>
                    <label>Количество <input type="number" name="quantity" min="1" value="{{ old('quantity', $model->quantity) }}" required></label>
                    <label>Цена закупки, ₽ <input type="number" name="unit_cost" min="0.01" step="0.01" value="{{ old('unit_cost', $model->unit_cost / 100) }}" required></label>
                </div>
                <label>Документ <input type="text" name="document" maxlength="128" value="{{ old('document', $model->document) }}"></label>
            @elseif ($entity === 'sale')
                @php($exp = $model->expenses->whereNull('return_id')->keyBy(fn ($e) => $e->type->value))
                <div class="form__row">
                    <label>Площадка
                        <select name="marketplace_id">
                            @foreach ($marketplaces as $mp)
                                <option value="{{ $mp->id }}" @selected(old('marketplace_id', $model->marketplace_id) == $mp->id)>{{ $mp->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Дата <input type="date" name="date" value="{{ old('date', $model->sold_at->toDateString()) }}" required></label>
                </div>
                <div class="form__row">
                    <label>Количество <input type="number" name="quantity" min="1" value="{{ old('quantity', $model->quantity) }}" required></label>
                    <label>Цена за ед., ₽ <input type="number" name="unit_price" min="0.01" step="0.01" value="{{ old('unit_price', $model->unit_price / 100) }}" required></label>
                </div>
                <div class="form__row">
                    @foreach ($expenseTypes as $type)
                        <label>{{ $type->label() }}, ₽
                            <input type="number" name="expenses[{{ $type->value }}]" min="0" step="0.01"
                                   value="{{ old('expenses.'.$type->value, isset($exp[$type->value]) ? $exp[$type->value]->amount / 100 : '') }}" placeholder="0">
                        </label>
                    @endforeach
                </div>
            @else
                @php($condition = $model->restocked ? 'restock' : (str_starts_with((string) $model->reason, 'Утерян') ? 'lost' : 'defect'))
                <p class="muted small" style="margin:0">
                    Продажа от {{ $model->sale->sold_at->format('d.m.Y') }}, {{ $model->marketplace->name }}: {{ $model->sale->quantity }} × @rub($model->sale->unit_price)
                </p>
                <div class="form__row">
                    <label>Дата <input type="date" name="date" value="{{ old('date', $model->returned_at->toDateString()) }}" required></label>
                    <label>Количество <input type="number" name="quantity" min="1" value="{{ old('quantity', $model->quantity) }}" required></label>
                    <label>Состояние
                        <select name="condition">
                            @foreach (\App\Http\Requests\StoreReturnRequest::CONDITIONS as $key => $label)
                                <option value="{{ $key }}" @selected(old('condition', $condition) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Обратная логистика, ₽
                        <input type="number" name="logistics" min="0" step="0.01" value="{{ old('logistics', $model->expenses->sum('amount') / 100 ?: '') }}" placeholder="0">
                    </label>
                </div>
                <label>Причина возврата <input type="text" name="reason" maxlength="200" value="{{ old('reason', $model->reason) }}"></label>
            @endif

            <label><span>Причина изменения <span class="neg">*</span></span>
                <input type="text" name="change_reason" maxlength="255" value="{{ old('change_reason') }}" required
                       placeholder="например: площадка пересчитала комиссию, ошибка в накладной">
            </label>
            <button class="btn" type="submit">Сохранить изменения</button>
        </form>

        <div>
            <form method="post" action="{{ route('operations.destroy', [$entity, $model->id]) }}" class="card form">
                @csrf
                @method('DELETE')
                <h2>Удалить</h2>
                <p class="muted small" style="margin:0">
                    @if ($entity === 'sale')
                        Вместе с продажей удалятся её расходы и возвраты.
                    @elseif ($entity === 'purchase')
                        Партию, которая уже ушла в продажи, удалить нельзя - сначала исправьте продажи.
                    @else
                        Если товар уже снова продан, удалить возврат нельзя.
                    @endif
                    Удалённая операция остаётся в журнале изменений.
                </p>
                <label><span>Причина удаления <span class="neg">*</span></span>
                    <input type="text" name="delete_reason" maxlength="255" required placeholder="например: внесено дважды">
                </label>
                <button class="btn btn--danger" type="submit">Удалить</button>
            </form>

            <section class="card">
                <h2>История изменений</h2>
                @include('partials.changes-log', ['changes' => $changes, 'withEntity' => false])
            </section>
        </div>
    </div>
@endsection
