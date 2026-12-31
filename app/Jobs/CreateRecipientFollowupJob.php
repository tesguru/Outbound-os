<?php

namespace App\Jobs;

use App\Models\Followup;
use App\Models\Recipient;
use App\Services\CampaignFollowupService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class CreateRecipientFollowupJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 90;

    public function __construct(
        public readonly int $recipientId,
        public readonly int $sequence,
        public readonly ?string $price = null,
    ) {
        $this->onQueue((string) config('reacher.queue', 'default'));
    }

    public function uniqueId(): string
    {
        return 'campaign-followup-' . $this->recipientId . '-' . $this->sequence;
    }

    public function uniqueFor(): int
    {
        return 3600;
    }

    public function backoff(): array
    {
        return [15, 60, 300];
    }

    public function handle(CampaignFollowupService $service): void
    {
        $recipient = Recipient::find($this->recipientId);
        if (! $recipient || ! $recipient->thread_id) {
            return;
        }

        if (Followup::where('campaign_id', $recipient->campaign_id)
            ->where('recipient_id', $recipient->id)
            ->where('sequence', $this->sequence)
            ->exists()) {
            return;
        }

        $result = $service->createForSequence($recipient, $this->sequence, $this->price);

        if (! empty($result['retryable']) && $this->attempts() < $this->tries) {
            throw new RuntimeException('Temporary Gmail error; retrying follow-up creation.');
        }
    }
}
