@extends('layouts.app')
@section('title', 'Inbox')
@section('content')
<div class="row between">
    <h1>{{ __('Inbox') }}</h1>
    <div class="filters">
        <a href="{{ route('inbox') }}" @class(['chip', 'on' => ! request()->hasAny(['mine', 'unread'])])>{{ __('All') }}</a>
        <a href="{{ route('inbox', ['unread' => 1]) }}" @class(['chip', 'on' => request('unread')])>{{ __('Unread') }}</a>
        <a href="{{ route('inbox', ['mine' => 1]) }}" @class(['chip', 'on' => request('mine')])>{{ __('Mine') }}</a>
    </div>
</div>
<div class="list">
@forelse($conversations as $c)
    @php($last = $c->messages->first())
    <a class="conv" href="{{ route('contacts.show', $c) }}#bottom">
        <div>
            <strong>{{ $c->name }}</strong> <span class="muted">{{ $c->phone }}</span>
            @if($c->unread_count)<span class="badge">{{ $c->unread_count }}</span>@endif
            <div class="muted clip">{{ $last?->direction === 'out' ? __('You').': ' : '' }}{{ $last?->body ?: ($last?->media_filename ?? $last?->type) }}</div>
        </div>
        <div class="right">
            <div class="muted small">{{ $last?->created_at?->timezone($workspace->timezone)->diffForHumans() }}</div>
            @if($c->serviceWindowOpen())
                <span class="pill green" title="{{ __('Free-form messages allowed') }}">{{ __('Open') }} · {{ now()->diffForHumans($c->serviceWindowClosesAt(), \Carbon\CarbonInterface::DIFF_ABSOLUTE, true) }}</span>
            @else
                <span class="pill grey">{{ __('Template only') }}</span>
            @endif
        </div>
    </a>
@empty
    <p class="muted">{{ __('No conversations yet. Messages your number receives appear here.') }}</p>
@endforelse
</div>
{{ $conversations->links() }}
@endsection
