@extends('layouts.app')
@section('title', $contact->name)
@section('content')
<div class="client">
    <aside class="card">
        <h2>{{ $contact->name }}</h2>
        <div>{{ $contact->phone }} @if($contact->country_code)<span class="muted">({{ $contact->country_code }})</span>@endif</div>
        @if($contact->company)<div>{{ $contact->company }}</div>@endif
        @if($contact->email)<div>{{ $contact->email }}</div>@endif
        <div>{{ __('Status') }}: {{ $contact->status ?? '—' }}</div>
        <div>@foreach($contact->tags ?? [] as $t)<span class="chip">{{ $t }}</span>@endforeach</div>
        @foreach($workspace->customFields() as $f)
            <div>{{ $f['label'] }}: {{ data_get($contact->custom_fields, $f['key']) ?? '—' }}</div>
        @endforeach
        <hr>
        <h3>{{ __('Consent') }}</h3>
        @if($contact->hasOptedOut())
            <p class="pill red">{{ __('Opted out on') }} {{ $contact->opted_out_at->format('d M Y') }}</p>
            <p class="muted small">{{ __('No messages can be sent. They can reply START to opt back in.') }}</p>
        @elseif($contact->hasOptedIn())
            <p class="pill green">{{ __('Opted in') }} · {{ \App\Http\Controllers\ContactController::OPT_IN_SOURCES[$contact->opt_in_source] ?? $contact->opt_in_source }} · {{ $contact->opted_in_at->format('d M Y') }}</p>
        @else
            <p class="pill red">{{ __('No opt-in recorded') }}</p>
            <form method="POST" action="{{ route('contacts.opt-in', $contact) }}">
                @csrf
                <select name="opt_in_source">@foreach(\App\Http\Controllers\ContactController::OPT_IN_SOURCES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
                <button class="btn small">{{ __('Record opt-in') }}</button>
            </form>
        @endif
        <hr>
        @if($contact->notes)<h3>{{ __('Notes') }}</h3><p>{!! nl2br(e($contact->notes)) !!}</p>@endif
        <a class="btn" href="{{ route('contacts.edit', $contact) }}">{{ __('Edit') }}</a>
    </aside>

    <section class="chatpane card">
        <div class="tabs">
            <button class="tab on" data-tab="chat">{{ __('Chat') }}</button>
            <button class="tab" data-tab="files">{{ __('Files') }}</button>
            <span class="right" id="window-state">
                @if($contact->serviceWindowOpen())
                    <span class="pill green">{{ __('Window open, closes') }} {{ $contact->serviceWindowClosesAt()->diffForHumans() }}</span>
                @else
                    <span class="pill grey">{{ __('24h window closed: templates only') }}</span>
                @endif
            </span>
        </div>

        <div class="tabpane" id="tab-chat">
            <div class="chat" id="chat" data-poll="{{ route('messages.poll', $contact) }}" data-last="{{ $messages->last()?->id ?? 0 }}">
                @foreach($messages as $m) @include('contacts._message', ['m' => $m]) @endforeach
                <div id="bottom"></div>
            </div>

            @unless($contact->hasOptedOut())
            <div class="composer">
                <div class="tabs small">
                    @if($contact->serviceWindowOpen())
                        <button class="ctab on" data-kind="text">{{ __('Message') }}</button>
                        <button class="ctab" data-kind="file">{{ __('File') }}</button>
                    @endif
                    <button @class(['ctab', 'on' => ! $contact->serviceWindowOpen()]) data-kind="template">{{ __('Template') }}</button>
                </div>
                @if($contact->serviceWindowOpen())
                <form method="POST" action="{{ route('messages.store', $contact) }}" class="kind kind-text">
                    @csrf <input type="hidden" name="kind" value="text">
                    <textarea name="body" rows="2" placeholder="{{ __('Type a message') }}" required>{{ old('body') }}</textarea>
                    <button class="btn primary">{{ __('Send') }}</button>
                </form>
                <form method="POST" action="{{ route('messages.store', $contact) }}" enctype="multipart/form-data" class="kind kind-file" hidden>
                    @csrf <input type="hidden" name="kind" value="file">
                    <input type="file" name="file" required accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.jpg,.jpeg,.png,.mp4,.3gp,.mp3,.aac,.amr,.ogg,.m4a">
                    <input name="caption" placeholder="{{ __('Caption (optional)') }}">
                    <span class="hint">{{ __('Documents up to 100 MB, images 5 MB, video and audio 16 MB.') }}</span>
                    <button class="btn primary">{{ __('Send file') }}</button>
                </form>
                @endif
                <form method="POST" action="{{ route('messages.store', $contact) }}" enctype="multipart/form-data" class="kind kind-template" @if($contact->serviceWindowOpen()) hidden @endif>
                    @csrf <input type="hidden" name="kind" value="template">
                    @if($templates->isEmpty())
                        <p class="muted">{{ __('No approved templates yet.') }} <a href="{{ route('templates.index') }}">{{ __('Templates') }}</a></p>
                    @else
                    <select name="template_id" id="tpl-select" required>
                        <option value="">{{ __('Pick a template') }}</option>
                        @foreach($templates as $t)
                            <option value="{{ $t->id }}" data-body="{{ $t->body }}" data-params="{{ $t->bodyParamCount() }}" data-header="{{ $t->hasMediaHeader() ? strtolower($t->header_type) : '' }}">{{ $t->name }} ({{ $t->language }}, {{ strtolower($t->category) }})</option>
                        @endforeach
                    </select>
                    <div id="tpl-body" class="muted"></div>
                    <div id="tpl-params"></div>
                    <label id="tpl-header" hidden>{{ __('Header file') }}<input type="file" name="header_file"></label>
                    @unless($contact->hasOptedIn())
                        <label class="inline warn"><input type="checkbox" name="confirm_cold" value="1"> {{ __('This client has no recorded opt-in. I accept that messaging them risks reports and limits on our number.') }}</label>
                    @endunless
                    <button class="btn primary">{{ __('Send template') }}</button>
                    @endif
                </form>
            </div>
            @endunless
        </div>

        <div class="tabpane" id="tab-files" hidden>
            <table class="table">
                <thead><tr><th>{{ __('File') }}</th><th>{{ __('Direction') }}</th><th>{{ __('Date') }}</th></tr></thead>
                @forelse($messages->filter(fn ($m) => $m->media_filename || $m->isMedia()) as $m)
                    <tr><td>@if($m->media_path)<a href="{{ route('messages.file', $m) }}">{{ $m->media_filename ?? ucfirst($m->type) }}</a>@else{{ $m->media_filename ?? ucfirst($m->type) }}@endif</td>
                        <td>{{ $m->direction === 'in' ? __('Received') : __('Sent') }}</td>
                        <td>{{ $m->created_at->timezone($workspace->timezone)->format('d M Y H:i') }}</td></tr>
                @empty
                    <tr><td colspan="3" class="muted">{{ __('No files yet.') }}</td></tr>
                @endforelse
            </table>
        </div>
    </section>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/chat.js') }}"></script>
@endpush
