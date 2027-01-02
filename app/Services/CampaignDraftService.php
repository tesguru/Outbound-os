<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\Followup;
use App\Models\GmailAccount;
use App\Models\Recipient;
use App\Models\Template;
use Illuminate\Support\Facades\Log;

class CampaignDraftService
{
    public function createDraftForRecipient(Recipient $recipient): array
    {
        $campaign = Campaign::find($recipient->campaign_id);
        if (! $campaign) {
            return ['success' => false, 'reason' => 'Campaign not found'];
        }

        if ($recipient->status !== 'pending') {
            return ['success' => false, 'reason' => 'Already processed', 'skipped' => true];
        }

        $usePersonal = ($recipient->personalization_type === 'first_name');
        $template = null;

        // Pick a random initial template so outreach doesn't look identical.
        // Prefer the recipient's personalization type; fall back to company.
        if ($usePersonal) {
            $template = Template::where('user_id', $campaign->user_id)
                ->where('type', 'personal')
                ->where('category', 'initial')
                ->inRandomOrder()
                ->first();
        }

        if (! $template) {
            $template = Template::where('user_id', $campaign->user_id)
                ->where('type', 'company')
                ->where('category', 'initial')
                ->inRandomOrder()
                ->first();
        }

        if (! $template) {
            return ['success' => false, 'reason' => 'No initial template found. Create an initial template first.'];
        }

        // Anti-spam guard: max 25 emails drafted/sent per Gmail account per campaign.
        $accountSentOrDrafted = Recipient::where('campaign_id', $campaign->id)
            ->where('gmail_account_id', $recipient->gmail_account_id)
            ->whereIn('status', ['draft_created', 'sent', 'replied'])
            ->count();
        $accountFollowups = Followup::where('campaign_id', $campaign->id)
            ->whereHas('recipient', fn ($q) => $q->where('gmail_account_id', $recipient->gmail_account_id))
            ->count();
        if (($accountSentOrDrafted + $accountFollowups) >= 25) {
            return ['success' => false, 'reason' => 'Gmail account capacity reached (25)'];
        }

        $gmailAccount = GmailAccount::find($recipient->gmail_account_id);
        if (! $gmailAccount) {
            return ['success' => false, 'reason' => 'Gmail account not found'];
        }

        $replacements = [
            '{{first_name}}' => (string) $recipient->first_name,
            '{{company_name}}' => (string) $recipient->company_name,
            '{{domain}}' => (string) $campaign->domain,
        ];

        $subject = str_replace(array_keys($replacements), array_values($replacements), $template->subject);
        $body = str_replace(array_keys($replacements), array_values($replacements), $template->body);

        try {
            $gmailService = new GmailService($gmailAccount);
            $result = $gmailService->createDraft($recipient->email, $subject, $body);

            if (empty($result['success'])) {
                $this->recordFailure($recipient, $result['error'] ?? 'Gmail draft failed', $campaign, $gmailAccount);

                return ['success' => false, 'reason' => $result['error'] ?? 'Gmail draft failed', 'retryable' => $this->isRateLimit($result)];
            }

            $recipient->update([
                'status' => 'draft_created',
                'thread_id' => $result['thread_id'],
                'message_id' => $result['message_id'],
                'draft_id' => $result['draft_id'] ?? null,
                'draft_error' => null,
            ]);

            if ($campaign->gmail_label_name) {
                try {
                    $label = $gmailService->getOrCreateLabel($campaign->gmail_label_name);
                    if ($label['success']) {
                        $gmailService->addLabelToThread($result['thread_id'], $label['label_id']);
                    }
                } catch (\Exception $e) {
                    Log::warning('Campaign draft: label add failed (non-fatal)', [
                        'recipient' => $recipient->email,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return ['success' => true];
        } catch (\Exception $e) {
            $this->recordFailure($recipient, $e->getMessage(), $campaign, $gmailAccount);

            return ['success' => false, 'reason' => $e->getMessage(), 'retryable' => $this->isRateLimit($e->getMessage())];
        }
    }

    private function recordFailure(Recipient $recipient, string $error, Campaign $campaign, GmailAccount $account): void
    {
        $recipient->update(['draft_error' => mb_substr($error, 0, 1000)]);

        Log::warning('Campaign draft failed', [
            'campaign_id' => $campaign->id,
            'recipient' => $recipient->email,
            'gmail' => $account->email,
            'error' => $error,
        ]);
    }

    private function isRateLimit($message): bool
    {
        $text = strtolower(is_string($message) ? $message : json_encode($message));

        return str_contains($text, 'rate') || str_contains($text, '429') || str_contains($text, 'quota');
    }
}
