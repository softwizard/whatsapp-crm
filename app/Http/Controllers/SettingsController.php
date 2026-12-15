<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Services\WhatsApp\EmbeddedSignup;
use App\Services\WhatsApp\WhatsAppException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function show(Request $request)
    {
        $workspace = $request->user()->workspace;

        return view('settings', [
            'workspace' => $workspace,
            'users' => User::where('workspace_id', $workspace->id)->orderBy('name')->get(),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'timezone' => ['required', Rule::in(\DateTimeZone::listIdentifiers())],
            'currency' => 'required|string|size:3',
            'opt_out_keywords' => 'required|string|max:500',
            'contact_statuses' => 'required|string|max:500',
            'custom_fields' => 'nullable|string|max:1000',
            'daily_cold_send_cap' => 'required|integer|min:0|max:10000',
        ]);

        $split = fn (string $s) => array_values(array_unique(array_filter(array_map('trim', explode(',', $s)))));
        $request->user()->workspace->update([
            'name' => $data['name'],
            'timezone' => $data['timezone'],
            'currency' => strtoupper($data['currency']),
            'opt_out_keywords' => array_map('strtoupper', $split($data['opt_out_keywords'])),
            'contact_statuses' => $split($data['contact_statuses']),
            'custom_fields' => array_map(fn ($label) => ['key' => Str::snake($label), 'label' => $label], $split($data['custom_fields'] ?? '')),
            'daily_cold_send_cap' => $data['daily_cold_send_cap'],
        ]);

        return back()->with('status', 'Settings saved.');
    }

    /** Called by the Embedded Signup popup's JavaScript once the business finishes Meta's flow. */
    public function connectWhatsApp(Request $request, EmbeddedSignup $signup)
    {
        $data = $request->validate([
            'code' => 'required|string',
            'waba_id' => 'required|string|regex:/^\d+$/',
            'phone_number_id' => 'required|string|regex:/^\d+$/',
        ]);

        $workspace = $request->user()->workspace;
        $taken = Workspace::where('phone_number_id', $data['phone_number_id'])->whereKeyNot($workspace->id)->exists();
        if ($taken) {
            return response()->json(['message' => 'This number is already connected to another workspace.'], 422);
        }

        try {
            $signup->complete($workspace, $data['code'], $data['waba_id'], $data['phone_number_id']);
        } catch (WhatsAppException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Connected '.$workspace->display_phone_number]);
    }

    public function addUser(Request $request)
    {
        $workspace = $request->user()->workspace;
        if (User::where('workspace_id', $workspace->id)->count() >= $workspace->max_seats) {
            return back()->withErrors(['email' => "Your plan allows {$workspace->max_seats} team members."]);
        }
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'role' => 'required|in:admin,agent',
            'password' => 'required|string|min:10',
        ]);
        User::create($data + ['workspace_id' => $workspace->id]);

        return back()->with('status', 'Team member added. Share the password with them securely.');
    }

    public function removeUser(Request $request, User $user)
    {
        abort_unless($user->workspace_id === $request->user()->workspace_id, 404);
        abort_if($user->is($request->user()), 422, 'You cannot remove yourself.');
        $user->delete();

        return back()->with('status', 'Team member removed.');
    }
}
