@extends('layouts.app')
@section('title', 'Settings')
@section('content')
<h1>{{ __('Settings') }}</h1>

<section class="card">
    <h2>{{ __('WhatsApp number') }}</h2>
    @if($workspace->isConnected())
        <p><span class="pill green">{{ __('Connected') }}</span> {{ $workspace->display_phone_number }}
            · {{ __('Quality') }}: {{ $workspace->quality_rating ?? '—' }} · {{ __('Daily limit') }}: {{ $workspace->messaging_limit_tier ?? '—' }}</p>
        <p class="muted small">WABA {{ $workspace->waba_id }} · {{ __('Phone number ID') }} {{ $workspace->phone_number_id }}</p>
    @else
        <p>{{ __('Connect your business\'s WhatsApp number through Meta. You\'ll log in with Facebook, choose or create your WhatsApp Business account, and verify the number. Meta bills your own card for messages.') }}</p>
    @endif
    @if(config('whatsapp.app_id') && config('whatsapp.embedded_signup_config_id'))
        <button class="btn primary" id="connect-wa">{{ $workspace->isConnected() ? __('Reconnect / change number') : __('Connect WhatsApp') }}</button>
        <span id="connect-status" class="muted"></span>
    @else
        <p class="error">{{ __('The CRM\'s Meta app is not configured yet (META_APP_ID / META_EMBEDDED_SIGNUP_CONFIG_ID).') }}</p>
    @endif
</section>

<form class="card" method="POST" action="{{ route('settings') }}">
    @csrf @method('PUT')
    <h2>{{ __('Workspace') }}</h2>
    <div class="grid2">
        <label>{{ __('Business name') }}<input name="name" value="{{ old('name', $workspace->name) }}" required></label>
        <label>{{ __('Time zone') }}<select name="timezone">@foreach($timezones as $tz)<option @selected($workspace->timezone === $tz)>{{ $tz }}</option>@endforeach</select></label>
        <label>{{ __('Currency') }}<input name="currency" maxlength="3" value="{{ old('currency', $workspace->currency) }}" required></label>
        <label>{{ __('Opt-out keywords (comma separated)') }}<input name="opt_out_keywords" value="{{ old('opt_out_keywords', implode(', ', $workspace->optOutKeywords())) }}" required></label>
        <label>{{ __('Client statuses (comma separated)') }}<input name="contact_statuses" value="{{ old('contact_statuses', implode(', ', $workspace->statuses())) }}" required></label>
        <label>{{ __('Custom client fields (comma separated)') }}<input name="custom_fields" value="{{ old('custom_fields', collect($workspace->customFields())->pluck('label')->implode(', ')) }}" placeholder="Plot no, Policy no"></label>
        <label>{{ __('Max cold sends per day (no opt-in)') }}<input type="number" min="0" name="daily_cold_send_cap" value="{{ old('daily_cold_send_cap', $workspace->daily_cold_send_cap) }}"></label>
    </div>
    <p class="muted small">{{ __('Plan') }}: {{ $workspace->max_seats }} {{ __('seats') }}, {{ number_format($workspace->max_contacts) }} {{ __('clients') }}, {{ number_format($workspace->max_bulk_sends_per_month) }} {{ __('bulk messages/month') }}.</p>
    <button class="btn primary">{{ __('Save') }}</button>
</form>

<section class="card">
    <h2>{{ __('Team') }}</h2>
    <table class="table">
        @foreach($users as $u)
            <tr><td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ $u->role }}</td>
                <td>@unless($u->is(auth()->user()))<form method="POST" action="{{ route('settings.users.destroy', $u) }}" onsubmit="return confirm('Remove {{ $u->name }}?')">@csrf @method('DELETE')<button class="link">{{ __('Remove') }}</button></form>@endunless</td></tr>
        @endforeach
    </table>
    <form method="POST" action="{{ route('settings.users.store') }}" class="grid2">
        @csrf
        <label>{{ __('Name') }}<input name="name" required></label>
        <label>{{ __('Email') }}<input type="email" name="email" required></label>
        <label>{{ __('Role') }}<select name="role"><option value="agent">{{ __('Agent') }}</option><option value="admin">{{ __('Admin') }}</option></select></label>
        <label>{{ __('Temporary password') }}<input type="text" name="password" minlength="10" required></label>
        <button class="btn">{{ __('Add team member') }}</button>
    </form>
</section>
@endsection
@if(config('whatsapp.app_id') && config('whatsapp.embedded_signup_config_id'))
@push('scripts')
<script>
// Meta Embedded Signup: https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/implementation/
window.fbAsyncInit = function () {
    FB.init({ appId: @json(config('whatsapp.app_id')), autoLogAppEvents: true, xfbml: true, version: @json(config('whatsapp.graph_version')) });
};
let signup = {};
window.addEventListener('message', (event) => {
    if (!event.origin.endsWith('facebook.com')) return;
    try {
        const data = JSON.parse(event.data);
        if (data.type === 'WA_EMBEDDED_SIGNUP' && data.event === 'FINISH') {
            signup.waba_id = data.data.waba_id;
            signup.phone_number_id = data.data.phone_number_id;
            finish();
        } else if (data.type === 'WA_EMBEDDED_SIGNUP' && data.event === 'CANCEL') {
            document.getElementById('connect-status').textContent = 'Cancelled at: ' + (data.data.current_step || 'unknown step');
        }
    } catch (e) { /* not a signup message */ }
});
function finish() {
    if (!signup.code || !signup.waba_id) return; // wait for both the code and the session info
    const status = document.getElementById('connect-status');
    status.textContent = 'Connecting…';
    fetch(@json(route('settings.whatsapp')), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
        body: JSON.stringify(signup),
    }).then(r => r.json().then(j => ({ ok: r.ok, j }))).then(({ ok, j }) => {
        status.textContent = j.message;
        if (ok) setTimeout(() => location.reload(), 1200);
    });
}
document.getElementById('connect-wa').addEventListener('click', () => {
    FB.login((response) => {
        if (response.authResponse && response.authResponse.code) { signup.code = response.authResponse.code; finish(); }
    }, {
        config_id: @json(config('whatsapp.embedded_signup_config_id')),
        response_type: 'code',
        override_default_response_type: true,
        extras: { setup: {}, sessionInfoVersion: '3' },
    });
});
</script>
<script async defer crossorigin="anonymous" src="https://connect.facebook.net/en_US/sdk.js"></script>
@endpush
@endif
