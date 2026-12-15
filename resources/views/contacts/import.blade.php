@extends('layouts.app')
@section('title', 'Import clients')
@section('content')
<h1>{{ __('Import clients from CSV') }}</h1>
<div class="card">
    <p>{{ __('First row must be a header. Required column') }}: <code>phone</code>. {{ __('Optional') }}: <code>name, company, email, status, tags</code> ({{ __('separate tags with ;') }}), <code>opted_in</code> (yes/no)@foreach($workspace->customFields() as $f), <code>{{ $f['key'] }}</code>@endforeach.</p>
    <p class="muted">{{ __('Existing clients are matched on phone number and updated. Excel users: Save As → CSV UTF-8.') }}</p>
    <form method="POST" enctype="multipart/form-data">
        @csrf
        <label>{{ __('CSV file') }}<input type="file" name="file" accept=".csv,text/csv" required></label>
        <label>{{ __('Default country for numbers without a + code (2 letters, e.g. PK, AE, GB)') }}<input name="default_country" maxlength="2"></label>
        <label class="inline"><input type="checkbox" name="consent_confirmed" value="1"> {{ __('Every person in this file agreed to receive WhatsApp messages from us (marks all as opted in).') }}</label>
        <button class="btn primary">{{ __('Import') }}</button>
    </form>
</div>
@endsection
