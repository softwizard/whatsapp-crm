@extends('layouts.app')
@section('title', 'New template')
@section('content')
<h1>{{ __('New template') }}</h1>
<form class="card" method="POST" action="{{ route('templates.store') }}" enctype="multipart/form-data">
    @csrf
    <div class="grid2">
        <label>{{ __('Name') }}<input name="name" value="{{ old('name') }}" placeholder="invoice_sent" pattern="[a-z0-9_]+" required><span class="hint">{{ __('lowercase, numbers, underscores') }}</span></label>
        <label>{{ __('Language code') }}<input name="language" value="{{ old('language', 'en') }}" required><span class="hint">en, en_US, ar, ur, es, pt_BR, fr…</span></label>
        <label>{{ __('Category') }}<select name="category">
            <option value="UTILITY" @selected(old('category') === 'UTILITY')>{{ __('Utility: invoices, order updates, reminders') }}</option>
            <option value="MARKETING" @selected(old('category') === 'MARKETING')>{{ __('Marketing: offers, promotions') }}</option>
        </select></label>
        <label>{{ __('Header') }}<select name="header_type" id="header_type">
            <option value="">{{ __('None') }}</option>
            @foreach(['TEXT' => 'Text', 'DOCUMENT' => 'Document (PDF etc.)', 'IMAGE' => 'Image', 'VIDEO' => 'Video'] as $k => $v)<option value="{{ $k }}" @selected(old('header_type') === $k)>{{ __($v) }}</option>@endforeach
        </select></label>
        <label id="header_text_box">{{ __('Header text') }}<input name="header_text" value="{{ old('header_text') }}" maxlength="60"></label>
        <label id="header_file_box">{{ __('Sample file for Meta review') }}<input type="file" name="header_sample"></label>
    </div>
    <label>{{ __('Body') }}<textarea name="body" id="body" rows="5" required placeholder="Hi @{{1}}, your invoice @{{2}} is attached.">{{ old('body') }}</textarea>
        <span class="hint">{{ __('Use') }} @{{1}}, @{{2}}… {{ __('for values filled per client.') }}</span></label>
    <div id="examples"></div>
    <label>{{ __('Footer (optional)') }}<input name="footer" value="{{ old('footer') }}" maxlength="60" placeholder="Reply STOP to opt out"></label>
    <button class="btn primary">{{ __('Submit to Meta') }}</button>
</form>
@endsection
@push('scripts')
<script>
(function () {
    const body = document.getElementById('body'), ex = document.getElementById('examples'), ht = document.getElementById('header_type');
    function params() {
        const n = Math.max(0, ...Array.from(body.value.matchAll(/\{\{(\d+)\}\}/g), m => Number(m[1])));
        const old = Array.from(ex.querySelectorAll('input'), i => i.value);
        ex.innerHTML = '';
        for (let i = 1; i <= n; i++) {
            const l = document.createElement('label');
            l.textContent = 'Sample value for {' + '{' + i + '}' + '}';
            const input = document.createElement('input');
            input.name = 'examples[]'; input.required = true; input.value = old[i - 1] || '';
            l.appendChild(input); ex.appendChild(l);
        }
    }
    function header() {
        document.getElementById('header_text_box').hidden = ht.value !== 'TEXT';
        document.getElementById('header_file_box').hidden = !['DOCUMENT', 'IMAGE', 'VIDEO'].includes(ht.value);
    }
    body.addEventListener('input', params); ht.addEventListener('change', header); params(); header();
})();
</script>
@endpush
