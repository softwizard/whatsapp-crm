@extends('layouts.app')
@section('title', 'Workspaces')
@section('content')
<h1>{{ __('Workspaces') }}</h1>
<table class="table">
    <thead><tr><th>{{ __('Business') }}</th><th>{{ __('WhatsApp') }}</th><th>{{ __('Quality') }}</th><th>{{ __('Users') }}</th><th>{{ __('Clients') }}</th><th>{{ __('Sent this month') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
    @forelse($workspaces as $w)
        <tr>
            <td>{{ $w->name }}</td>
            <td>{{ $w->display_phone_number ?? __('not connected') }}</td>
            <td>{{ $w->quality_rating ?? '—' }} <span class="muted small">{{ $w->messaging_limit_tier }}</span></td>
            <td>{{ $w->users_count }}/{{ $w->max_seats }}</td>
            <td>{{ $w->contacts_count }}/{{ $w->max_contacts }}</td>
            <td>{{ $volume[$w->id] ?? 0 }}</td>
            <td><span @class(['pill', 'green' => $w->isActive(), 'red' => ! $w->isActive()])>{{ $w->status }}</span></td>
            <td><form method="POST" action="{{ route('admin.workspaces.toggle', $w) }}">@csrf<button class="link">{{ $w->isActive() ? __('Suspend') : __('Reactivate') }}</button></form></td>
        </tr>
    @empty
        <tr><td colspan="8" class="muted">{{ __('No businesses yet.') }}</td></tr>
    @endforelse
</table>

<form class="card" method="POST" action="{{ route('admin.workspaces.store') }}">
    @csrf
    <h2>{{ __('Add a business') }}</h2>
    <div class="grid2">
        <label>{{ __('Business name') }}<input name="name" value="{{ old('name') }}" required></label>
        <label>{{ __('Time zone') }}<input name="timezone" value="{{ old('timezone', 'UTC') }}" required></label>
        <label>{{ __('Admin name') }}<input name="admin_name" value="{{ old('admin_name') }}" required></label>
        <label>{{ __('Admin email') }}<input type="email" name="admin_email" value="{{ old('admin_email') }}" required></label>
        <label>{{ __('Admin temporary password') }}<input name="admin_password" minlength="10" required></label>
        <label>{{ __('Seats') }}<input type="number" name="max_seats" value="{{ old('max_seats', 5) }}" min="1"></label>
        <label>{{ __('Max clients') }}<input type="number" name="max_contacts" value="{{ old('max_contacts', 5000) }}" min="1"></label>
        <label>{{ __('Bulk messages per month') }}<input type="number" name="max_bulk_sends_per_month" value="{{ old('max_bulk_sends_per_month', 10000) }}" min="0"></label>
    </div>
    <button class="btn primary">{{ __('Create workspace') }}</button>
</form>
@endsection
