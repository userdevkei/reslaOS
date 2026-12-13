@extends('layouts.auth')
@section('title', 'Sign in')

@section('content')
    <h2 class="auth-title">Welcome back</h2>
    <p class="auth-sub">Sign in to {{ $brand['system_name'] }}</p>

    @include('partials.flash')

    <form method="POST" action="{{ route('login') }}" data-loading novalidate>
        @csrf
        <div class="form-group">
            <label class="label" for="email">Email address</label>
            <div class="input-wrap">
                <x-icon name="mail"/>
                <input id="email" name="email" type="email" value="{{ old('email') }}"
                       class="input @error('email') is-invalid @enderror"
                       autocomplete="username" required autofocus>
            </div>
            @error('email')<span class="error">{{ $message }}</span>@enderror
        </div>

        <div class="form-group">
            <div class="label-row">
                <label class="label" for="password">Password</label>
                <a href="{{ route('password.request') }}">Forgot password?</a>
            </div>
            <div class="input-wrap">
                <x-icon name="lock"/>
                <input id="password" name="password" type="password" class="input has-toggle"
                       autocomplete="current-password" required>
                <button type="button" class="btn btn-ghost toggle-pass" data-toggle-password="password" aria-label="Show password">
                    <span class="i-show"><x-icon name="eye"/></span><span class="i-hide" hidden><x-icon name="eye-off"/></span>
                </button>
            </div>
            @error('password')<span class="error">{{ $message }}</span>@enderror
        </div>

        <label class="check"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Keep me signed in</label>

        <button type="submit" class="btn btn-primary btn-block mt-3" data-loading-text="Signing in…">Sign in</button>
    </form>
@endsection
