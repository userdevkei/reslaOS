@extends('layouts.auth')
@section('title', 'Forgot password')

@section('content')
    <h2 class="auth-title">Reset your password</h2>
    <p class="auth-sub">Enter your email and we'll send you a reset link.</p>

    @include('partials.flash')

    <form method="POST" action="{{ route('password.email') }}" data-loading novalidate>
        @csrf
        <div class="form-group">
            <label class="label" for="email">Email address</label>
            <div class="input-wrap">
                <x-icon name="mail"/>
                <input id="email" name="email" type="email" value="{{ old('email') }}"
                       class="input @error('email') is-invalid @enderror" autocomplete="email" required autofocus>
            </div>
            @error('email')<span class="error">{{ $message }}</span>@enderror
        </div>

        <button type="submit" class="btn btn-primary btn-block" data-loading-text="Sending…">Send reset link</button>
        <p class="text-center mt-3"><a href="{{ route('login') }}">Back to sign in</a></p>
    </form>
@endsection
