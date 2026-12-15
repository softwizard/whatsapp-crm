<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
{
    public const OPT_IN_SOURCES = ['manual' => 'Told us in person / by phone', 'form' => 'Website form', 'qr' => 'QR code or wa.me link', 'ad' => 'Click-to-WhatsApp ad', 'imported' => 'Imported list with consent', 'inbound' => 'Messaged us first'];

    public function index(Request $request)
    {
        $filters = $request->only('q', 'status', 'tags', 'owner_id');
        $contacts = Contact::filter($filters)->latest('last_contacted_at')->latest()->paginate(50)->withQueryString();

        return view('contacts.index', [
            'contacts' => $contacts,
            'filters' => $filters,
            'workspace' => $request->user()->workspace,
            'allTags' => $this->allTags(),
        ]);
    }

    public function create(Request $request)
    {
        return view('contacts.form', ['contact' => new Contact, 'workspace' => $request->user()->workspace, 'users' => User::where('workspace_id', $request->user()->workspace_id)->get()]);
    }

    public function store(Request $request)
    {
        $workspace = $request->user()->workspace;
        if (Contact::count() >= $workspace->max_contacts) {
            return back()->withErrors(['name' => 'Your plan allows '.$workspace->max_contacts.' contacts.']);
        }
        $contact = Contact::create($this->validated($request));

        return redirect()->route('contacts.show', $contact)->with('status', 'Contact added.');
    }

    public function show(Request $request, Contact $contact)
    {
        if ($contact->unread_count) {
            $contact->forceFill(['unread_count' => 0])->save();
        }

        return view('contacts.show', [
            'contact' => $contact,
            'messages' => $contact->messages()->with('user')->oldest()->get(),
            'templates' => MessageTemplate::where('status', 'APPROVED')->orderBy('name')->get(),
            'workspace' => $request->user()->workspace,
        ]);
    }

    public function edit(Request $request, Contact $contact)
    {
        return view('contacts.form', ['contact' => $contact, 'workspace' => $request->user()->workspace, 'users' => User::where('workspace_id', $request->user()->workspace_id)->get()]);
    }

    public function update(Request $request, Contact $contact)
    {
        $contact->update($this->validated($request, $contact));

        return redirect()->route('contacts.show', $contact)->with('status', 'Saved.');
    }

    public function destroy(Contact $contact)
    {
        $contact->delete();

        return redirect()->route('contacts.index')->with('status', 'Contact and its messages deleted.');
    }

    public function recordOptIn(Request $request, Contact $contact)
    {
        $data = $request->validate(['opt_in_source' => 'required|in:'.implode(',', array_keys(self::OPT_IN_SOURCES))]);
        $contact->update(['opted_in_at' => now(), 'opt_in_source' => $data['opt_in_source'], 'opted_out_at' => null]);

        return back()->with('status', 'Opt-in recorded.');
    }

    public function importForm(Request $request)
    {
        return view('contacts.import', ['workspace' => $request->user()->workspace]);
    }

    /**
     * CSV columns (header row, case-insensitive): name, phone, company, email, status,
     * tags (separated by ;), opted_in (yes/no), plus any custom field key.
     */
    public function import(Request $request)
    {
        $data = $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:10240',
            'default_country' => 'nullable|string|size:2',
            'consent_confirmed' => 'nullable|boolean',
        ]);
        $workspace = $request->user()->workspace;
        $customKeys = collect($workspace->customFields())->pluck('key')->all();

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = array_map(fn ($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\xEF\xBB\xBF")), fgetcsv($handle) ?: []);
        if (! in_array('phone', $header, true)) {
            throw ValidationException::withMessages(['file' => 'The CSV needs a "phone" column.']);
        }

        $created = $updated = 0;
        $errors = [];
        $line = 1;
        $remaining = $workspace->max_contacts - Contact::count();
        while (($row = fgetcsv($handle)) !== false) {
            $line++;
            $r = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), ''));
            $phone = Phone::parse($r['phone'] ?? '', $data['default_country'] ?? null);
            if (! $phone) {
                $errors[] = "Line {$line}: invalid phone \"".($r['phone'] ?? '').'"';

                continue;
            }

            $attributes = array_filter([
                'name' => trim($r['name'] ?? '') ?: $phone['e164'],
                'country_code' => $phone['region'],
                'company' => $r['company'] ?? null,
                'email' => $r['email'] ?? null,
                'status' => $r['status'] ?? null,
                'tags' => isset($r['tags']) && $r['tags'] !== '' ? array_values(array_filter(array_map('trim', explode(';', $r['tags'])))) : null,
                'custom_fields' => array_filter(array_intersect_key($r, array_flip($customKeys))) ?: null,
            ], fn ($v) => $v !== null && $v !== '');

            $optedIn = in_array(strtolower(trim($r['opted_in'] ?? '')), ['yes', 'y', '1', 'true'], true) || ! empty($data['consent_confirmed']);

            $contact = Contact::where('phone', $phone['e164'])->first();
            if ($contact) {
                $contact->update($attributes);
                $updated++;
            } else {
                if ($remaining-- <= 0) {
                    $errors[] = "Line {$line}: plan limit of {$workspace->max_contacts} contacts reached.";

                    break;
                }
                $contact = Contact::create($attributes + ['phone' => $phone['e164'], 'status' => $workspace->statuses()[0] ?? null]);
                $created++;
            }
            if ($optedIn && ! $contact->hasOptedIn() && ! $contact->hasOptedOut()) {
                $contact->update(['opted_in_at' => now(), 'opt_in_source' => 'imported']);
            }
        }
        fclose($handle);

        return redirect()->route('contacts.index')
            ->with('status', "Imported: {$created} new, {$updated} updated.")
            ->with('import_errors', array_slice($errors, 0, 50));
    }

    public function export(Request $request): StreamedResponse
    {
        $customKeys = collect($request->user()->workspace->customFields())->pluck('key')->all();

        return response()->streamDownload(function () use ($customKeys) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_merge(['name', 'phone', 'company', 'email', 'status', 'tags', 'opted_in', 'opt_in_source', 'opted_out'], $customKeys));
            Contact::orderBy('id')->chunk(500, function ($contacts) use ($out, $customKeys) {
                foreach ($contacts as $c) {
                    fputcsv($out, array_merge([
                        $c->name, $c->phone, $c->company, $c->email, $c->status, implode(';', $c->tags ?? []),
                        $c->hasOptedIn() ? 'yes' : 'no', $c->opt_in_source, $c->hasOptedOut() ? 'yes' : 'no',
                    ], array_map(fn ($k) => data_get($c->custom_fields, $k), $customKeys)));
                }
            });
            fclose($out);
        }, 'contacts-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function validated(Request $request, ?Contact $contact = null): array
    {
        $workspace = $request->user()->workspace;
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:30',
            'default_country' => 'nullable|string|size:2',
            'company' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'status' => 'nullable|in:'.implode(',', $workspace->statuses()),
            'tags' => 'nullable|string|max:500',
            'owner_id' => 'nullable|exists:users,id,workspace_id,'.$workspace->id,
            'notes' => 'nullable|string|max:10000',
            'custom' => 'nullable|array',
        ]);

        $phone = Phone::parse($data['phone'], $data['default_country'] ?? null);
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid number with country code, e.g. +44 7700 900123.']);
        }
        $duplicate = Contact::where('phone', $phone['e164'])->when($contact, fn ($q) => $q->whereKeyNot($contact->id))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['phone' => 'A contact with this number already exists.']);
        }

        $customKeys = collect($workspace->customFields())->pluck('key')->all();

        return [
            'name' => $data['name'],
            'phone' => $phone['e164'],
            'country_code' => $phone['region'],
            'company' => $data['company'] ?? null,
            'email' => $data['email'] ?? null,
            'status' => $data['status'] ?? null,
            'tags' => array_values(array_filter(array_map('trim', explode(',', $data['tags'] ?? '')))),
            'owner_id' => $data['owner_id'] ?? null,
            'notes' => $data['notes'] ?? null,
            'custom_fields' => array_intersect_key($data['custom'] ?? [], array_flip($customKeys)),
        ];
    }

    private function allTags(): array
    {
        return Contact::whereNotNull('tags')->pluck('tags')->flatten()->unique()->sort()->values()->all();
    }
}
