<?php

namespace Tests\Feature;

use App\Jobs\SendMessageJob;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Messaging\CampaignRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $admin;

    private MessageTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*/messages' => Http::response(['messages' => [['id' => 'wamid.B']]])]);
        $this->workspace = Workspace::factory()->connected()->create(['daily_cold_send_cap' => 1]);
        $this->admin = User::factory()->create(['workspace_id' => $this->workspace->id, 'role' => 'admin']);
        $this->template = MessageTemplate::factory()->for($this->workspace)->create();
    }

    private function send(array $extra = [])
    {
        return $this->actingAs($this->admin)->post(route('campaigns.store'), array_merge([
            'name' => 'Dec reminders',
            'template_id' => $this->template->id,
            'params' => ['field:first_name', 'text:December'],
        ], $extra));
    }

    public function test_sends_only_to_opted_in_and_skips_opted_out(): void
    {
        $in = Contact::factory()->for($this->workspace)->optedIn()->create(['name' => 'Ali Khan', 'tags' => ['paid']]);
        Contact::factory()->for($this->workspace)->create(['tags' => ['paid']]); // no opt-in
        Contact::factory()->for($this->workspace)->optedIn()->create(['opted_out_at' => now(), 'tags' => ['paid']]);
        Contact::factory()->for($this->workspace)->optedIn()->create(['tags' => ['lead']]); // filtered by tag

        $this->send(['tags' => ['paid']])->assertRedirect();

        $campaign = Campaign::firstOrFail();
        $this->assertSame(1, $campaign->recipients_count);
        $this->assertSame(2, $campaign->skipped_count);
        $m = Message::where('campaign_id', $campaign->id)->sole();
        $this->assertSame($in->id, $m->contact_id);
        $this->assertSame('sent', $m->status);
        $this->assertSame('Hi Ali, your payment for December is due.', $m->body);
    }

    public function test_cold_sends_need_confirmation_and_respect_daily_cap(): void
    {
        Contact::factory()->for($this->workspace)->count(3)->create();

        $this->send(['include_without_opt_in' => 1])->assertSessionHasErrors('confirm_cold');
        $this->assertSame(0, Campaign::count());

        $this->send(['include_without_opt_in' => 1, 'confirm_cold' => 1]);
        $campaign = Campaign::firstOrFail();
        $this->assertSame(3, $campaign->recipients_count);
        // Cap is 1 per day: one goes now, two wait.
        $this->assertSame(1, Message::where('status', 'sent')->count());
        $this->assertSame(2, Message::where('status', 'queued')->count());
        $this->assertSame('running', $campaign->fresh()->status);
    }

    public function test_respects_meta_daily_tier_and_completes_when_done(): void
    {
        $this->workspace->update(['messaging_limit_tier' => 'TIER_250']);
        Contact::factory()->for($this->workspace)->optedIn()->count(2)->create();
        // 249 contacts already messaged in the last 24h leaves room for 1.
        $others = Contact::factory()->for($this->workspace)->count(249)->create();
        foreach ($others as $o) {
            Message::create(['workspace_id' => $this->workspace->id, 'contact_id' => $o->id, 'direction' => 'out', 'type' => 'template', 'status' => 'sent', 'dispatched_at' => now()->subHours(2)]);
        }

        $this->send();
        $campaign = Campaign::firstOrFail();
        $this->assertSame(1, $campaign->messages()->where('status', 'sent')->count());
        $this->assertSame(1, $campaign->messages()->where('status', 'queued')->count());

        $this->travel(23)->hours();
        $runner = app(CampaignRunner::class);
        $runner->tick();
        $this->assertSame(2, $campaign->messages()->where('status', 'sent')->count());
        $runner->tick();
        $this->assertSame('completed', $campaign->fresh()->status);
    }

    public function test_low_quality_pauses_instead_of_sending(): void
    {
        $this->workspace->update(['quality_rating' => 'RED']);
        Contact::factory()->for($this->workspace)->optedIn()->create();
        $this->send();
        $this->assertSame('paused', Campaign::first()->status);
        $this->assertSame(0, Message::where('status', 'sent')->count());
    }

    public function test_scheduled_campaign_starts_on_tick(): void
    {
        Contact::factory()->for($this->workspace)->optedIn()->create();
        $this->send(['scheduled_at' => now()->addHour()->format('Y-m-d\TH:i')]);
        $campaign = Campaign::firstOrFail();
        $this->assertSame('scheduled', $campaign->status);
        $this->assertSame(0, Message::count());

        $this->travel(2)->hours();
        app(CampaignRunner::class)->tick();
        $this->assertSame(1, Message::where('status', 'sent')->count());
    }

    public function test_opt_out_while_queued_stops_the_send(): void
    {
        $this->workspace->update(['daily_cold_send_cap' => 0]);
        $c = Contact::factory()->for($this->workspace)->optedIn()->create();
        $runner = app(CampaignRunner::class);
        $campaign = Campaign::create(['workspace_id' => $this->workspace->id, 'message_template_id' => $this->template->id, 'name' => 'x', 'param_mapping' => ['text:a', 'text:b']]);
        Http::fake(['*' => Http::response(['messages' => [['id' => 'w']]])]);
        // Freeze recipients without releasing them, then the contact opts out.
        Queue::fake();
        $runner->start($campaign);
        $c->update(['opted_out_at' => now()]);
        $job = new SendMessageJob(Message::sole()->id);
        $job->handle();
        $this->assertSame('failed', Message::sole()->status);
    }
}
