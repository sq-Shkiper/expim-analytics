@if ($changes->isEmpty())
    <p class="muted">Цены ещё не менялись.</p>
@else
    <table class="table">
        <thead>
        <tr>
            <th>Когда</th>
            @if ($withProduct)<th>Товар</th>@endif
            <th class="num">Было</th><th class="num">Стало</th><th class="num">Маржа</th><th>Источник</th><th>Выгрузка</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($changes as $c)
            <tr>
                <td class="nowrap">{{ $c->created_at->format('d.m H:i') }}</td>
                @if ($withProduct)<td>{{ $c->product->name }} · {{ $c->marketplace->name }}</td>@endif
                <td class="num">@rub($c->old_price)</td>
                <td class="num strong">@rub($c->new_price)</td>
                <td class="num">@pct($c->margin)</td>
                <td>{{ $c->sourceLabel() }}@if ($c->comment)<div class="sub muted">{{ $c->comment }}</div>@endif</td>
                <td class="muted small">{{ $c->exported_at ? 'отправлено' : 'в очереди' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
