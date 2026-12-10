<x-layout title="Sign in">
    <section class="page-heading"><p class="eyebrow">PRIVATE WORKSPACE</p><h1>Welcome back.</h1><p>Sign in to upload and explore your reports.</p></section>
    <form class="insight-panel login-form" method="POST" action="{{ route('login.store') }}">
        @csrf
        @if($errors->any()) <div class="notice danger" role="alert">{{ $errors->first() }}</div> @endif
        <label for="email">Email address</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username" autofocus>
        <label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="current-password">
        <button class="button" type="submit">Sign in</button>
        <p class="muted">Access is invitation-only. Contact your administrator for an account.</p>
    </form>
</x-layout>
