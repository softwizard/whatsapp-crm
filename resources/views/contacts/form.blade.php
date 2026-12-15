@extends('layouts.app')
@section('title', $contact->exists ? 'Edit client' : 'Add client')
@section('content')
<h1>{{ $contact->exists ? __('Edit client') : __('Add client') }}</h1>
<form class="card" method="POST" action="{{ $contact->exists ? route('contacts.update', $contact) : route('contacts.store') }}">
    @csrf
    @if($contact->exists) @method('PUT') @endif
    <div class="grid2">
        <label>{{ __('Name') }} *<input name="name" value="{{ old('name', $contact->name) }}" required></label>
        <label>{{ __('WhatsApp number') }} *<input name="phone" value="{{ old('phone', $contact->phone) }}" placeholder="+44 7700 900123" required>
            <span class="hint">{{ __('Include the country code. Without it, the country below is used.') }}</span></label>
        <label>{{ __('Country (if no + code)') }}<input name="default_country" maxlength="2" value="{{ old('default_country') }}" placeholder="PK"></label>
        <label>{{ __('Company') }}<input name="company" value="{{ old('company', $contact->company) }}"></label>
        <label>{{ __('Email') }}<input type="email" name="email" value="{{ old('email', $contact->email) }}"></label>
        <label>{{ __('Status') }}<select name="status"><option value=""></option>@foreach($workspace->statuses() as $s)<option @selected(old('status', $contact->status) === $s)>{{ $s }}</option>@endforeach</select></label>
        <label>{{ __('Tags (comma separated)') }}<input name="tags" value="{{ old('tags', implode(', ', $contact->tags ?? [])) }}"></label>
        <label>{{ __('Owner') }}<select name="owner_id"><option value=""></option>@foreach($users as $u)<option value="{{ $u->id }}" @selected(old('owner_id', $contact->owner_id) == $u->id)>{{ $u->name }}</option>@endforeach</select></label>
        @foreach($workspace->customFields() as $f)
            <label>{{ $f['label'] }}<input name="custom[{{ $f['key'] }}]" value="{{ old('custom.'.$f['key'], data_get($contact->custom_fields, $f['key'])) }}"></label>
        @endforeach
    </div>
    <label>{{ __('Notes') }}<textarea name="notes" rows="4">{{ old('notes', $contact->notes) }}</textarea></label>
    <button class="btn primary">{{ __('Save') }}</button>
</form>
@if($contact->exists)
<form method="POST" action="{{ route('contacts.destroy', $contact) }}" onsubmit="return confirm('{{ __('Delete this client and all their messages and files?') }}')">
    @csrf @method('DELETE')<button class="btn danger">{{ __('Delete client and history') }}</button>
</form>
@endif
@endsection
