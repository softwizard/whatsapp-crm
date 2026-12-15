@extends('layouts.app')
@section('title', 'Templates')
@section('content')
<div class="row between">
    <h1>{{ __('Templates') }}</h1>
    @if(auth()->user()->isAdmin())
    <div>
        <form method="POST" action="{{ route('templates.sync') }}" class="inline">@csrf<button class="btn">{{ __('Sync from Meta') }}</button></form>
        <a class="btn primary" href="{{ route('templates.create') }}">{{ __('New template') }}</a>
    </div>
    @endif
</div>
<p class="muted">{{ __('Outside the 24-hour window you can only send templates Meta has approved. Marketing costs most; utility (invoices, reminders) costs less.') }}</p>
<table class="table">
    <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Language') }}</th><th>{{ __('Category') }}</th><th>{{ __('Header') }}</th><th>{{ __('Body') }}</th><th>{{ __('Status') }}</th></tr></thead>
    @forelse($templates as $t)
        <tr>
            <td><code>{{ $t->name }}</code></td><td>{{ $t->language }}</td><td>{{ $t->category }}</td>
            <td>{{ $t->header_type ? ucfirst(strtolower($t->header_type)) : '—' }}</td>
            <td class="clip">{{ $t->body }}</td>
            <td><span @class(['pill', 'green' => $t->status === 'APPROVED', 'red' => in_array($t->status, ['REJECTED', 'DISABLED', 'PAUSED']), 'grey' => in_array($t->status, ['PENDING', 'DRAFT'])])>{{ $t->status }}</span>
                @if($t->rejection_reason)<div class="error small">{{ $t->rejection_reason }}</div>@endif</td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">{{ __('No templates. Create one or sync existing ones from Meta.') }}</td></tr>
    @endforelse
</table>
@endsection
