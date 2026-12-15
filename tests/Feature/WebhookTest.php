<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['whatsapp.app_secret' => 'secret', 'whatsapp.webhook_verify_token' => 'verify-me']);
        Http::fake(['*' => Http::response(['url' => 'https://lookaside.example/file', 'mime_type' => 'application/pdf'])]);
    }

    private function hook(array $payload)
    {
        $body = json_encode($payload);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'secret'),
        ], $body);
    }

    private function messagesPayload(Workspace $w, array $value): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => $w->waba_id, 'changes' => [[
            'field' => 'messages',
            'value' => array_merge(['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $w->phone_number_id]], $value),
        ]]]]];
    }

    private function inbound(Workspace $w, string $text, string $id = 'wamid.IN1', string $from = '923001234567'): array
    {
        return $this->messagesPayload($w, [
            'contacts' => [['wa_id' => $from, 'profile' => ['name' => 'Ali Khan']]],
            'messages' => [['from' => $from, 'id' => $id, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => $text]]],
        ]);
    }

    public function test_verification_handshake(): void
    {
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=verify-me&hub_challenge=42')->assertOk()->assertSee('42');
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=42')->assertForbidden();
    }

    public function test_rejects_unsigned_requests(): void
    {
        $this->postJson('/webhooks/whatsapp', ['entry' => []], ['X-Hub-Signature-256' => 'sha256=bad'])->assertUnauthorized();
    }

    public function test_inbound_message_creates_contact_and_opens_window(): void
    {
        $w = Workspace::factory()->connected()->create();
        $this->hook($this->inbound($w, 'Hello'))->assertOk();

        $contact = Contact::firstOrFail();
        $this->assertSame('+923001234567', $contact->phone);
        $this->assertSame('PK', $contact->country_code);
        $this->assertSame('Ali Khan', $contact->name);
        $this->assertTrue($contact->serviceWindowOpen());
        $this->assertTrue($contact->hasOptedIn());
        $this->assertSame('inbound', $contact->opt_in_source);
        $this->assertSame(1, $contact->unread_count);

        // Meta retries: the same message id is stored once.
        $this->hook($this->inbound($w, 'Hello'))->assertOk();
        $this->assertSame(1, Message::count());
    }

    public function test_routes_by_phone_number_id_to_the_right_workspace(): void
    {
        $a = Workspace::factory()->connected()->create();
        $b = Workspace::factory()->connected()->create();
        $this->hook($this->inbound($b, 'Hi'));

        $this->assertSame(0, Contact::where('workspace_id', $a->id)->count());
        $this->assertSame(1, Contact::where('workspace_id', $b->id)->count());
    }

    public function test_stop_opts_out_and_start_opts_back_in(): void
    {
        $w = Workspace::factory()->connected()->create();
        $this->hook($this->inbound($w, ' stop ', 'wamid.1'));
        $this->assertTrue(Contact::first()->hasOptedOut());

        $this->hook($this->inbound($w, 'START', 'wamid.2'));
        $this->assertFalse(Contact::first()->hasOptedOut());
    }

    public function test_inbound_document_is_downloaded_to_our_storage(): void
    {
        Storage::fake();
        $w = Workspace::factory()->connected()->create();
        $this->hook($this->messagesPayload($w, [
            'contacts' => [['wa_id' => '447700900123', 'profile' => ['name' => 'Sam']]],
            'messages' => [['from' => '447700900123', 'id' => 'wamid.DOC', 'timestamp' => (string) time(), 'type' => 'document',
                'document' => ['id' => 'media-1', 'filename' => 'contract.pdf', 'mime_type' => 'application/pdf']]],
        ]));

        $m = Message::firstOrFail();
        $this->assertSame('document', $m->type);
        $this->assertNotNull($m->media_path);
        Storage::assertExists($m->media_path);
    }

    public function test_status_updates_never_move_backwards(): void
    {
        $w = Workspace::factory()->connected()->create();
        $c = Contact::factory()->for($w)->create();
        $m = Message::create(['workspace_id' => $w->id, 'contact_id' => $c->id, 'direction' => 'out', 'type' => 'text', 'body' => 'x', 'status' => 'sent', 'meta_message_id' => 'wamid.OUT']);

        $status = fn ($s) => $this->messagesPayload($w, ['statuses' => [['id' => 'wamid.OUT', 'status' => $s, 'timestamp' => (string) time(), 'recipient_id' => '1']]]);
        $this->hook($status('read'));
        $this->hook($status('delivered'));

        $this->assertSame('read', $m->fresh()->status);
        $this->assertNotNull($m->fresh()->delivered_at);
    }

    public function test_failed_status_stores_meta_reason(): void
    {
        $w = Workspace::factory()->connected()->create();
        $c = Contact::factory()->for($w)->create();
        $m = Message::create(['workspace_id' => $w->id, 'contact_id' => $c->id, 'direction' => 'out', 'type' => 'template', 'status' => 'sent', 'meta_message_id' => 'wamid.F']);
        $this->hook($this->messagesPayload($w, ['statuses' => [['id' => 'wamid.F', 'status' => 'failed', 'timestamp' => (string) time(),
            'errors' => [['code' => 131026, 'title' => 'Message undeliverable', 'error_data' => ['details' => 'Receiver is not on WhatsApp']]]]]]));

        $this->assertSame('failed', $m->fresh()->status);
        $this->assertSame('131026', $m->fresh()->error_code);
        $this->assertSame('Receiver is not on WhatsApp', $m->fresh()->error_message);
    }

    public function test_template_review_result_updates_status(): void
    {
        $w = Workspace::factory()->connected()->create();
        $t = MessageTemplate::factory()->for($w)->create(['status' => 'PENDING', 'meta_template_id' => '999']);
        $this->hook(['entry' => [['id' => $w->waba_id, 'changes' => [['field' => 'message_template_status_update',
            'value' => ['event' => 'REJECTED', 'message_template_id' => 999, 'message_template_name' => $t->name, 'message_template_language' => 'en', 'reason' => 'INVALID_FORMAT']]]]]]);

        $this->assertSame('REJECTED', $t->fresh()->status);
        $this->assertSame('INVALID_FORMAT', $t->fresh()->rejection_reason);
    }

    public function test_quality_flag_pauses_running_campaigns(): void
    {
        $w = Workspace::factory()->connected()->create();
        $t = MessageTemplate::factory()->for($w)->create();
        $campaign = Campaign::create(['workspace_id' => $w->id, 'message_template_id' => $t->id, 'name' => 'x', 'status' => 'running']);
        $this->hook(['entry' => [['id' => $w->waba_id, 'changes' => [['field' => 'phone_number_quality_update',
            'value' => ['display_phone_number' => '15550100', 'event' => 'FLAGGED', 'current_limit' => 'TIER_1K']]]]]]);

        $this->assertSame('paused', $campaign->fresh()->status);
        $this->assertSame('RED', $w->fresh()->quality_rating);
    }
}
