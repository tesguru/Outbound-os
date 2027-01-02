<?php

namespace App\Jobs;

use App\Models\EmailVerification;
use App\Models\VerificationBatch;
use App\Services\ReacherService;
use App\Services\VerificationBatchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

class VerifyEmailJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;
    public int $timeout = 60;

    public function __construct(public readonly int $verificationId)
    {
        $this->onQueue((string) config('reacher.queue', 'default'));
        $this->tries = max(1, (int) config('reacher.tries', 3));
        $intervalSeconds = (int) ceil(((int) config('reacher.min_interval_ms', 1000)) / 1000);
        $this->timeout = max(60, $intervalSeconds + 45);
    }

    public function uniqueId(): string
    {
        return 'verify-email-' . $this->verificationId;
    }

    public function uniqueFor(): int
    {
        return 3600;
    }

    public function backoff(): array
    {
        $values = config('reacher.backoff_seconds', [10, 60, 300]);

        return is_array($values) && $values !== [] ? $values : [10, 60, 300];
    }

    public function handle(ReacherService $reacher, VerificationBatchService $batches): void
    {
        $verification = EmailVerification::with('batch')->find($this->verificationId);
        if (! $verification || $verification->verified_at !== null) {
            return;
        }

        $batch = $verification->batch;
        if (! $batch) {
            return;
        }

        // Respect pausing: put the job back without burning a retry attempt.
        if ($batch->status === VerificationBatch::STATUS_PAUSED) {
            $this->release(60);

            return;
        }

        try {
            $result = $reacher->verify($verification->email);
        } catch (Throwable $e) {
            report($e);
            $result = [
                'status' => 'ERROR',
                'mx_records' => [],
                'is_disposable' => false,
                'is_role_based' => false,
                'is_catch_all' => false,
                'smtp_response' => 'Verification error',
                'verification_duration_ms' => null,
                'raw_response' => [],
                'retryable' => false,
            ];
        }

        // Retry only temporary failures (timeout / 5xx / connection errors).
        if (! empty($result['retryable']) && $this->attempts() < $this->tries) {
            throw new RuntimeException('Temporary verification failure; retrying.');
        }

        $verification->update([
            'status' => $result['status'],
            'mx_records' => $result['mx_records'],
            'is_disposable' => $result['is_disposable'],
            'is_role_based' => $result['is_role_based'],
            'is_catch_all' => $result['is_catch_all'],
            'smtp_response' => $result['smtp_response'],
            'verification_duration_ms' => $result['verification_duration_ms'],
            'raw_response' => $result['raw_response'],
            'verified_at' => now(),
        ]);

        $batches->refreshCounters($batch->fresh());
    }

    public function failed(Throwable $exception): void
    {
        $verification = EmailVerification::find($this->verificationId);
        if (! $verification || $verification->verified_at !== null) {
            return;
        }

        $verification->update([
            'status' => 'ERROR',
            'smtp_response' => 'Verification failed after retries',
            'verified_at' => now(),
        ]);

        $batch = VerificationBatch::find($verification->batch_id);
        if ($batch) {
            app(VerificationBatchService::class)->refreshCounters($batch);
        }
    }
}
