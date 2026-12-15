@extends('layouts.app')
@section('title', $campaign->name)
@section('content')
<div class="row between">
    <h1>{{ $campaign->name }} <span class="pill grey">{{ $campaign->status }}</span></h1>
    <div>
        @if(in_array($campaign->status, ['running', 'scheduled']))
            <form method="POST" action="{{ route('campaigns.pause', $campaign) }}" class="inline">@csrf<button class="btn">{{ __('Pause') }}</button></form>
        @elseif($campaign->status === 'paused')
            <form method="POST" action="{{ route('campaigns.resume', $campaign) }}" class="inline">@csrf<button class="btn primary">{{ __('Resume') }}</button></form>
        @endif
        @if($counts['failed'] > 0)
            <form method="POST" action="{{ route('campaigns.retry', $campaign) }}" class="inline">@csrf<button class="btn">{{ __('Retry failed') }}</button></form>
        @endif
    </div>
</div>
@if($campaign->pause_reason)<div class="flash err">{{ $campaign->pause_reason }}</div>@endif
<p class="muted">{{ __('Template') }} <code>{{ $campaign->template?->name }}</code> · {{ $campaign->recipients_count }} {{ __('recipients') }} · {{ $campaign->skipped_count }} {{ __('skipped (opted out or no opt-in)') }}
    @if($campaign->scheduled_at) · {{ __('scheduled for') }} {{ $campaign->scheduled_at->timezone(auth()->user()->workspace->timezone)->format('d M Y H:i') }}@endif</p>
<div class="stats">
    @foreach(['queued', 'sent', 'delivered', 'read', 'failed'] as $s)
        <div class="stat s-{{ $s }}"><div class="n">{{ $counts[$s] }}</div><div>{{ __(ucfirst($s)) }}</div></div>
    @endforeach
</div>
@if($failed->isNotEmpty())
<h3>{{ __('Failed') }}</h3>
<table class="table">
    <thead><tr><th>{{ __('Client') }}</th><th>{{ __('Reason from Meta') }}</th></tr></thead>
    @foreach($failed as $m)
        <tr><td><a href="{{ route('contacts.show', $m->contact) }}">{{ $m->contact->name }}</a> <span class="muted">{{ $m->contact->phone }}</span></td><td>{{ $m->error_code }} {{ $m->error_message }}</td></tr>
    @endforeach
</table>
@endif
@endsection
