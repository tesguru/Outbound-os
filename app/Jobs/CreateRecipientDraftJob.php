<?php

namespace App\Jobs;

use App\Models\Recipient;
use App\Services\CampaignDraftService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class CreateRecipientDraftJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 90;

    public function __construct(public readonly int $recipientId)
    {
        $this->onQueue((string) config('reacher.queue', 'default'));
    }

    public function uniqueId(): string
    {
        return 'campaign-draft-' . $this->recipientId;
    }

    public function uniqueFor(): int
    {
        return 3600;
    }

    public function backoff(): array
    {
        return [15, 60, 300];
    }

    public function handle(CampaignDraftService $service): void
    {
        $recipient = Recipient::find($this->recipientId);
        if (! $recipient || $recipient->status !== 'pending') {
            return;
        }

        $result = $service->createDraftForRecipient($recipient);

        if (! empty($result['retryable']) && $this->attempts() < $this->tries) {
            throw new RuntimeException('Temporary Gmail error; retrying draft creation.');
        }
    }
}
