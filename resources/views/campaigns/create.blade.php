@extends('layouts.app')
@section('title', 'New bulk send')
@section('content')
<h1>{{ __('New bulk send') }}</h1>

<form class="card" method="GET" action="{{ route('campaigns.create') }}">
    <h3>1. {{ __('Pick clients and template') }}</h3>
    <div class="grid2">
        <label>{{ __('Template') }}<select name="template_id" required><option value=""></option>@foreach($templates as $t)<option value="{{ $t->id }}" @selected($template?->id === $t->id)>{{ $t->name }} ({{ $t->language }}, {{ strtolower($t->category) }})</option>@endforeach</select></label>
        <label>{{ __('Status') }}<select name="status"><option value="">{{ __('Any') }}</option>@foreach($workspace->statuses() as $s)<option @selected(($filters['status'] ?? '') === $s)>{{ $s }}</option>@endforeach</select></label>
        <label>{{ __('Tags (all must match)') }}<select name="tags[]" multiple size="4">@foreach($allTags as $t)<option @selected(in_array($t, (array) ($filters['tags'] ?? [])))>{{ $t }}</option>@endforeach</select></label>
        <label class="inline"><input type="checkbox" name="include_without_opt_in" value="1" @checked(request('include_without_opt_in'))> {{ __('Include clients without opt-in (cold)') }}</label>
    </div>
    <button class="btn">{{ __('Update audience') }}</button>
</form>

<div class="card">
    <strong>{{ $audience['sendable']->count() }}</strong> {{ __('clients will receive it.') }}
    <span class="muted">{{ $audience['opted_out'] }} {{ __('opted out and') }} {{ request('include_without_opt_in') ? 0 : $audience['without_opt_in'] }} {{ __('without opt-in are left out.') }}</span>
    <div class="muted small">{{ __('Meta lets this number start about') }} {{ $capacity === PHP_INT_MAX ? __('unlimited') : number_format($capacity) }} {{ __('more conversations in the next 24h; extra recipients wait for the next day automatically.') }}
        @if(request('include_without_opt_in')) {{ __('Cold sends are capped at') }} {{ $workspace->daily_cold_send_cap }}/{{ __('day') }}.@endif</div>
</div>

@if($template)
<form class="card" method="POST" action="{{ route('campaigns.store') }}" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="template_id" value="{{ $template->id }}">
    <input type="hidden" name="status" value="{{ $filters['status'] ?? '' }}">
    @foreach((array) ($filters['tags'] ?? []) as $t)<input type="hidden" name="tags[]" value="{{ $t }}">@endforeach
    <input type="hidden" name="include_without_opt_in" value="{{ request('include_without_opt_in') ? 1 : 0 }}">

    <h3>2. {{ __('Fill the template') }}</h3>
    <p class="muted">{{ $template->body }}</p>
    @php($fields = array_merge(['name' => __('Name'), 'first_name' => __('First name'), 'company' => __('Company'), 'email' => __('Email'), 'phone' => __('Phone')], collect($workspace->customFields())->mapWithKeys(fn ($f) => ['custom:'.$f['key'] => $f['label']])->all()))
    @for($i = 1; $i <= $template->bodyParamCount(); $i++)
        <label>&#123;&#123;{{ $i }}&#125;&#125;
            <select name="params[]">
                @foreach($fields as $k => $label)<option value="field:{{ $k }}">{{ __('Client') }}: {{ $label }}</option>@endforeach
            </select>
        </label>
    @endfor
    <p class="hint">{{ __('Need fixed text instead of a client field? Edit a value to "text:Your words" after picking.') }}</p>
    @if($template->hasMediaHeader())
        <label>{{ __('Header file') }} ({{ strtolower($template->header_type) }})<input type="file" name="header_file" required></label>
    @endif

    <h3>3. {{ __('Preview, then send') }}</h3>
    @foreach($preview as $p)
        <div class="msg out preview"><div class="muted small">{{ $p->name }} · {{ $p->phone }}</div>{{ $template->body }}</div>
    @endforeach
    <div class="grid2">
        <label>{{ __('Bulk send name') }}<input name="name" required value="{{ old('name', $template->name.' '.now()->format('d M')) }}"></label>
        <label>{{ __('Schedule (your time zone, leave empty to send now)') }}<input type="datetime-local" name="scheduled_at"></label>
    </div>
    @if(request('include_without_opt_in'))
        <label class="inline warn"><input type="checkbox" name="confirm_cold" value="1" required> {{ __('I understand messaging people who did not opt in can get our number restricted. Sends stop automatically if quality drops.') }}</label>
    @endif
    <p class="muted small">{{ __('Meta charges per delivered template by the recipient\'s country and category; check the rate card for your mix.') }}</p>
    <button class="btn primary">{{ __('Send to') }} {{ $audience['sendable']->count() }} {{ __('clients') }}</button>
</form>
@endif
@endsection
@push('scripts')
<script>
document.querySelectorAll('select[name="params[]"]').forEach(s => {
    const o = document.createElement('option'); o.value = ''; o.textContent = 'Fixed text…'; s.appendChild(o);
    s.addEventListener('change', () => {
        if (s.value !== '') return;
        const txt = prompt('Fixed text for this placeholder');
        if (txt) { const opt = document.createElement('option'); opt.value = 'text:' + txt; opt.textContent = 'Text: ' + txt; opt.selected = true; s.appendChild(opt); }
    });
});
</script>
@endpush
