@extends('layouts.auth')
@section('title', 'Choose a new password')

@section('content')
    <h2 class="auth-title">Choose a new password</h2>
    <p class="auth-sub">At least 10 characters with upper and lower case letters, a number and a symbol.</p>

    @include('partials.flash')

    <form method="POST" action="{{ route('password.store') }}" data-loading novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="form-group">
            <label class="label" for="email">Email address</label>
            <div class="input-wrap">
                <x-icon name="mail"/>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}"
                       class="input @error('email') is-invalid @enderror" autocomplete="username" required>
            </div>
            @error('email')<span class="error">{{ $message }}</span>@enderror
        </div>

        @foreach (['password' => 'New password', 'password_confirmation' => 'Confirm new password'] as $field => $label)
            <div class="form-group">
                <label class="label" for="{{ $field }}">{{ $label }}</label>
                <div class="input-wrap">
                    <x-icon name="lock"/>
                    <input id="{{ $field }}" name="{{ $field }}" type="password"
                           class="input has-toggle @error($field) is-invalid @enderror" autocomplete="new-password" required>
                    <button type="button" class="btn btn-ghost toggle-pass" data-toggle-password="{{ $field }}" aria-label="Show password">
                        <span class="i-show"><x-icon name="eye"/></span><span class="i-hide" hidden><x-icon name="eye-off"/></span>
                    </button>
                </div>
                @error($field)<span class="error">{{ $message }}</span>@enderror
            </div>
        @endforeach

        <button type="submit" class="btn btn-primary btn-block" data-loading-text="Saving…">Reset password</button>
    </form>
@endsection
