<?php

namespace Tests\Feature;

use App\Jobs\VerifyEmailJob;
use App\Models\EmailVerification;
use App\Models\User;
use App\Models\VerificationBatch;
use App\Services\ReacherService;
use App\Services\VerificationBatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VerificationTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    private function reacherResponse(string $status = 'safe', array $overrides = []): array
    {
        return array_replace([
            'input' => 'test@example.com',
            'is_reachable' => $status,
            'syntax' => ['domain' => 'example.com', 'is_valid_syntax' => true],
            'mx' => ['accepts_mail' => true, 'records' => ['mx.example.com.']],
            'misc' => ['is_disposable' => false, 'is_role_account' => false],
            'smtp' => [
                'can_connect_smtp' => true, 'is_deliverable' => $status === 'safe',
                'is_disabled' => false, 'has_full_inbox' => false, 'is_catch_all' => false,
            ],
        ], $overrides);
    }

    public function test_guests_cannot_access_verification_pages(): void
    {
        $this->get('/verify')->assertRedirect('/');
        $this->get('/batches')->assertRedirect('/');
        $this->get('/dashboard')->assertRedirect('/');
    }

    public function test_pasting_emails_creates_batch_dedupes_and_queues_jobs(): void
    {
        Queue::fake();
        $user = $this->user();

        $this->actingAs($user)
            ->post('/verify', [
                'name' => 'Test batch',
                'emails' => "a@acme.com\nA@ACME.COM\ninfo@tech.co\ninvalid-email",
            ])
            ->assertRedirect();

        $batch = VerificationBatch::firstOrFail();
        $this->assertSame('Test batch', $batch->name);
        $this->assertSame(2, $batch->total_emails);
        $this->assertSame(0, $batch->processed_emails);
        $this->assertSame(2, EmailVerification::where('batch_id', $batch->id)->count());

        Queue::assertPushed(VerifyEmailJob::class, 2);
    }

    public function test_queue_processing_updates_batch_counters_and_results(): void
    {
        Queue::fake();
        $user = $this->user();
        $batch = app(VerificationBatchService::class)->createFromText($user->id, "good@example.com\nbad@example.com\n");

        config(['reacher.base_url' => 'http://reacher.test:8080']);
        Http::fake([
            'reacher.test:8080/v0/check_email' => Http::sequence()
                ->push($this->reacherResponse('safe'))
                ->push($this->reacherResponse('invalid', ['smtp' => ['can_connect_smtp' => true, 'is_deliverable' => false, 'is_disabled' => true, 'is_catch_all' => false]])),
        ]);

        foreach ($batch->verifications as $verification) {
            app()->call([new VerifyEmailJob($verification->id), 'handle']);
        }

        $batch->refresh();
        $this->assertSame('COMPLETED', $batch->status);
        $this->assertSame(2, $batch->processed_emails);
        $this->assertSame(1, $batch->valid_count);
        $this->assertSame(1, $batch->invalid_count);
        $this->assertNotNull($batch->completed_at);

        $this->actingAs($user)->get('/batches/' . $batch->id . '/results?status=VALID')
            ->assertOk()->assertJsonPath('pagination.total', 1);
    }

    public function test_unknown_and_catch_all_are_recorded_without_inflating_invalid(): void
    {
        Queue::fake();
        $user = $this->user();
        $batch = app(VerificationBatchService::class)->createFromText($user->id, "unknown@example.com\ncatch@example.com\n");

        config(['reacher.base_url' => 'http://reacher.test:8080']);
        Http::fake([
            'reacher.test:8080/v0/check_email' => Http::sequence()
                ->push($this->reacherResponse('unknown', ['smtp' => ['can_connect_smtp' => false, 'is_deliverable' => null, 'is_disabled' => false, 'is_catch_all' => false]]))
                ->push($this->reacherResponse('risky', ['smtp' => ['can_connect_smtp' => true, 'is_deliverable' => true, 'is_disabled' => false, 'is_catch_all' => true]])),
        ]);

        foreach ($batch->verifications as $verification) {
            app()->call([new VerifyEmailJob($verification->id), 'handle']);
        }

        $batch->refresh();
        $this->assertSame(0, $batch->invalid_count);
        $this->assertSame(1, $batch->unknown_count);
        $this->assertSame(1, $batch->catch_all_count);
    }

    public function test_pause_and_resume_control_job_dispatch(): void
    {
        Queue::fake();
        $user = $this->user();
        $batch = app(VerificationBatchService::class)->createFromText($user->id, "a@example.com\n");
        Queue::fake();

        $this->actingAs($user)->post('/batches/' . $batch->id . '/pause')->assertRedirect();
        $this->assertSame('PAUSED', $batch->fresh()->status);

        $this->actingAs($user)->post('/batches/' . $batch->id . '/resume')->assertRedirect();
        $this->assertSame('PROCESSING', $batch->fresh()->status);
        Queue::assertPushed(VerifyEmailJob::class, 1);
    }

    public function test_results_search_copy_and_csv_export_are_user_scoped(): void
    {
        Queue::fake();
        $user = $this->user();
        $other = User::factory()->create();

        $batch = app(VerificationBatchService::class)->createFromText($user->id, "sales@acme.com\ninfo@other.org\n");
        $batch->verifications()->update(['verified_at' => now(), 'status' => 'VALID']);
        app(VerificationBatchService::class)->refreshCounters($batch->fresh());

        $this->actingAs($user)->get('/verify')
            ->assertOk()
            ->assertSee('Paste email addresses here, one per line or separated by commas...');

        $this->actingAs($user)->get('/batches')->assertOk()->assertSee('Verification Batches');
        $this->actingAs($user)->get('/batches/' . $batch->id)->assertOk()->assertSee('Export CSV');

        $this->actingAs($user)->get('/batches/' . $batch->id . '/results?search=acme')
            ->assertOk()->assertJsonPath('pagination.total', 1);

        $this->actingAs($user)->get('/batches/' . $batch->id . '/emails?status=VALID')
            ->assertOk()->assertJsonCount(2, 'emails');

        $this->actingAs($user)->get('/batches/' . $batch->id . '/export')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAs($other)->get('/batches/' . $batch->id)->assertNotFound();
    }

    public function test_retry_unknown_only_requeues_indeterminate_results(): void
    {
        Queue::fake();
        $user = $this->user();
        $batch = app(VerificationBatchService::class)->createFromText(
            $user->id,
            "valid@example.com\nunknown@example.com\ntimeout@example.com\n"
        );

        $rows = $batch->verifications()->orderBy('id')->get();
        $rows[0]->update(['status' => 'VALID', 'verified_at' => now()]);
        $rows[1]->update(['status' => 'UNKNOWN', 'verified_at' => now(), 'smtp_response' => '421 too many connections']);
        $rows[2]->update(['status' => 'TIMEOUT', 'verified_at' => now()]);
        app(VerificationBatchService::class)->refreshCounters($batch->fresh());
        Queue::fake();

        $this->actingAs($user)->post('/batches/' . $batch->id . '/retry-unknown')->assertRedirect();

        $batch->refresh();
        $this->assertSame('PROCESSING', $batch->status);
        $this->assertSame(1, $batch->processed_emails);
        $this->assertSame(1, $batch->valid_count);
        $this->assertSame(0, $batch->unknown_count);
        $this->assertNotNull($rows[0]->fresh()->verified_at);
        $this->assertNull($rows[1]->fresh()->verified_at);
        $this->assertNull($rows[1]->fresh()->smtp_response);
        $this->assertNull($rows[2]->fresh()->verified_at);
        Queue::assertPushed(VerifyEmailJob::class, 2);
    }

    public function test_dashboard_shows_verification_summary(): void
    {
        Queue::fake();
        $user = $this->user();
        $batch = app(VerificationBatchService::class)->createFromText($user->id, "ok@example.com\n");
        $batch->verifications()->update(['verified_at' => now(), 'status' => 'VALID']);
        app(VerificationBatchService::class)->refreshCounters($batch->fresh());

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('Email Verification')
            ->assertSee('Total Verified');
    }
}
