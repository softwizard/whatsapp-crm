<?php

namespace App\Http\Controllers;

use App\Models\MessageTemplate;
use App\Services\WhatsApp\CloudApiClient;
use App\Services\WhatsApp\WhatsAppException;
use Illuminate\Http\Request;

class TemplateController extends Controller
{
    public function index()
    {
        return view('templates.index', ['templates' => MessageTemplate::orderBy('name')->get()]);
    }

    public function create()
    {
        return view('templates.create');
    }

    public function store(Request $request)
    {
        $workspace = $request->user()->workspace;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'language' => 'required|string|max:15',
            'category' => 'required|in:MARKETING,UTILITY',
            'header_type' => 'nullable|in:TEXT,DOCUMENT,IMAGE,VIDEO',
            'header_text' => 'nullable|required_if:header_type,TEXT|string|max:60',
            'header_sample' => 'nullable|required_if:header_type,DOCUMENT,IMAGE,VIDEO|file|max:16384',
            'body' => 'required|string|max:1024',
            'examples' => 'nullable|array',
            'examples.*' => 'required|string|max:200',
            'footer' => 'nullable|string|max:60',
        ], ['name.regex' => 'Use lowercase letters, numbers and underscores only.']);

        $template = new MessageTemplate($data);
        $paramCount = $template->bodyParamCount();
        $examples = array_values($data['examples'] ?? []);
        if (count($examples) < $paramCount) {
            return back()->withErrors(['examples' => "Give a sample value for each of the {$paramCount} placeholders."])->withInput();
        }

        $components = [];
        try {
            $client = CloudApiClient::for($workspace);
            if (($data['header_type'] ?? null) === 'TEXT') {
                $components[] = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $data['header_text']];
            } elseif (! empty($data['header_type'])) {
                $file = $request->file('header_sample');
                $handle = $client->uploadTemplateSample($file->getRealPath(), $file->getMimeType());
                $components[] = ['type' => 'HEADER', 'format' => $data['header_type'], 'example' => ['header_handle' => [$handle]]];
            }
            $body = ['type' => 'BODY', 'text' => $data['body']];
            if ($paramCount) {
                $body['example'] = ['body_text' => [array_slice($examples, 0, $paramCount)]];
            }
            $components[] = $body;
            if (! empty($data['footer'])) {
                $components[] = ['type' => 'FOOTER', 'text' => $data['footer']];
            }

            $result = $client->createTemplate([
                'name' => $data['name'],
                'language' => $data['language'],
                'category' => $data['category'],
                'components' => $components,
            ]);
        } catch (WhatsAppException $e) {
            return back()->withErrors(['name' => 'Meta refused the template: '.$e->getMessage()])->withInput();
        }

        MessageTemplate::create(array_merge($data, [
            'meta_template_id' => $result['id'] ?? null,
            'status' => $result['status'] ?? 'PENDING',
            'category' => $result['category'] ?? $data['category'],
            'components' => $components,
        ]));

        return redirect()->route('templates.index')->with('status', 'Submitted to Meta for review. Status updates arrive automatically.');
    }

    /** Pull every template from Meta, including ones made in WhatsApp Manager. */
    public function sync(Request $request)
    {
        $workspace = $request->user()->workspace;
        try {
            $remote = CloudApiClient::for($workspace)->listTemplates();
        } catch (WhatsAppException $e) {
            return back()->withErrors(['sync' => $e->getMessage()]);
        }

        foreach ($remote as $t) {
            $components = collect($t['components'] ?? []);
            $header = $components->firstWhere('type', 'HEADER');
            MessageTemplate::updateOrCreate(
                ['workspace_id' => $workspace->id, 'name' => $t['name'], 'language' => $t['language']],
                [
                    'meta_template_id' => $t['id'],
                    'category' => $t['category'],
                    'status' => $t['status'],
                    'header_type' => $header['format'] ?? null,
                    'header_text' => $header['text'] ?? null,
                    'body' => $components->firstWhere('type', 'BODY')['text'] ?? '',
                    'footer' => $components->firstWhere('type', 'FOOTER')['text'] ?? null,
                    'components' => $t['components'] ?? [],
                    'rejection_reason' => ($t['rejected_reason'] ?? 'NONE') !== 'NONE' ? $t['rejected_reason'] : null,
                ],
            );
        }

        return back()->with('status', 'Synced '.count($remote).' templates from Meta.');
    }
}
