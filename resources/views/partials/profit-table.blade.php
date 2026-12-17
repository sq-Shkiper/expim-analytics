@php($maxProfit = max(1, $items->max(fn ($r) => abs($r->profit()))))
<table class="table">
    <thead>
    <tr>
        <th></th>
        <th class="num">Выручка</th>
        <th class="num">Себест.</th>
        <th class="num">Расходы</th>
        <th class="num">Прибыль</th>
        <th class="num">Маржа</th>
        <th class="bar-cell"></th>
    </tr>
    </thead>
    <tbody>
    @foreach ($items as $row)
        <tr>
            <td><a href="{{ route('details', $period->query() + $link($row)) }}">{{ $row->{$nameField} }}</a></td>
            <td class="num">@rub($row->revenue)</td>
            <td class="num">@rub($row->cogs)</td>
            <td class="num">@rub($row->expenses())</td>
            <td @class(['num strong', 'neg' => $row->profit() < 0])>@rub($row->profit())</td>
            <td class="num">@pct($row->margin())</td>
            <td class="bar-cell">
                <span @class(['bar', 'bar--neg' => $row->profit() < 0]) style="width: {{ round(abs($row->profit()) / $maxProfit * 100) }}%"></span>
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
