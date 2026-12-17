<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<header class="topbar">
    <div class="wrap topbar__inner">
        <a class="brand" href="{{ route('dashboard') }}">EXPIM <span>аналитика</span></a>
        <nav class="nav">
            @php($q = isset($period) ? $period->query() : [])
            <a href="{{ route('dashboard', $q) }}" @class(['active' => request()->routeIs('dashboard')])>Сводка</a>
            <a href="{{ route('details', $q) }}" @class(['active' => request()->routeIs('details')])>Детализация</a>
            <a href="{{ route('stock') }}" @class(['active' => request()->routeIs('stock')])>Остатки</a>
            <a href="{{ route('operations', $q) }}" @class(['active' => request()->routeIs('operations')])>Операции</a>
            <a href="{{ route('pricing.index') }}" @class(['active' => request()->routeIs('pricing.*')])>Расчёт цен</a>
        </nav>
    </div>
</header>
<main class="wrap">
    @if (session('status'))
        <div class="alert alert--ok">{{ session('status') }}</div>
    @endif
    @yield('content')
</main>
</body>
</html>
