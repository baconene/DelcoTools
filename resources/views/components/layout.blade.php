@props(['title'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Delco's workspace for Oracle CCS environment health reports and comparisons.">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <aside class="sidebar">
        <a class="brand" href="{{ route('dashboard') }}"><span class="brand-mark">D</span><span>DELCO<span class="brand-caption">Tools & insights</span></span></a>
        <p class="nav-caption">WORKSPACE</p>
        <nav aria-label="Main navigation">
            <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>Overview</a>
            <a href="{{ route('insights.index') }}" @if(request()->routeIs('insights.*')) aria-current="page" @endif>JSON insights</a>
            <a href="{{ route('presentations.index') }}" @if(request()->routeIs('presentations.*')) aria-current="page" @endif>Presentations</a>
            @foreach(config('delco.modules') as $slug => $module)
                <a href="{{ route($slug) }}" @if(request()->routeIs($slug)) aria-current="page" @endif>{{ $module['title'] }}</a>
            @endforeach
        </nav>
        <div class="sidebar-footer"><span class="system-label">ORACLE CCS</span><p>Environment intelligence<br>for your team.</p></div>
    </aside>
    <div class="workspace">
        <header class="topbar"><span>Delco workspace <span class="separator">/</span> <strong>{{ $title }}</strong></span>
            @if(config('insights.require_login'))
            @auth
                <form method="POST" action="{{ route('logout') }}" class="user-menu">@csrf <span>{{ auth()->user()->name }}</span><button type="submit">Sign out</button></form>
            @else
                <a href="{{ route('login') }}">Sign in</a>
            @endauth
            @endif
        </header>
        <main id="main" tabindex="-1">{{ $slot }}</main>
        <footer class="footer">Delco Tools <span>Oracle CCS reporting workspace</span></footer>
    </div>
    @stack('scripts')
</body>
</html>
