@extends('layouts.app')

@section('title', 'Расчёт цены')

@section('content')
    @php($f = old() ? array_merge($form, old()) : $form)

    <div class="page-head">
        <div>
            <p class="muted small"><a href="{{ route('pricing.index') }}">← Расчёт цен</a></p>
            <h1>{{ $ctx->listing->product->name }} · {{ $ctx->marketplace->name }}</h1>
            <p class="muted">
                Остаток {{ $ctx->stockQuantity() }} шт. · текущая цена @rub($ctx->currentPrice)
                @if ($ctx->currentPrice)({{ $ctx->currentPriceSource }})@endif
                @if ($ctx->hasIndividualRule())
                    · <span class="tag tag--rule">индивидуальный расчёт</span>
                @else
                    · по настройкам площадки, целевая маржа @pct($ctx->marketplace->target_margin)
                @endif
            </p>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert--warn">{{ $errors->first() }}</div>
    @endif

    <div class="calc">
        <form method="post" id="calc-form" class="card form" data-preview="{{ route('pricing.preview', $ctx->listing) }}">
            @csrf
            <h2>Параметры расчёта</h2>

            <div class="segmented">
                <label><input type="radio" name="mode" value="margin" @checked($f['mode'] === 'margin')> Цена от маржи</label>
                <label><input type="radio" name="mode" value="price" @checked($f['mode'] === 'price')> Своя цена</label>
            </div>

            <div class="form__row">
                <label data-mode="margin">Маржа, %
                    <input type="number" step="0.5" name="margin" value="{{ $f['margin'] }}">
                </label>
                <label data-mode="price">Цена продажи, ₽
                    <input type="number" step="1" min="0" name="price" value="{{ $f['price'] }}">
                </label>
            </div>

            <h3>Затраты на единицу</h3>
            <div class="form__row">
                <label>Себестоимость, ₽
                    <input type="number" step="0.01" min="0" name="unit_cost" value="{{ $f['unit_cost'] }}">
                    <small>{{ $ctx->unitCost->source }}. Можно изменить, чтобы проверить другую закупочную цену, в правило не сохраняется.</small>
                </label>
            </div>
            <div class="form__row">
                <label>Комиссия, %
                    <input type="number" step="0.1" min="0" name="commission" value="{{ $f['commission'] }}">
                    <small>{{ $ctx->commission->source }}</small>
                </label>
                <label>Реклама, %
                    <input type="number" step="0.1" min="0" name="advertising" value="{{ $f['advertising'] }}">
                    <small>{{ $ctx->advertising->source }}</small>
                </label>
            </div>
            <div class="form__row">
                <label>Логистика, ₽/шт
                    <input type="number" step="1" min="0" name="logistics" value="{{ $f['logistics'] }}">
                    <small>{{ $ctx->logistics->source }}</small>
                </label>
                <label>Прочее, ₽/шт
                    <input type="number" step="1" min="0" name="other" value="{{ $f['other'] }}">
                    <small>{{ $ctx->other->source }}</small>
                </label>
            </div>

            <label>Комментарий <input type="text" name="comment" maxlength="255" value="{{ old('comment', $ctx->rule?->comment) }}" placeholder="например: акция до конца месяца"></label>

            <div class="actions">
                <button class="btn" type="submit" formaction="{{ route('pricing.rule.save', $ctx->listing) }}"
                        title="Сохранить параметры для этого товара на площадке и применить цену">
                    Сохранить индивидуальный расчёт
                </button>
                <button class="btn btn--ghost" type="submit" formaction="{{ route('pricing.apply', $ctx->listing) }}"
                        title="Только поменять цену, без сохранения параметров">
                    Применить только цену
                </button>
            </div>
        </form>

        <div id="result">
            @include('pricing._result')
        </div>
    </div>

    @if ($ctx->hasIndividualRule())
        <form method="post" action="{{ route('pricing.rule.delete', $ctx->listing) }}" class="reset-rule">
            @csrf
            @method('DELETE')
            <button class="btn btn--ghost" type="submit">Вернуть к настройкам площадки</button>
            <span class="muted small">Сохранено {{ $ctx->rule->updated_at->format('d.m.Y H:i') }}{{ $ctx->rule->comment ? ': '.$ctx->rule->comment : '' }}</span>
        </form>
    @endif

    <section class="card">
        <h2>История цены</h2>
        @include('pricing._changes', ['changes' => $changes, 'withProduct' => false])
    </section>

    <script>
        (() => {
            const form = document.getElementById('calc-form');
            const result = document.getElementById('result');
            let timer, controller;

            const syncMode = () => {
                const mode = form.querySelector('[name=mode]:checked').value;
                form.querySelectorAll('[data-mode]').forEach(el => el.classList.toggle('is-off', el.dataset.mode !== mode));
            };

            const refresh = () => {
                controller?.abort();
                controller = new AbortController();
                const params = new URLSearchParams(new FormData(form));
                params.delete('_token');
                fetch(form.dataset.preview + '?' + params, { signal: controller.signal })
                    .then(r => r.text())
                    .then(html => { result.innerHTML = html; })
                    .catch(() => {});
            };

            form.addEventListener('input', () => { syncMode(); clearTimeout(timer); timer = setTimeout(refresh, 200); });

            // Клик по «цене при целевой/минимальной марже» в результате подставляет её как свою цену.
            result.addEventListener('click', e => {
                const target = e.target.closest('[data-set-price]');
                if (!target) return;
                form.querySelector('[name=mode][value=price]').checked = true;
                form.querySelector('[name=price]').value = target.dataset.setPrice;
                syncMode();
                refresh();
            });

            syncMode();
        })();
    </script>
@endsection
