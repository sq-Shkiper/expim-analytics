@php($moneyFields = ['Цена закупки', 'Цена', 'Комиссия', 'Логистика', 'Реклама', 'Прочее', 'Обратная логистика'])
@php($show = fn ($field, $value) => $value === null ? '-' : (in_array($field, $moneyFields, true) && is_int($value) ? \App\Support\Money::format($value) : $value))
@if ($changes->isEmpty())
    <p class="muted">Изменений не было.</p>
@else
    <table class="table">
        <thead><tr><th>Когда</th>@if ($withEntity)<th>Операция</th>@endif<th>Действие</th><th>Что изменилось</th><th>Причина</th></tr></thead>
        <tbody>
        @foreach ($changes as $c)
            <tr>
                <td class="nowrap">{{ $c->created_at->format('d.m.Y H:i') }}</td>
                @if ($withEntity)<td>{{ $c->entityLabel() }} · {{ $c->product->name }}</td>@endif
                <td><span @class(['tag', 'tag--neg' => $c->action === 'deleted'])>{{ $c->actionLabel() }}</span></td>
                <td>
                    @if ($c->action === 'deleted')
                        @foreach ($c->before as $field => $value)
                            <div class="sub">{{ $field }}: {{ $show($field, $value) }}</div>
                        @endforeach
                    @else
                        @forelse ($c->diff() as $field => [$old, $new])
                            <div class="sub">{{ $field }}: <s class="muted">{{ $show($field, $old) }}</s> → <b>{{ $show($field, $new) }}</b></div>
                        @empty
                            <span class="muted">без изменений</span>
                        @endforelse
                    @endif
                </td>
                <td>{{ $c->reason }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
