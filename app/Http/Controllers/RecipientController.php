<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignWebsite;
use App\Models\Followup;
use App\Models\GmailAccount;
use App\Models\Lead;
use App\Models\Recipient;
use App\Models\Template;
use App\Services\GmailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class RecipientController extends Controller
{
    // ============================================================
    // SHOW PASTE PAGE
    // ============================================================
    public function paste($campaignId)
    {
        $campaign = Campaign::where('id', $campaignId)
                            ->where('user_id', Auth::id())
                            ->with('gmailAccounts')
                            ->firstOrFail();

        $savedLeads = Lead::where('user_id', Auth::id())
                          ->where('status', '!=', 'lost')
                          ->orderBy('updated_at', 'desc')
                          ->limit(2000)
                          ->get();

        $leadLists = $savedLeads->groupBy(fn($l) => $l->list_name ?: 'No list');

        // If campaign was just created with leads, send user straight to analyse/split.
        if (session()->has('analysed_recipients_' . $campaignId) && $campaign->recipients()->count() === 0) {
            return redirect()->route('campaigns.recipients.analyse', $campaignId);
        }

        return view('recipients.paste', compact('campaign', 'savedLeads', 'leadLists'));
    }

    // ============================================================
    // ANALYSE PASTED EMAILS
    // ============================================================
    public function analyse(Request $request, $campaignId)
    {
        $campaign = Campaign::where('id', $campaignId)
                            ->where('user_id', Auth::id())
                            ->with('gmailAccounts')
                            ->firstOrFail();

        if ($request->isMethod('get')) {
            $analysed = session('analysed_recipients_' . $campaignId, []);
            if (empty($analysed)) {
                return redirect()->route('campaigns.recipients.paste', $campaignId)
                                 ->with('error', '⚠️ No recipients to review. Paste leads first.');
            }

            $templates                 = Template::where('user_id', Auth::id())->get();
            $personalInitialTemplates  = $templates->where('type', 'personal')->where('category', 'initial');
            $personalFollowupTemplates = $templates->where('type', 'personal')->where('category', 'followup');
            $companyInitialTemplates   = $templates->where('type', 'company')->where('category', 'initial');
            $companyFollowupTemplates  = $templates->where('type', 'company')->where('category', 'followup');

            return view('recipients.analyse', compact(
                'campaign',
                'analysed',
                'personalInitialTemplates',
                'personalFollowupTemplates',
                'companyInitialTemplates',
                'companyFollowupTemplates'
            ));
        }

        $request->validate(['emails' => 'required|string']);

        $raw    = $request->input('emails');
        $emails = preg_split('/[\s,;]+/', $raw);
        $emails = array_map('trim', $emails);
        $emails = array_filter($emails, fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
        $emails = array_values(array_unique($emails));

        $existing = Recipient::where('campaign_id', $campaignId)
                             ->pluck('email')
                             ->map(fn($e) => strtolower($e))
                             ->toArray();

        $emails = array_values(array_filter($emails, fn($e) => !in_array(strtolower($e), $existing)));

        if (empty($emails)) {
            return redirect()->route('campaigns.recipients.paste', $campaignId)
                             ->with('error', '⚠️ No valid or new emails found after cleaning.');
        }

        $maxPerAccount = 25;
        $maxRecipients = max(0, $campaign->gmailAccounts->sum(fn($account) => min((int) $account->pivot->recipient_limit, $maxPerAccount)));
        $availableSlots = max(0, $maxRecipients - $campaign->recipients()->count());
        $totalLeads = count($emails);

        if ($availableSlots <= 0) {
            return redirect()->route('campaigns.recipients.paste', $campaignId)
                             ->with('error', "⚠️ This campaign has no available sending capacity. Each Gmail account can take up to {$maxPerAccount} recipients. Add more Gmail accounts or create a new campaign.");
        }

        if ($totalLeads > $availableSlots) {
            $needed = $totalLeads - $availableSlots;
            $accountsNeeded = (int) ceil($needed / $maxPerAccount);
            return redirect()->route('campaigns.recipients.paste', $campaignId)
                             ->with('error', "⚠️ {$totalLeads} leads detected, but only {$availableSlots} slot(s) available across connected Gmail accounts (max {$maxPerAccount} per account). Connect at least {$accountsNeeded} more Gmail account(s) or reduce recipients before continuing.");
        }

        $analysed = [];
        foreach ($emails as $email) {
            $extracted = GmailService::extractNamesFromEmail($email);

            $analysed[] = [
                'email'        => $email,
                'first_name'   => $extracted['first_name'],
                'company_name' => $extracted['company_name'],
                'real_name'    => null,
                'use_type'     => $campaign->template_type === 'personal' ? 'first_name' : 'company_name',
            ];
        }

        session(['analysed_recipients_' . $campaignId => $analysed]);

        // ── Save campaign websites (separate from recipients) ──
        $websiteRaw = $request->input('websites', '');
        if (trim($websiteRaw)) {
            $lines = array_filter(array_map('trim', explode("\n", $websiteRaw)));

            CampaignWebsite::where('campaign_id', $campaignId)->delete();

            foreach ($lines as $url) {
                if (!preg_match('#^https?://#i', $url)) {
                    $url = 'https://' . $url;
                }
                CampaignWebsite::create([
                    'campaign_id' => $campaignId,
                    'url'         => $url,
                ]);
            }
        }

        $templates                 = Template::where('user_id', Auth::id())->get();
        $personalInitialTemplates  = $templates->where('type', 'personal')->where('category', 'initial');
        $personalFollowupTemplates = $templates->where('type', 'personal')->where('category', 'followup');
        $companyInitialTemplates   = $templates->where('type', 'company')->where('category', 'initial');
        $companyFollowupTemplates  = $templates->where('type', 'company')->where('category', 'followup');

        return view('recipients.analyse', compact(
            'campaign',
            'analysed',
            'personalInitialTemplates',
            'personalFollowupTemplates',
            'companyInitialTemplates',
            'companyFollowupTemplates'
        ));
    }

    // ============================================================
    // CONFIRM + SAVE RECIPIENTS
    // ============================================================
    public function confirm(Request $request, $campaignId)
    {
        $campaign = Campaign::where('id', $campaignId)
                            ->where('user_id', Auth::id())
                            ->with('gmailAccounts')
                            ->firstOrFail();

        $analysed = session('analysed_recipients_' . $campaignId, []);

        if (empty($analysed)) {
            return redirect()->route('campaigns.recipients.paste', $campaignId)
                             ->with('error', '⚠️ Session expired. Please paste emails again.');
        }

        $request->validate([
            'first_names'                  => 'required|array',
            'company_names'                => 'required|array',
            'use_types'                    => 'nullable|array',
            'account_splits'               => 'nullable|array',
            'account_splits.*'             => 'nullable|integer|min:0|max:25',
            'company_initial_template_id'  => 'nullable|exists:templates,id',
        ]);

        $campaign->update([
            'company_initial_template_id'  => $request->company_initial_template_id,
            'personal_initial_template_id' => null,
            'template_type'                => 'company',
        ]);

        // ── Assign recipients to accounts: use submitted splits, or auto-split ──
        $maxPerAccount = 25;
        $accountSplits = $request->input('account_splits', []);
        $hasSplits = is_array($accountSplits) && collect($accountSplits)->sum(fn($v) => (int) $v) > 0;

        if (!$hasSplits) {
            $accountSplits = [];
            $remaining = count($analysed);
            foreach ($campaign->gmailAccounts as $account) {
                if ($remaining <= 0) break;
                $limit = min((int) $account->pivot->recipient_limit, $maxPerAccount);
                $take = min($limit, $remaining);
                $accountSplits[$account->id] = $take;
                $remaining -= $take;
            }
        }

        $assignments = [];
        $index = 0;
        $overLimitAccounts = [];

        Log::info('Confirm: account splits used', [
            'splits'         => $accountSplits,
            'total_analysed' => count($analysed),
            'auto'           => !$hasSplits,
        ]);

        foreach ($accountSplits as $accountId => $count) {
            $count = (int) $count;
            if ($count > $maxPerAccount) {
                $overLimitAccounts[] = $accountId;
                $count = $maxPerAccount;
            }
            for ($i = 0; $i < $count; $i++) {
                if (isset($analysed[$index])) {
                    $assignments[$index] = (int) $accountId;
                    $index++;
                }
            }
        }

        if (!empty($overLimitAccounts)) {
            return redirect()->route('campaigns.recipients.analyse', $campaignId)
                             ->with('error', "⚠️ Each Gmail account can take up to {$maxPerAccount} recipients per campaign. Please reduce the split for the highlighted accounts.");
        }

        $overflow = count($analysed) - count($assignments);
        if ($overflow > 0) {
            $accountsNeeded = (int) ceil($overflow / $maxPerAccount);
            return redirect()->route('campaigns.recipients.analyse', $campaignId)
                             ->with('error', "⚠️ {$overflow} recipient(s) are not assigned. Each Gmail account can take up to {$maxPerAccount} recipients. Connect {$accountsNeeded} more Gmail account(s) or reduce recipients.");
        }

        Log::info('Confirm: assignments built', [
            'total_assigned' => count($assignments),
            'total_analysed' => count($analysed),
        ]);

        $saved   = 0;
        $skipped = 0;

        foreach ($analysed as $idx => $recipient) {
            $accountId = $assignments[$idx] ?? null;
            $useType = $request->input("use_types.$idx", 'company');
            $useType = $useType === 'personal' ? 'personal' : 'company';
            $personalizationType = $useType === 'personal' ? 'first_name' : 'company_name';

            if (!$accountId) {
                Log::warning('Confirm: no account assigned for recipient', [
                    'index' => $idx,
                    'email' => $recipient['email'],
                ]);
                $skipped++;
                continue;
            }

            $firstName = trim((string)($request->first_names[$idx] ?? $recipient['first_name'] ?? ''));
            $companyName = trim((string)($request->company_names[$idx] ?? $recipient['company_name'] ?? ''));

            Recipient::create([
                'campaign_id'          => $campaignId,
                'gmail_account_id'     => $accountId,
                'email'                => $recipient['email'],
                'first_name'           => $firstName,
                'company_name'         => $companyName,
                'personalization_type' => $personalizationType,
                'status'               => 'pending',
                'is_bounced'           => false,
            ]);

            // ── Upsert into master Leads Saver list ──
            $lead = Lead::firstOrNew([
                'user_id' => Auth::id(),
                'email'   => strtolower($recipient['email']),
            ]);

            $lead->fill([
                'first_name'         => $firstName ?: ($lead->first_name ?? ''),
                'company_name'       => $companyName ?: ($lead->company_name ?? ''),
                'domain'             => $campaign->domain ?: $lead->domain,
                'source_campaign_id' => $campaignId,
                'status'             => $lead->exists ? $lead->status : 'saved',
            ]);
            $lead->save();

            $saved++;
        }

        session()->forget('analysed_recipients_' . $campaignId);

        Log::info('Confirm: recipients saved', [
            'saved'   => $saved,
            'skipped' => $skipped,
        ]);

        return redirect()->route('campaigns.show', $campaignId)
                         ->with('success', "✅ {$saved} recipients added!" . ($skipped > 0 ? " {$skipped} skipped." : ''));
    }

    // ============================================================
    // CREATE DRAFTS — BATCHED
    // ============================================================
   // ============================================================
// CREATE DRAFTS — BATCHED (small batches + inter-request pacing)
// ============================================================
public function createDraftsBatch(Request $request, $campaignId)
{
    set_time_limit(0);
    ini_set('max_execution_time', 0);

    $campaign = Campaign::where('id', $campaignId)
                        ->where('user_id', Auth::id())
                        ->with(['personalInitialTemplate', 'companyInitialTemplate'])
                        ->firstOrFail();

    // Smaller batch = shorter request = less chance of hitting proxy/server
    // timeouts, and less chance of bursting Gmail's rate limits at once.
    $batchSize = 5;

    $pendingRecipients = Recipient::where('campaign_id', $campaignId)
                                  ->where('status', 'pending')
                                  ->take($batchSize)
                                  ->get();

    if ($pendingRecipients->isEmpty()) {
        return response()->json([
            'success'   => true,
            'done'      => true,
            'created'   => 0,
            'failed'    => 0,
            'remaining' => 0,
        ]);
    }

    $created = 0;
    $failed  = 0;
    $rateLimited = false;

    foreach ($pendingRecipients as $recipient) {
        try {
            $usePersonal = ($recipient->personalization_type === 'first_name');
            $template = null;

            if ($usePersonal) {
                $template = $campaign->personalInitialTemplate;
                if (!$template) {
                    $template = Template::where('user_id', Auth::id())
                        ->where('type', 'personal')
                        ->where('category', 'initial')
                        ->orderBy('created_at', 'desc')
                        ->first();
                }
            }

            if (!$template) {
                $template = $campaign->companyInitialTemplate;
                if (!$template) {
                    $template = Template::where('user_id', Auth::id())
                        ->where('type', 'company')
                        ->where('category', 'initial')
                        ->orderBy('created_at', 'desc')
                        ->first();
                }
            }

            if (!$template) {
                Log::warning('Draft batch: no initial template found', [
                    'recipient' => $recipient->email,
                    'personalization_type' => $recipient->personalization_type,
                ]);
                $failed++;
                continue;
            }

            // Anti-spam guard: max 25 emails drafted/sent per Gmail account per campaign.
            $accountSentOrDrafted = Recipient::where('campaign_id', $campaignId)
                ->where('gmail_account_id', $recipient->gmail_account_id)
                ->whereIn('status', ['draft_created', 'sent', 'replied'])
                ->count();
            $accountFollowups = Followup::where('campaign_id', $campaignId)
                ->whereHas('recipient', fn($q) => $q->where('gmail_account_id', $recipient->gmail_account_id))
                ->count();
            if (($accountSentOrDrafted + $accountFollowups) >= 25) {
                $failed++;
                continue;
            }

            $gmailAccount = GmailAccount::find($recipient->gmail_account_id);

            if (!$gmailAccount) {
                Log::warning('Draft batch: Gmail account not found', [
                    'recipient'        => $recipient->email,
                    'gmail_account_id' => $recipient->gmail_account_id,
                ]);
                $failed++;
                continue;
            }

            $gmailService = new GmailService($gmailAccount);

            $subject = str_replace(
                ['{{first_name}}', '{{company_name}}', '{{domain}}'],
                [$recipient->first_name, $recipient->company_name, $campaign->domain],
                $template->subject
            );

            $body = str_replace(
                ['{{first_name}}', '{{company_name}}', '{{domain}}'],
                [$recipient->first_name, $recipient->company_name, $campaign->domain],
                $template->body
            );

            $result = $gmailService->createDraft($recipient->email, $subject, $body);

            if ($result['success']) {
                $recipient->update([
                    'status'     => 'draft_created',
                    'thread_id'  => $result['thread_id'],
                    'message_id' => $result['message_id'],
                    'draft_id'   => $result['draft_id'] ?? null,
                ]);

                if ($campaign->gmail_label_name) {
                    try {
                        $label = $gmailService->getOrCreateLabel($campaign->gmail_label_name);
                        if ($label['success']) {
                            $gmailService->addLabelToThread($result['thread_id'], $label['label_id']);
                        }
                    } catch (\Exception $e) {
                        Log::warning('Draft batch: label add failed (non-fatal)', [
                            'recipient' => $recipient->email,
                            'gmail'     => $gmailAccount->email,
                            'error'     => $e->getMessage(),
                        ]);
                    }
                }

                $created++;

            } else {
                // Detect Gmail rate-limit style failures so the frontend can
                // slow itself down instead of hammering harder.
                $errMsg = strtolower(json_encode($result));
                if (str_contains($errMsg, 'rate') || str_contains($errMsg, '429') || str_contains($errMsg, 'quota')) {
                    $rateLimited = true;
                }

                Log::warning('Draft batch: createDraft returned failure', [
                    'recipient' => $recipient->email,
                    'gmail'     => $gmailAccount->email,
                    'result'    => $result,
                ]);
                $failed++;
            }

        } catch (\Exception $e) {
            $errMsg = strtolower($e->getMessage());
            if (str_contains($errMsg, 'rate') || str_contains($errMsg, '429') || str_contains($errMsg, 'quota')) {
                $rateLimited = true;
            }

            Log::error('Draft batch: exception', [
                'recipient' => $recipient->email,
                'error'     => $e->getMessage(),
                'trace'     => $e->getTraceAsString(),
            ]);
            $failed++;
        }

        // Small pause between individual Gmail API calls within the batch —
        // spreads out 5 calls instead of firing them back-to-back.
        usleep(250000); // 250ms
    }

    $remaining = Recipient::where('campaign_id', $campaignId)
                           ->where('status', 'pending')
                           ->count();

    return response()->json([
        'success'      => true,
        'done'         => $remaining === 0,
        'created'      => $created,
        'failed'       => $failed,
        'remaining'    => $remaining,
        'rate_limited' => $rateLimited,
    ]);
}

// ============================================================
// CREATE FOLLOW-UP DRAFTS — BATCHED
// ============================================================
public function createFollowupsBatch(Request $request, $campaignId)
{
    set_time_limit(0);
    ini_set('max_execution_time', 0);

    $input = json_decode($request->getContent(), true) ?? [];

    $campaign = Campaign::where('id', $campaignId)
                        ->where('user_id', Auth::id())
                        ->with([])
                        ->firstOrFail();

    $price     = $input['price'] ?? null;
    $batchSize = 5;
    $offset    = (int) ($input['offset'] ?? 0);

    $templates = Template::where('user_id', Auth::id())
        ->where('type', 'company')
        ->where('category', 'followup')
        ->orderBy('created_at', 'asc')
        ->get();
    $followupTemplateCount = $templates->count();
    if ($followupTemplateCount === 0) {
        return response()->json([
            'success' => false,
            'error' => 'No company follow-up templates found. Create a company follow-up template first.',
        ], 422);
    }

    // Before moving to next follow-up, prioritize recipients missing earlier follow-ups.
    $base = Recipient::where('campaign_id', $campaignId)
        ->whereIn('status', ['draft_created', 'sent'])
        ->whereNotNull('thread_id')
        ->withCount(['followups as followups_count' => function ($q) use ($campaignId) {
            $q->where('campaign_id', $campaignId);
        }]);

    $totalSent = (clone $base)->count();

    $sentRecipients = (clone $base)
        ->having('followups_count', '<', $followupTemplateCount)
        ->orderBy('followups_count', 'asc')
        ->orderBy('id', 'asc')
        ->skip($offset)
        ->take($batchSize)
        ->get();

    // Backward-compatible: if offset paging skipped some, also catch any remaining missing.
    if ($sentRecipients->isEmpty() && $offset > 0) {
        $sentRecipients = (clone $base)
            ->having('followups_count', '<', $followupTemplateCount)
            ->orderBy('followups_count', 'asc')
            ->orderBy('id', 'asc')
            ->take($batchSize)
            ->get();
    }

    if ($sentRecipients->isEmpty()) {
        return response()->json([
            'success'   => true,
            'done'      => true,
            'created'   => 0,
            'skipped'   => 0,
            'failed'    => 0,
            'maxed'     => 0,
            'remaining' => 0,
        ]);
    }

    $created = 0;
    $skipped = 0;
    $failed  = 0;
    $maxed   = 0;
    $rateLimited = false;

    foreach ($sentRecipients as $recipient) {
        try {
            $doneCount    = Followup::where('campaign_id', $campaignId)
                                    ->where('recipient_id', $recipient->id)
                                    ->count();
            $nextSequence = $doneCount + 1;

            $alreadyExists = Followup::where('campaign_id', $campaignId)
                ->where('recipient_id', $recipient->id)
                ->where('sequence', $nextSequence)
                ->exists();
            if ($alreadyExists) {
                $skipped++;
                continue;
            }

            $template = Template::where('user_id', Auth::id())
                ->where('type', 'company')
                ->where('category', 'followup')
                ->orderBy('created_at', 'asc')
                ->skip($nextSequence - 1)
                ->first();

            if (!$template) {
                $maxed++;
                continue;
            }

            $gmailAccount = GmailAccount::find($recipient->gmail_account_id);

            if (!$gmailAccount) {
                Log::warning('Followup batch: Gmail account not found', [
                    'recipient'        => $recipient->email,
                    'gmail_account_id' => $recipient->gmail_account_id,
                ]);
                $failed++;
                continue;
            }

            $gmailService = new GmailService($gmailAccount);
            $threadData   = $gmailService->getThreadMessages($recipient->thread_id);

            $subject = 'Re: ' . str_replace(
                ['{{first_name}}', '{{company_name}}', '{{domain}}'],
                [$recipient->first_name, $recipient->company_name, $campaign->domain],
                $template->subject
            );

            $body = str_replace(
                ['{{first_name}}', '{{company_name}}', '{{domain}}', '{{price}}'],
                [$recipient->first_name, $recipient->company_name, $campaign->domain, $price ?? ''],
                $template->body
            );

            $result = $gmailService->createFollowUpDraft(
                $recipient->email,
                $subject,
                $body,
                $recipient->thread_id,
                $threadData['success'] ? $threadData['message_id'] : null,
                $threadData['success'] ? $threadData['references']  : null,
            );

            if ($result['success']) {
                Followup::create([
                    'campaign_id'  => $campaignId,
                    'recipient_id' => $recipient->id,
                    'template_id'  => $template->id,
                    'draft_id'     => $result['draft_id'],
                    'thread_id'    => $result['thread_id'],
                    'price'        => $price ?: null,
                    'sequence'     => $nextSequence,
                    'status'       => 'draft_created',
                ]);

                $created++;

            } else {
                $errMsg = strtolower(json_encode($result));
                if (str_contains($errMsg, 'rate') || str_contains($errMsg, '429') || str_contains($errMsg, 'quota')) {
                    $rateLimited = true;
                }

                Log::warning('Followup batch: createFollowUpDraft returned failure', [
                    'recipient' => $recipient->email,
                    'gmail'     => $gmailAccount->email,
                    'result'    => $result,
                ]);
                $failed++;
            }

        } catch (\Exception $e) {
            $errMsg = strtolower($e->getMessage());
            if (str_contains($errMsg, 'rate') || str_contains($errMsg, '429') || str_contains($errMsg, 'quota')) {
                $rateLimited = true;
            }

            Log::error('Followup batch: exception', [
                'recipient' => $recipient->email,
                'error'     => $e->getMessage(),
                'trace'     => $e->getTraceAsString(),
            ]);
            $failed++;
        }

        usleep(250000); // 250ms between recipients
    }

    $nextOffset = $offset + $batchSize;
    $remaining  = max(0, $totalSent - $nextOffset);
    $done       = $nextOffset >= $totalSent;

    return response()->json([
        'success'      => true,
        'done'         => $done,
        'created'      => $created,
        'skipped'      => $skipped,
        'failed'       => $failed,
        'maxed'        => $maxed,
        'next_offset'  => $nextOffset,
        'remaining'    => $remaining,
        'rate_limited' => $rateLimited,
    ]);
}

    // ============================================================
    // MARK RECIPIENTS AS SENT
    // ============================================================
    public function markSent(Request $request, $campaignId)
    {
        $request->validate(['recipient_ids' => 'required|array']);

        Recipient::where('campaign_id', $campaignId)
                 ->whereIn('id', $request->recipient_ids)
                 ->update(['status' => 'sent']);

        // Keep the master Leads Saver in sync
        $emails = Recipient::where('campaign_id', $campaignId)
                           ->whereIn('id', $request->recipient_ids)
                           ->pluck('email')
                           ->map(fn($e) => strtolower($e))
                           ->all();

        if (!empty($emails)) {
            \App\Models\Lead::where('user_id', Auth::id())
                            ->whereIn('email', $emails)
                            ->where('status', 'saved')
                            ->update(['status' => 'contacted']);
        }

        return redirect()->route('campaigns.show', $campaignId)
                         ->with('success', '✅ Recipients marked as sent!');
    }

    // ============================================================
    // MARK RECIPIENT AS REPLIED
    // ============================================================
    public function markReplied(Request $request, $campaignId)
    {
        $request->validate(['recipient_id' => 'required|exists:recipients,id']);

        $recipient = Recipient::where('id', $request->recipient_id)
                              ->where('campaign_id', $campaignId)
                              ->firstOrFail();

        $recipient->update(['status' => 'replied']);

        // Keep the master Leads Saver in sync
        \App\Models\Lead::where('user_id', Auth::id())
                        ->where('email', strtolower($recipient->email))
                        ->where('status', '!=', 'sold')
                        ->update(['status' => 'replied']);

        return redirect()->route('campaigns.show', $campaignId)
                         ->with('success', '✅ Marked as replied!');
    }
}