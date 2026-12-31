<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\Followup;
use App\Models\GmailAccount;
use App\Models\Recipient;
use App\Models\Template;
use Illuminate\Support\Facades\Log;

class CampaignFollowupService
{
    public function createNextForRecipient(Recipient $recipient, ?string $price = null): array
    {
        $existing = Followup::where('campaign_id', $recipient->campaign_id)
            ->where('recipient_id', $recipient->id)
            ->count();

        return $this->createForSequence($recipient, $existing + 1, $price);
    }

    public function createForSequence(Recipient $recipient, int $sequence, ?string $price = null): array
    {
        $campaign = Campaign::find($recipient->campaign_id);
        if (! $campaign || ! $recipient->thread_id || $sequence < 1) {
            return ['outcome' => 'skipped'];
        }

        if (Followup::where('campaign_id', $campaign->id)
            ->where('recipient_id', $recipient->id)
            ->where('sequence', $sequence)
            ->exists()) {
            return ['outcome' => 'skipped'];
        }

        $template = Template::where('user_id', $campaign->user_id)
            ->where('type', 'company')
            ->where('category', 'followup')
            ->orderBy('created_at', 'asc')
            ->skip($sequence - 1)
            ->first();

        if (! $template) {
            return ['outcome' => 'maxed'];
        }

        $gmailAccount = GmailAccount::find($recipient->gmail_account_id);
        if (! $gmailAccount) {
            return ['outcome' => 'failed'];
        }

        $replacements = [
            '{{first_name}}' => (string) $recipient->first_name,
            '{{company_name}}' => (string) $recipient->company_name,
            '{{domain}}' => (string) $campaign->domain,
            '{{price}}' => (string) ($price ?? ''),
        ];

        $subject = 'Re: ' . str_replace(array_keys($replacements), array_values($replacements), $template->subject);
        $body = str_replace(array_keys($replacements), array_values($replacements), $template->body);

        try {
            $gmailService = new GmailService($gmailAccount);
            $threadData = $gmailService->getThreadMessages($recipient->thread_id);

            $result = $gmailService->createFollowUpDraft(
                $recipient->email,
                $subject,
                $body,
                $recipient->thread_id,
                $threadData['success'] ? $threadData['message_id'] : null,
                $threadData['success'] ? $threadData['references'] : null
            );

            if (empty($result['success'])) {
                Log::warning('Campaign follow-up draft failed', [
                    'campaign_id' => $campaign->id,
                    'recipient' => $recipient->email,
                    'result' => $result,
                ]);

                return ['outcome' => 'failed', 'retryable' => $this->isRateLimit($result)];
            }

            Followup::create([
                'campaign_id' => $campaign->id,
                'recipient_id' => $recipient->id,
                'template_id' => $template->id,
                'draft_id' => $result['draft_id'],
                'thread_id' => $result['thread_id'],
                'price' => $price ?: null,
                'sequence' => $sequence,
                'status' => 'draft_created',
            ]);

            return ['outcome' => 'created'];
        } catch (\Exception $e) {
            Log::error('Campaign follow-up exception', [
                'campaign_id' => $campaign->id,
                'recipient' => $recipient->email,
                'error' => $e->getMessage(),
            ]);

            return ['outcome' => 'failed', 'retryable' => $this->isRateLimit($e->getMessage())];
        }
    }

    private function isRateLimit($message): bool
    {
        $text = strtolower(is_string($message) ? $message : json_encode($message));

        return str_contains($text, 'rate') || str_contains($text, '429') || str_contains($text, 'quota');
    }
}
