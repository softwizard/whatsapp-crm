<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SendingTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->workspace = Workspace::factory()->connected()->create();
        $this->agent = User::factory()->create(['workspace_id' => $this->workspace->id, 'role' => 'agent']);
    }

    private function fakeMeta(): void
    {
        Http::fake([
            '*/media' => Http::response(['id' => 'media-123']),
            '*/messages' => Http::response(['messages' => [['id' => 'wamid.SENT']]]),
        ]);
    }

    public function test_free_text_inside_window_is_sent(): void
    {
        $this->fakeMeta();
        $c = Contact::factory()->for($this->workspace)->windowOpen()->create();
        $this->actingAs($this->agent)->post(route('messages.store', $c), ['kind' => 'text', 'body' => 'Hello there'])->assertRedirect();

        $m = Message::firstOrFail();
        $this->assertSame('sent', $m->status);
        $this->assertSame('wamid.SENT', $m->meta_message_id);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), $this->workspace->phone_number_id.'/messages')
            && $r['type'] === 'text' && $r['to'] === ltrim($c->phone, '+') && $r->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_free_text_outside_window_is_blocked(): void
    {
        $this->fakeMeta();
        $c = Contact::factory()->for($this->workspace)->optedIn()->create(['last_inbound_at' => now()->subHours(25)]);
        $this->actingAs($this->agent)->post(route('messages.store', $c), ['kind' => 'text', 'body' => 'Hi'])
            ->assertSessionHasErrors('send');
        $this->assertSame(0, Message::count());
        Http::assertNothingSent();
    }

    public function test_file_is_uploaded_then_sent_as_document(): void
    {
        $this->fakeMeta();
        $c = Contact::factory()->for($this->workspace)->windowOpen()->create();
        $file = UploadedFile::fake()->create('invoice.pdf', 200, 'application/pdf');
        $this->actingAs($this->agent)->post(route('messages.store', $c), ['kind' => 'file', 'file' => $file, 'caption' => 'Your invoice']);

        $m = Message::firstOrFail();
        $this->assertSame('document', $m->type);
        $this->assertSame('sent', $m->status);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/messages') && $r['type'] === 'document'
            && $r['document']['id'] === 'media-123' && $r['document']['filename'] === 'invoice.pdf');
    }

    public function test_oversized_image_is_refused(): void
    {
        $this->fakeMeta();
        $c = Contact::factory()->for($this->workspace)->windowOpen()->create();
        $file = UploadedFile::fake()->create('big.jpg', 6 * 1024, 'image/jpeg');
        $this->actingAs($this->agent)->post(route('messages.store', $c), ['kind' => 'file', 'file' => $file])->assertSessionHasErrors('send');
        $this->assertSame(0, Message::count());
    }

    public function test_template_needs_opt_in_unless_confirmed(): void
    {
        $this->fakeMeta();
        $t = MessageTemplate::factory()->for($this->workspace)->create();
        $c = Contact::factory()->for($this->workspace)->create();

        $this->actingAs($this->agent)->post(route('messages.store', $c), ['kind' => 'template', 'template_id' => $t->id, 'params' => ['Ali', 'May']])
            ->assertSessionHasErrors('send');
        $this->assertSame(0, Message::count());

        $this->actingAs($this->agent)->post(route('messages.store', $c), ['kind' => 'template', 'template_id' => $t->id, 'params' => ['Ali', 'May'], 'confirm_cold' => 1]);
        $m = Message::firstOrFail();
        $this->assertSame('Hi Ali, your payment for May is due.', $m->body);
        Http::assertSent(fn (Request $r) => ($r['type'] ?? null) === 'template'
            && $r['template']['components'][0]['parameters'][1]['text'] === 'May');
    }

    public function test_unapproved_template_is_blocked(): void
    {
        $this->fakeMeta();
        $t = MessageTemplate::factory()->for($this->workspace)->create(['status' => 'PENDING']);
        $c = Contact::factory()->for($this->workspace)->optedIn()->create();
        $this->actingAs($this->agent)->post(route('messages.store', $c), ['kind' => 'template', 'template_id' => $t->id, 'params' => ['a', 'b']])
            ->assertSessionHasErrors('send');
    }

    public function test_opted_out_contact_gets_nothing(): void
    {
        $this->fakeMeta();
        $t = MessageTemplate::factory()->for($this->workspace)->create();
        $c = Contact::factory()->for($this->workspace)->optedIn()->windowOpen()->create(['opted_out_at' => now()]);
        $this->actingAs($this->agent)->post(route('messages.store', $c), ['kind' => 'text', 'body' => 'x'])->assertSessionHasErrors('send');
        $this->actingAs($this->agent)->post(route('messages.store', $c), ['kind' => 'template', 'template_id' => $t->id, 'params' => ['a', 'b'], 'confirm_cold' => 1])->assertSessionHasErrors('send');
        Http::assertNothingSent();
    }

    public function test_meta_error_marks_message_failed(): void
    {
        Http::fake(['*/messages' => Http::response(['error' => ['message' => 'Invalid', 'code' => 131026, 'error_data' => ['details' => 'Not a WhatsApp user']]], 400)]);
        $c = Contact::factory()->for($this->workspace)->windowOpen()->create();
        $this->actingAs($this->agent)->post(route('messages.store', $c), ['kind' => 'text', 'body' => 'Hi']);

        $m = Message::firstOrFail();
        $this->assertSame('failed', $m->status);
        $this->assertSame('Not a WhatsApp user', $m->error_message);
    }
}
