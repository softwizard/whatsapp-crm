<div class="msg {{ $m->direction }}" data-id="{{ $m->id }}">
    @if($m->type === 'template')<div class="tag">{{ __('Template') }}: {{ $m->template_name }}</div>@endif
    @if($m->isMedia() || ($m->type === 'template' && $m->media_filename))
        <div class="file">
            📎 @if($m->media_path)<a href="{{ route('messages.file', $m) }}">{{ $m->media_filename ?? ucfirst($m->type) }}</a>@else{{ $m->media_filename ?? ucfirst($m->type) }} <span class="muted">({{ __('downloading…') }})</span>@endif
        </div>
    @endif
    @if($m->body)<div class="body">{!! nl2br(e($m->body)) !!}</div>@endif
    <div class="meta">
        {{ $m->created_at->timezone(auth()->user()->workspace->timezone)->format('d M H:i') }}
        @if($m->direction === 'out')
            · {{ $m->user?->name ?? ($m->campaign_id ? __('Bulk send') : '') }}
            · <span class="status s-{{ $m->status }}" data-status-for="{{ $m->id }}">{{ $m->status }}</span>
            @if($m->status === 'failed')<div class="error">{{ $m->error_message }}</div>@endif
        @endif
    </div>
</div>
