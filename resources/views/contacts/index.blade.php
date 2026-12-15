@extends('layouts.app')
@section('title', 'Clients')
@section('content')
<div class="row between">
    <h1>{{ __('Clients') }} <span class="muted small">({{ $contacts->total() }})</span></h1>
    <div>
        <a class="btn" href="{{ route('contacts.import') }}">{{ __('Import CSV') }}</a>
        <a class="btn" href="{{ route('contacts.export') }}">{{ __('Export') }}</a>
        <a class="btn primary" href="{{ route('contacts.create') }}">{{ __('Add client') }}</a>
    </div>
</div>
@if(session('import_errors'))
    <details class="flash err"><summary>{{ count(session('import_errors')) }} {{ __('rows skipped') }}</summary>@foreach(session('import_errors') as $e)<div>{{ $e }}</div>@endforeach</details>
@endif
<form class="row filters" method="GET">
    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Search name, phone, company') }}">
    <select name="status"><option value="">{{ __('Any status') }}</option>@foreach($workspace->statuses() as $s)<option @selected(($filters['status'] ?? '') === $s)>{{ $s }}</option>@endforeach</select>
    <select name="tags[]"><option value="">{{ __('Any tag') }}</option>@foreach($allTags as $t)<option @selected(in_array($t, (array) ($filters['tags'] ?? [])))>{{ $t }}</option>@endforeach</select>
    <button class="btn">{{ __('Filter') }}</button>
</form>
<table class="table">
    <thead><tr><th>{{ __('Name') }}</th><th>{{ __('WhatsApp') }}</th><th>{{ __('Company') }}</th><th>{{ __('Status') }}</th><th>{{ __('Tags') }}</th><th>{{ __('Consent') }}</th><th>{{ __('Last contacted') }}</th></tr></thead>
    <tbody>
    @forelse($contacts as $c)
        <tr>
            <td><a href="{{ route('contacts.show', $c) }}">{{ $c->name }}</a></td>
            <td>{{ $c->phone }}</td>
            <td>{{ $c->company }}</td>
            <td>{{ $c->status }}</td>
            <td>@foreach($c->tags ?? [] as $t)<span class="chip">{{ $t }}</span>@endforeach</td>
            <td>
                @if($c->hasOptedOut())<span class="pill red">{{ __('Opted out') }}</span>
                @elseif($c->hasOptedIn())<span class="pill green">{{ __('Opted in') }}</span>
                @else<span class="pill red" title="{{ __('Messaging without opt-in risks your number being restricted') }}">{{ __('No opt-in') }}</span>@endif
            </td>
            <td class="muted">{{ $c->last_contacted_at?->timezone($workspace->timezone)->format('d M Y') }}</td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">{{ __('No clients yet.') }}</td></tr>
    @endforelse
    </tbody>
</table>
{{ $contacts->links() }}
@endsection
