<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Message;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_only_see_their_own_workspace(): void
    {
        $a = Workspace::factory()->connected()->create();
        $b = Workspace::factory()->connected()->create();
        $userA = User::factory()->create(['workspace_id' => $a->id, 'role' => 'admin']);
        $mine = Contact::factory()->for($a)->create(['name' => 'Mine']);
        $theirs = Contact::factory()->for($b)->create(['name' => 'Theirs']);
        $theirMessage = Message::create(['workspace_id' => $b->id, 'contact_id' => $theirs->id, 'direction' => 'in', 'type' => 'document', 'status' => 'received', 'media_path' => 'x.pdf']);

        $this->actingAs($userA)->get(route('contacts.index'))->assertOk()->assertSee('Mine')->assertDontSee('Theirs');
        $this->actingAs($userA)->get(route('contacts.show', $theirs))->assertNotFound();
        $this->actingAs($userA)->get(route('messages.file', $theirMessage))->assertNotFound();
        $this->actingAs($userA)->post(route('messages.store', $theirs), ['kind' => 'text', 'body' => 'x'])->assertNotFound();
        $this->actingAs($userA)->get(route('contacts.show', $mine))->assertOk();
    }

    public function test_same_phone_can_exist_in_two_workspaces(): void
    {
        $a = Workspace::factory()->create();
        $b = Workspace::factory()->create();
        Contact::factory()->for($a)->create(['phone' => '+971501234567']);
        Contact::factory()->for($b)->create(['phone' => '+971501234567']);
        $this->assertSame(2, Contact::count());
    }

    public function test_suspended_workspace_is_logged_out(): void
    {
        $w = Workspace::factory()->create(['status' => 'suspended']);
        $u = User::factory()->create(['workspace_id' => $w->id]);
        $this->actingAs($u)->get(route('inbox'))->assertRedirect(route('login'));
    }

    public function test_agents_cannot_open_settings(): void
    {
        $w = Workspace::factory()->create();
        $agent = User::factory()->create(['workspace_id' => $w->id, 'role' => 'agent']);
        $this->actingAs($agent)->get(route('settings'))->assertForbidden();
    }

    public function test_only_super_admin_sees_workspaces_screen(): void
    {
        $w = Workspace::factory()->create();
        $admin = User::factory()->create(['workspace_id' => $w->id, 'role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.workspaces.index'))->assertForbidden();

        $seller = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($seller)->get(route('admin.workspaces.index'))->assertOk()->assertSee($w->name);
        $this->actingAs($seller)->post(route('admin.workspaces.store'), [
            'name' => 'Acme Realty', 'timezone' => 'Asia/Dubai', 'admin_name' => 'Sara', 'admin_email' => 'sara@acme.test',
            'admin_password' => 'a-long-password', 'max_seats' => 3, 'max_contacts' => 1000, 'max_bulk_sends_per_month' => 5000,
        ])->assertSessionHasNoErrors();
        $this->assertTrue(User::where('email', 'sara@acme.test')->where('role', 'admin')->exists());
    }
}
