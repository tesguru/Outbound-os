<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignWebsite;
use App\Models\GmailAccount;
use App\Models\Template;
use App\Models\Recipient;
use App\Services\GmailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class CampaignController extends Controller
{
    // ============================================================
    // INDEX
    // ============================================================
    public function index()
    {
        $campaigns = Campaign::where('user_id', Auth::id())
                             ->withCount('recipients')
                             ->with(['initialTemplate', 'gmailAccounts'])
                             ->orderBy('created_at', 'desc')
                             ->get();

        return view('campaigns.index', compact('campaigns'));
    }

    // ============================================================
    // CREATE
    // ============================================================
    public function create()
    {
        $gmailAccounts = GmailAccount::where('user_id', Auth::id())
                                     ->where('is_active', true)
                                     ->get();

        return view('campaigns.create', compact('gmailAccounts'));
    }

    // ============================================================
    // STORE
    // ============================================================
    public function store(Request $request)
    {
        set_time_limit(120);

        $request->validate([
            'name'               => 'required|string|max:255',
            'domain'             => 'required|string|max:255',
            'emails'             => 'required|string',
            'gmail_accounts'     => 'required|array|min:1',
            'gmail_accounts.*'   => 'exists:gmail_accounts,id',
            'recipient_limits'   => 'required|array',
            'recipient_limits.*' => 'required|integer|min:1|max:25',
        ]);

        $domainValue = trim((string) $request->domain);

        $rawEmails = preg_split('/[\s,;]+/', (string) $request->input('emails'));
        $emails = array_values(array_unique(array_filter(array_map(function ($email) {
            $email = strtolower(trim((string) $email));
            $email = rtrim($email, ".,;:!?|/\\");
            return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
        }, $rawEmails ?? []))));

        if (empty($emails)) {
            return back()->withInput()->with('error', '⚠️ No valid emails found. Please paste valid leads.');
        }

        $selectedAccountIds = array_values(array_unique($request->input('gmail_accounts', [])));
        $limitInputs = $request->input('recipient_limits', []);
        $capacity = 0;
        foreach ($selectedAccountIds as $index => $accountId) {
            $limit = (int) ($limitInputs[$index] ?? 25);
            $capacity += max(1, min(25, $limit));
        }

        if (count($emails) > $capacity) {
            $needed = count($emails) - $capacity;
            $accountsNeeded = (int) ceil($needed / 25);
            return back()->withInput()->with('error', "⚠️ " . count($emails) . " unique leads detected, but selected Gmail capacity is {$capacity}. Connect/select at least {$accountsNeeded} more Gmail account(s) or reduce leads.");
        }

        // Create the campaign
        $campaign = Campaign::create([
            'user_id'                      => Auth::id(),
            'name'                         => $request->name,
            'domain'                       => $domainValue,
            'template_type'                => null,
            'initial_template_id'          => null,
            'personal_initial_template_id' => null,
            'company_initial_template_id'  => null,
            'gmail_label_id'               => null,
            'gmail_label_name'             => null,
            'status'                       => 'active',
        ]);

        // Attach all Gmail accounts with their limits
        foreach ($selectedAccountIds as $index => $accountId) {
            $limit = (int) ($limitInputs[$index] ?? 25);
            $campaign->gmailAccounts()->attach($accountId, [
                'recipient_limit' => max(1, min(25, $limit)),
            ]);
        }

        // ── Track this domain in the Domain CRM (auto-create if missing) ──
        \App\Models\Domain::firstOrCreate(
            ['user_id' => Auth::id(), 'domain' => $domainValue],
            ['price' => 0, 'currency' => 'USD', 'status' => 'outbounding']
        );

        // ── Create Gmail label on EVERY account via queued jobs ──────────
        // Keeps campaign creation fast. Each account gets its own copy of
        // the label; the first account saves the reference on the campaign.
        foreach ($selectedAccountIds as $index => $accountId) {
            \App\Jobs\CreateCampaignLabelJob::dispatch(
                $campaign->id,
                (int) $accountId,
                $index === 0
            );
        }

        $analysed = [];
        foreach ($emails as $email) {
            $extracted = GmailService::extractNamesFromEmail($email);

            $analysed[] = [
                'email'        => $email,
                'first_name'   => $extracted['first_name'],
                'company_name' => $extracted['company_name'],
                'real_name'    => null,
                'use_type'     => 'first_name',
            ];
        }

        session(['analysed_recipients_' . $campaign->id => $analysed]);

        return redirect()->route('campaigns.recipients.analyse', $campaign->id)
                         ->with('success', '✅ Campaign created! ' . count($analysed) . ' unique leads ready. Review and split them across accounts.');
    }

    // ============================================================
    // SHOW
    // ============================================================
    public function show($id)
    {
        $campaign = Campaign::where('id', $id)
                            ->where('user_id', Auth::id())
                            ->with([
                                'companyInitialTemplate',
                                'gmailAccounts.recipients' => function ($q) use ($id) {
                                    $q->where('campaign_id', $id);
                                },
                                'websites',
                            ])
                            ->firstOrFail();

        $statusCounts = [
            'pending'       => $campaign->recipients()->where('status', 'pending')->count(),
            'draft_created' => $campaign->recipients()->where('status', 'draft_created')->count(),
            'sent'          => $campaign->recipients()->where('status', 'sent')->count(),
            'replied'       => $campaign->recipients()->where('status', 'replied')->count(),
            'bounced'       => $campaign->recipients()->where('status', 'bounced')->count(),
        ];

        return view('campaigns.show', compact('campaign', 'statusCounts'));
    }

    // ============================================================
    // DESTROY
    // ============================================================
    public function destroy($id)
    {
        $campaign = Campaign::where('id', $id)
                            ->where('user_id', Auth::id())
                            ->with(['recipients.gmailAccount', 'followups.recipient.gmailAccount'])
                            ->firstOrFail();

        $deletedDrafts = 0;
        $failedDrafts  = 0;

        // Delete Gmail drafts created by this campaign only.
        // We group by Gmail account so we reuse one authenticated service per account.
        $draftsByAccount = [];

        foreach ($campaign->recipients as $recipient) {
            if (!$recipient->draft_id || !$recipient->gmailAccount) {
                continue;
            }
            $accountId = $recipient->gmail_account_id;
            $draftsByAccount[$accountId]['account'] = $recipient->gmailAccount;
            $draftsByAccount[$accountId]['draft_ids'][] = $recipient->draft_id;
        }

        foreach ($campaign->followups as $followup) {
            if (!$followup->draft_id || !$followup->recipient || !$followup->recipient->gmailAccount) {
                continue;
            }
            $accountId = $followup->recipient->gmail_account_id;
            $draftsByAccount[$accountId]['account'] = $followup->recipient->gmailAccount;
            $draftsByAccount[$accountId]['draft_ids'][] = $followup->draft_id;
        }

        // Only campaign-created drafts are deleted. Sent Gmail messages are not touched.
        foreach ($draftsByAccount as $payload) {
            $gmailService = new GmailService($payload['account']);
            $draftIds = array_values(array_unique(array_filter($payload['draft_ids'])));

            foreach ($draftIds as $draftId) {
                $result = $gmailService->deleteDraft($draftId);
                if ($result['success']) {
                    $deletedDrafts++;
                } else {
                    $failedDrafts++;
                }
            }
        }

        $campaign->delete();

        $message = '✅ Campaign deleted.';
        if ($deletedDrafts > 0 || $failedDrafts > 0) {
            $message .= " Gmail drafts cleanup: {$deletedDrafts} deleted";
            if ($failedDrafts > 0) {
                $message .= ", {$failedDrafts} could not be deleted";
            }
            $message .= '.';
        }

        return redirect()->route('campaigns.index')
                         ->with('success', $message);
    }
}