<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\GmailAccount;
use App\Services\GmailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CreateCampaignLabelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public readonly int $campaignId, public readonly int $gmailAccountId, public readonly bool $saveReference = false)
    {
        $this->onQueue((string) config('reacher.queue', 'default'));
    }

    public function handle(): void
    {
        $campaign = Campaign::find($this->campaignId);
        $account = GmailAccount::find($this->gmailAccountId);
        if (! $campaign || ! $account) {
            return;
        }

        try {
            $label = (new GmailService($account))->getOrCreateLabel($campaign->name);

            if ($this->saveReference && ! empty($label['success'])) {
                $campaign->update([
                    'gmail_label_id' => $label['label_id'],
                    'gmail_label_name' => $label['label_name'],
                ]);
            }
        } catch (\Exception $e) {
            Log::warning('CreateCampaignLabelJob failed', [
                'campaign_id' => $campaign->id,
                'gmail' => $account->email,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
