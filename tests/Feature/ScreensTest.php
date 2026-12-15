<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every screen renders for a workspace admin with realistic data. */
class ScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_screens_render(): void
    {
        config(['whatsapp.app_id' => '123', 'whatsapp.embedded_signup_config_id' => '456']);
        $w = Workspace::factory()->connected()->create(['custom_fields' => [['key' => 'plot_no', 'label' => 'Plot no']]]);
        $admin = User::factory()->create(['workspace_id' => $w->id, 'role' => 'admin']);
        $t = MessageTemplate::factory()->for($w)->create(['header_type' => 'DOCUMENT']);
        $c = Contact::factory()->for($w)->windowOpen()->create(['tags' => ['paid']]);
        Message::create(['workspace_id' => $w->id, 'contact_id' => $c->id, 'direction' => 'in', 'type' => 'text', 'body' => 'Hello <b>', 'status' => 'received']);
        Message::create(['workspace_id' => $w->id, 'contact_id' => $c->id, 'direction' => 'out', 'type' => 'document', 'media_filename' => 'a.pdf', 'status' => 'failed', 'error_message' => 'Nope']);
        $campaign = Campaign::create(['workspace_id' => $w->id, 'message_template_id' => $t->id, 'name' => 'Promo', 'status' => 'paused', 'pause_reason' => 'Quality']);

        $this->get(route('login'))->assertOk();
        $this->actingAs($admin);
        $this->get(route('inbox'))->assertOk()->assertSee($c->name)->assertSee('Open');
        $this->get(route('contacts.index'))->assertOk();
        $this->get(route('contacts.create'))->assertOk()->assertSee('Plot no');
        $this->get(route('contacts.show', $c))->assertOk()->assertSee('Hello &lt;b&gt;', false)->assertSee('Nope');
        $this->get(route('contacts.edit', $c))->assertOk();
        $this->get(route('contacts.import'))->assertOk();
        $this->get(route('contacts.export'))->assertOk();
        $this->getJson(route('messages.poll', $c).'?after=0')->assertOk()->assertJsonPath('window_open', true);
        $this->get(route('templates.index'))->assertOk()->assertSee($t->name);
        $this->get(route('templates.create'))->assertOk();
        $this->get(route('campaigns.index'))->assertOk();
        $this->get(route('campaigns.create', ['template_id' => $t->id, 'tags' => ['paid']]))->assertOk()->assertSee('Header file');
        $this->get(route('campaigns.show', $campaign))->assertOk()->assertSee('Quality');
        $this->get(route('settings'))->assertOk()->assertSee('connect.facebook.net', false);
        $this->get(route('privacy'))->assertOk();
    }
}
