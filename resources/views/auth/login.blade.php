<x-guest-layout title="Sign in">
    <h1 class="guest-title">Sign in</h1>
    <form class="login-form" method="POST" action="{{ route('login.store') }}">
        @csrf
        @if($errors->any()) <div class="notice danger" role="alert">{{ $errors->first() }}</div> @endif
        <label for="email">Email address</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username" autofocus>
        <label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="current-password">
        <button class="button" type="submit">Sign in</button>
        <p class="muted">Access is invitation-only.</p>
    </form>
</x-guest-layout>
