@php($extra = $extra ?? [])
<div class="period">
    <div class="chips">
        @foreach (['month' => 'Текущий месяц', 'prev_month' => 'Прошлый месяц', 'all' => 'Всё время'] as $key => $label)
            <a href="{{ url()->current().'?'.http_build_query(['period' => $key] + $extra) }}"
               @class(['chip', 'active' => $period->preset === $key])>{{ $label }}</a>
        @endforeach
    </div>
    <form method="get" class="period__custom">
        @foreach ($extra as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <input type="date" name="from" value="{{ $period->preset === 'all' ? '' : $period->fromDate() }}">
        <span>-</span>
        <input type="date" name="to" value="{{ $period->preset === 'all' ? '' : $period->toDate() }}">
        <button type="submit" @class(['btn btn--ghost', 'active' => $period->preset === 'custom'])>Показать</button>
    </form>
</div>
