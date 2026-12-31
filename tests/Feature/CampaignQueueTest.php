<?php

namespace Tests\Feature;

use App\Jobs\CreateCampaignLabelJob;
use App\Jobs\CreateRecipientDraftJob;
use App\Jobs\CreateRecipientFollowupJob;
use App\Models\Campaign;
use App\Models\GmailAccount;
use App\Models\Recipient;
use App\Models\Template;
use App\Models\User;
use App\Services\CampaignDraftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignQueueTest extends TestCase
{
    use RefreshDatabase;

    private function account(User $user, string $email): GmailAccount
    {
        return GmailAccount::create([
            'user_id' => $user->id,
            'email' => $email,
            'google_token' => '{}',
            'daily_limit' => 25,
        ]);
    }

    public function test_creating_campaign_queues_label_creation_jobs(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $this->account($user, 'sender@example.com');

        $this->actingAs($user)->post('/campaigns', [
            'name' => 'Acme Outreach',
            'domain' => 'Acme.Com',
            'emails' => "john@acme.com\njane@acme.com",
            'gmail_accounts' => [1],
            'recipient_limits' => [25],
        ])->assertRedirect();

        $campaign = Campaign::firstOrFail();
        $this->assertSame('Acme.Com', $campaign->domain);
        Queue::assertPushed(CreateCampaignLabelJob::class, 1);
    }

    public function test_draft_and_followup_endpoints_dispatch_individual_jobs(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $account = $this->account($user, 'sender@example.com');
        $campaign = Campaign::create(['user_id' => $user->id, 'name' => 'Test', 'domain' => 'Acme.Com', 'status' => 'active']);
        $campaign->gmailAccounts()->attach($account->id, ['recipient_limit' => 50]);

        Template::create(['user_id' => $user->id, 'name' => 'Initial', 'type' => 'company', 'category' => 'initial', 'subject' => 'Hi {{company_name}}', 'body' => 'Hello {{company_name}} {{domain}}']);
        Template::create(['user_id' => $user->id, 'name' => 'Follow-up', 'type' => 'company', 'category' => 'followup', 'subject' => 'Re: Hi', 'body' => 'Following up']);

        $r1 = Recipient::create([
            'campaign_id' => $campaign->id, 'gmail_account_id' => $account->id,
            'email' => 'a@acme.com', 'first_name' => 'A', 'company_name' => 'Acme',
            'personalization_type' => 'company_name', 'status' => 'pending',
        ]);
        $r2 = Recipient::create([
            'campaign_id' => $campaign->id, 'gmail_account_id' => $account->id,
            'email' => 'b@acme.com', 'first_name' => 'B', 'company_name' => 'Acme',
            'personalization_type' => 'company_name', 'status' => 'draft_created', 'thread_id' => 'thread-1',
        ]);

        $this->actingAs($user)->post('/campaigns/' . $campaign->id . '/jobs/drafts')
            ->assertOk()->assertJsonPath('dispatched', 1);
        Queue::assertPushed(CreateRecipientDraftJob::class, 1);

        $this->actingAs($user)->post('/campaigns/' . $campaign->id . '/jobs/followups', ['price' => ''])
            ->assertOk()->assertJsonPath('dispatched', 1);
        Queue::assertPushed(CreateRecipientFollowupJob::class, 1);

        $this->actingAs($user)->get('/campaigns/' . $campaign->id . '/jobs/progress')
            ->assertOk()->assertJsonPath('pending', 1)->assertJsonPath('followups_target', 1);
    }

    public function test_draft_job_skips_already_processed_recipients(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, 'sender@example.com');
        $campaign = Campaign::create(['user_id' => $user->id, 'name' => 'Test', 'domain' => 'Acme.Com', 'status' => 'active']);
        $recipient = Recipient::create([
            'campaign_id' => $campaign->id, 'gmail_account_id' => $account->id,
            'email' => 'a@acme.com', 'first_name' => 'A', 'company_name' => 'Acme',
            'personalization_type' => 'company_name', 'status' => 'draft_created', 'thread_id' => 't1',
        ]);

        $service = $this->mock(CampaignDraftService::class);
        $service->shouldNotReceive('createDraftForRecipient');

        app()->call([new CreateRecipientDraftJob($recipient->id), 'handle']);
    }
}
