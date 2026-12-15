<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Services\Messaging\Outbox;
use App\Services\Messaging\SendNotAllowed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MessageController extends Controller
{
    public function store(Request $request, Contact $contact, Outbox $outbox)
    {
        $data = $request->validate([
            'kind' => 'required|in:text,file,template',
            'body' => 'nullable|required_if:kind,text|string|max:4096',
            'file' => 'nullable|required_if:kind,file|file|max:102400',
            'caption' => 'nullable|string|max:1024',
            'template_id' => 'nullable|required_if:kind,template|integer',
            'params' => 'nullable|array',
            'params.*' => 'nullable|string|max:1024',
            'header_file' => 'nullable|file|max:102400',
            'confirm_cold' => 'nullable|boolean',
        ]);

        try {
            match ($data['kind']) {
                'text' => $outbox->text($contact, $request->user(), $data['body']),
                'file' => $outbox->file($contact, $request->user(), $request->file('file'), $data['caption'] ?? null),
                'template' => $this->sendTemplate($request, $contact, $outbox, $data),
            };
        } catch (SendNotAllowed $e) {
            return back()->withErrors(['send' => $e->getMessage()])->withInput();
        }

        return redirect()->route('contacts.show', $contact)->withFragment('bottom');
    }

    private function sendTemplate(Request $request, Contact $contact, Outbox $outbox, array $data): void
    {
        $template = MessageTemplate::findOrFail($data['template_id']);
        $header = null;
        if ($file = $request->file('header_file')) {
            $header = [
                'path' => $file->store("workspaces/{$contact->workspace_id}/outbound"),
                'filename' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
            ];
        }
        $params = array_values($data['params'] ?? []);
        $outbox->template($contact, $request->user(), $template, $params, $header, allowWithoutOptIn: (bool) ($data['confirm_cold'] ?? false));
    }

    /** Lightweight polling endpoint for the open chat: messages after a given id plus status changes. */
    public function poll(Request $request, Contact $contact)
    {
        $after = (int) $request->query('after', 0);
        $messages = $contact->messages()->with('user')->where('id', '>', $after)->oldest()->get();
        $statuses = $contact->messages()->where('direction', 'out')->latest()->limit(50)->get(['id', 'status', 'error_message']);
        if ($contact->unread_count) {
            $contact->forceFill(['unread_count' => 0])->save();
        }

        return response()->json([
            'html' => $messages->map(fn ($m) => view('contacts._message', ['m' => $m])->render())->implode(''),
            'last_id' => $messages->last()?->id ?? $after,
            'statuses' => $statuses,
            'window_open' => $contact->fresh()->serviceWindowOpen(),
        ]);
    }

    public function file(Message $message)
    {
        abort_unless($message->media_path && Storage::exists($message->media_path), 404, 'File not available yet.');

        return Storage::download($message->media_path, $message->media_filename ?? basename($message->media_path));
    }
}
