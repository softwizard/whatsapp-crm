@extends('layouts.app')
@section('title', 'Log in')
@section('content')
<div class="card narrow">
    <h1>{{ __('Log in') }}</h1>
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <label>{{ __('Email') }}<input type="email" name="email" value="{{ old('email') }}" required autofocus></label>
        <label>{{ __('Password') }}<input type="password" name="password" required></label>
        <label class="inline"><input type="checkbox" name="remember" value="1"> {{ __('Remember me') }}</label>
        <button class="btn primary">{{ __('Log in') }}</button>
    </form>
</div>
@endsection
