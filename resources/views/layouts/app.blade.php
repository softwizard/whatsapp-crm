<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'CRM') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
@auth
<nav class="topnav">
    <strong class="brand">{{ auth()->user()->workspace?->name ?? config('app.name') }}</strong>
    @if(auth()->user()->workspace_id)
        <a href="{{ route('inbox') }}" @class(['active' => request()->routeIs('inbox')])>{{ __('Inbox') }}</a>
        <a href="{{ route('contacts.index') }}" @class(['active' => request()->routeIs('contacts.*')])>{{ __('Clients') }}</a>
        <a href="{{ route('templates.index') }}" @class(['active' => request()->routeIs('templates.*')])>{{ __('Templates') }}</a>
        <a href="{{ route('campaigns.index') }}" @class(['active' => request()->routeIs('campaigns.*')])>{{ __('Bulk send') }}</a>
        @if(auth()->user()->isAdmin())
            <a href="{{ route('settings') }}" @class(['active' => request()->routeIs('settings')])>{{ __('Settings') }}</a>
        @endif
    @endif
    @if(auth()->user()->is_super_admin)
        <a href="{{ route('admin.workspaces.index') }}">{{ __('Workspaces') }}</a>
    @endif
    <form method="POST" action="{{ route('logout') }}" class="logout">@csrf<button class="link">{{ __('Log out') }}</button></form>
</nav>
@if(auth()->user()->workspace && ! auth()->user()->workspace->isConnected())
    <div class="banner warn">{{ __('No WhatsApp number connected yet.') }} @if(auth()->user()->isAdmin())<a href="{{ route('settings') }}">{{ __('Connect it in Settings') }}</a>@endif</div>
@endif
@if(auth()->user()->workspace?->quality_rating === 'RED')
    <div class="banner danger">{{ __('Meta rated this number\'s quality as low. Bulk sends are paused to protect it.') }}</div>
@endif
@endauth
<main class="container">
    @if(session('status'))<div class="flash ok">{{ session('status') }}</div>@endif
    @if($errors->any())
        <div class="flash err">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
    @yield('content')
</main>
@stack('scripts')
</body>
</html>
