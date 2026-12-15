<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Services\Messaging\CampaignRunner;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class CampaignController extends Controller
{
    public function index()
    {
        return view('campaigns.index', ['campaigns' => Campaign::with('template')->latest()->paginate(30)]);
    }

    public function create(Request $request, CampaignRunner $runner)
    {
        $workspace = $request->user()->workspace;
        $filters = $request->only('status', 'tags');
        $template = $request->filled('template_id') ? MessageTemplate::where('status', 'APPROVED')->find($request->template_id) : null;
        $audience = $runner->audience($workspace, $filters, $request->boolean('include_without_opt_in'));

        return view('campaigns.create', [
            'workspace' => $workspace,
            'templates' => MessageTemplate::where('status', 'APPROVED')->orderBy('name')->get(),
            'template' => $template,
            'filters' => $filters,
            'audience' => $audience,
            'preview' => $audience['sendable']->take(3),
            'allTags' => Contact::whereNotNull('tags')->pluck('tags')->flatten()->unique()->sort()->values(),
            'capacity' => $runner->remainingDailyCapacity($workspace),
        ]);
    }

    public function store(Request $request, CampaignRunner $runner)
    {
        $workspace = $request->user()->workspace;
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'template_id' => 'required|integer',
            'status' => 'nullable|string',
            'tags' => 'nullable|array',
            'params' => 'nullable|array',
            'params.*' => ['required', 'string', 'regex:/^(field|text):.+$/'],
            'header_file' => 'nullable|file|max:102400',
            'include_without_opt_in' => 'nullable|boolean',
            'confirm_cold' => 'nullable|accepted_if:include_without_opt_in,1',
            'scheduled_at' => 'nullable|date|after:now',
        ], ['confirm_cold.accepted_if' => 'Tick the box to confirm you accept the risk of messaging contacts without opt-in.']);

        $template = MessageTemplate::where('status', 'APPROVED')->findOrFail($data['template_id']);
        if (count($data['params'] ?? []) < $template->bodyParamCount()) {
            return back()->withErrors(['params' => 'Fill every placeholder.'])->withInput();
        }
        if ($template->hasMediaHeader() && ! $request->hasFile('header_file')) {
            return back()->withErrors(['header_file' => 'This template needs a file in its header.'])->withInput();
        }

        $monthly = Message::whereNotNull('campaign_id')->where('created_at', '>=', now()->startOfMonth())->count();
        if ($monthly >= $workspace->max_bulk_sends_per_month) {
            return back()->withErrors(['name' => 'Monthly bulk-send limit of your plan reached.'])->withInput();
        }

        $file = $request->file('header_file');
        $campaign = Campaign::create([
            'message_template_id' => $template->id,
            'created_by' => $request->user()->id,
            'name' => $data['name'],
            'filters' => array_filter(['status' => $data['status'] ?? null, 'tags' => $data['tags'] ?? null]),
            'param_mapping' => array_values($data['params'] ?? []),
            'media_path' => $file?->store("workspaces/{$workspace->id}/campaigns"),
            'media_filename' => $file?->getClientOriginalName(),
            'include_without_opt_in' => (bool) ($data['include_without_opt_in'] ?? false),
            'status' => ! empty($data['scheduled_at']) ? 'scheduled' : 'draft',
            'scheduled_at' => ! empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at'], $workspace->timezone)->utc() : null,
        ]);

        if ($campaign->status === 'draft') {
            $runner->start($campaign);
        }

        return redirect()->route('campaigns.show', $campaign);
    }

    public function show(Campaign $campaign)
    {
        return view('campaigns.show', [
            'campaign' => $campaign->load('template'),
            'counts' => $campaign->statusCounts(),
            'failed' => $campaign->messages()->with('contact')->where('status', 'failed')->limit(200)->get(),
        ]);
    }

    public function pause(Campaign $campaign)
    {
        if (in_array($campaign->status, ['running', 'scheduled'], true)) {
            $campaign->update(['status' => 'paused', 'pause_reason' => 'Paused by '.auth()->user()->name]);
        }

        return back();
    }

    public function resume(Campaign $campaign, CampaignRunner $runner)
    {
        if ($campaign->status === 'paused') {
            $campaign->update(['status' => $campaign->started_at ? 'running' : 'scheduled', 'pause_reason' => null]);
            $runner->dispatchBatch($campaign->fresh());
        }

        return back();
    }

    public function retryFailed(Campaign $campaign, CampaignRunner $runner)
    {
        $campaign->messages()->where('status', 'failed')->update([
            'status' => 'queued', 'dispatched_at' => null, 'error_code' => null, 'error_message' => null,
        ]);
        $campaign->update(['status' => 'running', 'completed_at' => null]);
        $runner->dispatchBatch($campaign->fresh());

        return back()->with('status', 'Failed messages re-queued.');
    }
}
