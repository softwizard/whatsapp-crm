<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function index(Request $request)
    {
        $conversations = Contact::whereHas('messages')
            ->when($request->boolean('mine'), fn ($q) => $q->where('owner_id', $request->user()->id))
            ->when($request->input('tag'), fn ($q, $tag) => $q->whereJsonContains('tags', $tag))
            ->when($request->boolean('unread'), fn ($q) => $q->where('unread_count', '>', 0))
            ->withMax('messages', 'created_at')
            ->with(['messages' => fn ($q) => $q->latest()->limit(1)])
            ->orderByDesc('messages_max_created_at')
            ->paginate(50)->withQueryString();

        return view('inbox', ['conversations' => $conversations, 'workspace' => $request->user()->workspace]);
    }
}
