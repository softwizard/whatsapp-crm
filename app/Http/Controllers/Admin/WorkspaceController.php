<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** For the CRM's seller only: every business, its connection and volume, and suspend/resume. */
class WorkspaceController extends Controller
{
    public function index()
    {
        $volume = Message::where('direction', 'out')->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('workspace_id, count(*) as c')->groupBy('workspace_id')->pluck('c', 'workspace_id');

        return view('admin.workspaces', [
            'workspaces' => Workspace::withCount('users', 'contacts')->orderBy('name')->get(),
            'volume' => $volume,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'timezone' => 'required|timezone',
            'admin_name' => 'required|string|max:255',
            'admin_email' => 'required|email|unique:users,email',
            'admin_password' => 'required|string|min:10',
            'max_seats' => 'required|integer|min:1',
            'max_contacts' => 'required|integer|min:1',
            'max_bulk_sends_per_month' => 'required|integer|min:0',
        ]);

        DB::transaction(function () use ($data) {
            $workspace = Workspace::create([
                'name' => $data['name'],
                'timezone' => $data['timezone'],
                'max_seats' => $data['max_seats'],
                'max_contacts' => $data['max_contacts'],
                'max_bulk_sends_per_month' => $data['max_bulk_sends_per_month'],
            ]);
            User::create([
                'workspace_id' => $workspace->id,
                'name' => $data['admin_name'],
                'email' => $data['admin_email'],
                'password' => $data['admin_password'],
                'role' => 'admin',
            ]);
        });

        return back()->with('status', 'Workspace created. Send the admin their login.');
    }

    public function toggle(Workspace $workspace)
    {
        $workspace->update(['status' => $workspace->status === 'active' ? 'suspended' : 'active']);

        return back()->with('status', "{$workspace->name} is now {$workspace->status}.");
    }
}
