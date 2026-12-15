@extends('layouts.app')
@section('title', 'Bulk send')
@section('content')
<div class="row between">
    <h1>{{ __('Bulk send') }}</h1>
    <a class="btn primary" href="{{ route('campaigns.create') }}">{{ __('New bulk send') }}</a>
</div>
<table class="table">
    <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Template') }}</th><th>{{ __('Recipients') }}</th><th>{{ __('Skipped') }}</th><th>{{ __('Status') }}</th><th>{{ __('Created') }}</th></tr></thead>
    @forelse($campaigns as $c)
        <tr><td><a href="{{ route('campaigns.show', $c) }}">{{ $c->name }}</a></td><td><code>{{ $c->template?->name }}</code></td>
            <td>{{ $c->recipients_count }}</td><td>{{ $c->skipped_count }}</td><td>{{ $c->status }}</td><td class="muted">{{ $c->created_at->format('d M Y') }}</td></tr>
    @empty
        <tr><td colspan="6" class="muted">{{ __('No bulk sends yet.') }}</td></tr>
    @endforelse
</table>
{{ $campaigns->links() }}
@endsection
