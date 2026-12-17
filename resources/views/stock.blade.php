@extends('layouts.app')

@section('title', 'Остатки')

@section('content')
    <div class="page-head">
        <div>
            <h1>Остатки</h1>
            <p class="muted">{{ $totalQuantity }} шт. на сумму <b>@rub($totalValue)</b> по цене закупки, на {{ $date->format('d.m.Y') }}</p>
        </div>
        <form method="get" class="period__custom">
            <input type="date" name="date" value="{{ $date->toDateString() }}">
            <button class="btn btn--ghost" type="submit">На дату</button>
        </form>
    </div>

    @forelse ($stock as $item)
        <section class="card">
            <h2>{{ $item->product_name }} <span class="muted small">{{ $item->quantity }} шт. · @rub($item->value)</span></h2>
            <table class="table">
                <thead>
                <tr><th>Партия от</th><th class="num">Поступило</th><th class="num">Осталось</th><th class="num">Цена закупки</th><th class="num">Стоимость остатка</th></tr>
                </thead>
                <tbody>
                @foreach ($item->batches as $batch)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($batch->received_at)->format('d.m.Y') }}</td>
                        <td class="num">{{ $batch->received }}</td>
                        <td class="num strong">{{ $batch->remaining }}</td>
                        <td class="num">@rub($batch->unit_cost)</td>
                        <td class="num">@rub($batch->value)</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @empty
        <div class="card empty">На эту дату остатков нет.</div>
    @endforelse
    <p class="muted small">Следующей продажей товар спишется из самой старой партии (FIFO).</p>
@endsection
