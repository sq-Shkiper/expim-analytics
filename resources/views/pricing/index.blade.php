@extends('layouts.app')

@section('title', 'Расчёт цен')

@section('content')
    <div class="page-head">
        <div>
            <h1>Расчёт цен</h1>
            <p class="muted">
                Себестоимость - следующая партия по FIFO, ставки - из фактических продаж за {{ $history->from->format('d.m') }}-{{ $history->to->format('d.m.Y') }}.
                Откройте товар, чтобы посчитать свою цену или маржу.
            </p>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert--warn">{{ $errors->first() }}</div>
    @endif

    <form method="post" action="{{ route('pricing.mass') }}" id="mass-form">
        @csrf
        <div class="card mass">
            <div>
                <h2>Массовое изменение цен</h2>
                <p class="muted small">Отметьте товары, задайте маржу и нажмите «Рассчитать», чтобы увидеть новые цены. Товары с индивидуальным расчётом меняются только в своей карточке.</p>
            </div>
            <label class="inline">Маржа, %
                <input type="number" name="margin" step="0.5" value="{{ $previewMargin }}" placeholder="например 30">
            </label>
            <button class="btn btn--ghost" type="button" id="mass-preview" data-url="{{ route('pricing.index') }}">Рассчитать</button>
            <button class="btn" type="submit">Применить к выбранным</button>
            @if ($previewMargin !== null)
                <a href="{{ route('pricing.index') }}" class="muted">сбросить</a>
            @endif
        </div>

        <div class="card">
        <table class="table">
            <thead>
            <tr>
                <th class="check"><input type="checkbox" id="pick-all" title="Выбрать все"></th>
                <th>Товар</th>
                <th>Площадка</th>
                <th class="num">Остаток</th>
                <th class="num" title="Себестоимость следующей единицы по FIFO">Себест.</th>
                <th class="num">Текущая цена</th>
                <th class="num">Маржа сейчас</th>
                <th class="num">Целевая маржа</th>
                <th class="num">Цена по целевой</th>
                @if ($previewMargin !== null)
                    <th class="num hl">Цена при {{ rtrim(rtrim(number_format($previewMargin, 2, ',', ''), '0'), ',') }}%</th>
                    <th class="num hl">Изменение</th>
                @endif
                <th></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($rows as $row)
                @php($ctx = $row->ctx)
                <tr>
                    <td class="check">
                        <input type="checkbox" class="pick" name="listings[]" value="{{ $ctx->listing->id }}"
                               @checked(in_array($ctx->listing->id, $selected, true))
                               @disabled($ctx->hasIndividualRule())
                               @if ($ctx->hasIndividualRule()) title="Индивидуальный расчёт - цена меняется в карточке товара" @endif>
                    </td>
                    <td>
                        {{ $ctx->listing->product->name }}
                        @if ($ctx->hasIndividualRule())<span class="tag tag--rule">индивидуальный расчёт</span>@endif
                    </td>
                    <td>{{ $ctx->marketplace->name }}</td>
                    <td class="num">{{ $ctx->stockQuantity() }}</td>
                    <td class="num">@rub((int) $ctx->unitCost->value)</td>
                    <td class="num">
                        @rub($ctx->currentPrice)
                        @if ($ctx->currentPrice && $ctx->listing->price === null)<div class="sub muted">последняя продажа</div>@endif
                    </td>
                    <td @class(['num', 'neg' => $row->current && $row->current->margin() < $ctx->marketplace->min_margin])>
                        @pct($row->current?->margin())
                    </td>
                    <td class="num">@pct($ctx->targetMargin())</td>
                    <td class="num strong">@rub($row->recommended)</td>
                    @if ($previewMargin !== null)
                        @if ($row->preview === null)
                            <td class="num muted" colspan="2">не меняется</td>
                        @elseif ($row->preview === false)
                            <td class="num neg" colspan="2">недостижима</td>
                        @else
                            <td class="num strong hl">@rub($row->preview->price)</td>
                            <td class="num">
                                @if ($ctx->currentPrice)
                                    @php($d = $row->preview->price - $ctx->currentPrice)
                                    <span @class(['pos' => $d > 0, 'neg' => $d < 0])>{{ $d > 0 ? '+' : '' }}@rub($d)</span>
                                @endif
                            </td>
                        @endif
                    @endif
                    <td class="num"><a href="{{ route('pricing.show', $ctx->listing) }}">расчёт →</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </form>

    <script>
        (() => {
            const all = document.getElementById('pick-all');
            const picks = [...document.querySelectorAll('.pick:not(:disabled)')];
            const sync = () => {
                const checked = picks.filter(c => c.checked).length;
                all.checked = checked > 0 && checked === picks.length;
                all.indeterminate = checked > 0 && checked < picks.length;
            };
            all.addEventListener('change', () => { picks.forEach(c => c.checked = all.checked); sync(); });
            picks.forEach(c => c.addEventListener('change', sync));
            sync();

            const preview = document.getElementById('mass-preview');
            preview.addEventListener('click', () => {
                const params = new URLSearchParams();
                params.set('margin', document.querySelector('#mass-form [name=margin]').value);
                picks.filter(c => c.checked).forEach(c => params.append('listings[]', c.value));
                location.href = preview.dataset.url + '?' + params;
            });
        })();
    </script>

    <section class="card">
        <h2>Настройки площадок</h2>
        <p class="muted small">Действуют для товаров без индивидуального расчёта. Ставки отсюда берутся, только если у товара ещё нет продаж на площадке.</p>
        @foreach ($marketplaces as $mp)
            <form method="post" action="{{ route('pricing.marketplace', $mp) }}" class="form mp-settings">
                @csrf
                <b>{{ $mp->name }}</b>
                <div class="form__row">
                    <label>Целевая маржа, %<input type="number" step="0.5" name="target_margin" value="{{ $mp->target_margin }}"></label>
                    <label>Минимальная, %<input type="number" step="0.5" name="min_margin" value="{{ $mp->min_margin }}"></label>
                    <label>Комиссия, %<input type="number" step="0.1" name="commission_rate" value="{{ $mp->commission_rate }}"></label>
                    <label>Реклама, %<input type="number" step="0.1" name="advertising_rate" value="{{ $mp->advertising_rate }}"></label>
                    <label>Логистика, ₽<input type="number" step="1" name="logistics_per_unit" value="{{ $mp->logistics_per_unit / 100 }}"></label>
                    <label>Округление
                        <select name="price_rounding">
                            @foreach ([1, 10, 50, 100] as $r)
                                <option value="{{ $r }}" @selected($mp->price_rounding === $r)>до {{ $r }} ₽</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="btn btn--ghost" type="submit">Сохранить</button>
                </div>
            </form>
        @endforeach
    </section>

    <section class="card">
        <h2>Последние изменения цен</h2>
        @include('pricing._changes', ['changes' => $changes, 'withProduct' => true])
    </section>
@endsection
