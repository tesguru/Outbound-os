<?php

namespace App\Http\Controllers;

use App\Jobs\CreateRecipientDraftJob;
use App\Jobs\CreateRecipientFollowupJob;
use App\Models\Campaign;
use App\Models\Followup;
use App\Models\Recipient;
use App\Models\Template;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CampaignJobController extends Controller
{
    public function dispatchDrafts(int $campaignId): JsonResponse
    {
        $campaign = $this->findCampaign($campaignId);

        $hasCompany = Template::where('user_id', Auth::id())->where('type', 'company')->where('category', 'initial')->exists();
        $hasPersonal = Template::where('user_id', Auth::id())->where('type', 'personal')->where('category', 'initial')->exists();
        if (! $hasCompany && ! $hasPersonal) {
            return response()->json(['success' => false, 'error' => 'Create an initial template before creating drafts.'], 422);
        }

        $pending = $campaign->recipients()->where('status', 'pending')->orderBy('id')->get();
        foreach ($pending as $recipient) {
            CreateRecipientDraftJob::dispatch($recipient->id);
        }

        $campaign->update(['draft_jobs_dispatched_at' => now()]);

        return response()->json([
            'success' => true,
            'dispatched' => $pending->count(),
            'remaining' => $campaign->recipients()->where('status', 'pending')->count(),
        ]);
    }

    public function dispatchFollowups(Request $request, int $campaignId): JsonResponse
    {
        $campaign = $this->findCampaign($campaignId);
        $price = $request->input('price');
        $price = is_string($price) && trim($price) !== '' ? trim($price) : null;

        $templates = Template::where('user_id', Auth::id())
            ->where('type', 'company')->where('category', 'followup')
            ->orderBy('created_at', 'asc')->pluck('id');

        if ($templates->isEmpty()) {
            return response()->json([
                'success' => false,
                'error' => 'No company follow-up templates found. Create a company follow-up template first.',
            ], 422);
        }

        $eligible = $campaign->recipients()
            ->whereIn('status', ['draft_created', 'sent'])
            ->whereNotNull('thread_id')
            ->withCount(['followups as followups_count' => fn ($q) => $q->where('campaign_id', $campaign->id)])
            ->get();

        $dispatched = 0;
        foreach ($eligible as $recipient) {
            for ($sequence = $recipient->followups_count + 1; $sequence <= $templates->count(); $sequence++) {
                $exists = Followup::where('campaign_id', $campaign->id)
                    ->where('recipient_id', $recipient->id)
                    ->where('sequence', $sequence)
                    ->exists();
                if ($exists) {
                    continue;
                }
                CreateRecipientFollowupJob::dispatch($recipient->id, $sequence, $price);
                $dispatched++;
            }
        }

        $campaign->update(['followup_jobs_dispatched_at' => now()]);

        return response()->json(['success' => true, 'dispatched' => $dispatched]);
    }

    public function progress(int $campaignId): JsonResponse
    {
        $campaign = $this->findCampaign($campaignId);

        $statusCounts = $campaign->recipients()
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $followupCount = Followup::where('campaign_id', $campaign->id)->count();
        $followupTemplates = Template::where('user_id', Auth::id())
            ->where('type', 'company')->where('category', 'followup')->count();
        $eligibleRecipients = $campaign->recipients()
            ->whereIn('status', ['draft_created', 'sent'])->whereNotNull('thread_id')->count();

        return response()->json([
            'success' => true,
            'pending' => (int) ($statusCounts['pending'] ?? 0),
            'draft_created' => (int) ($statusCounts['draft_created'] ?? 0),
            'sent' => (int) ($statusCounts['sent'] ?? 0),
            'replied' => (int) ($statusCounts['replied'] ?? 0),
            'bounced' => (int) ($statusCounts['bounced'] ?? 0),
            'draft_errors' => $campaign->recipients()->whereNotNull('draft_error')->count(),
            'followups_done' => $followupCount,
            'followups_target' => $eligibleRecipients * $followupTemplates,
            'pending_jobs' => DB::table('jobs')->where('queue', config('reacher.queue', 'default'))->count(),
        ]);
    }

    private function findCampaign(int $id): Campaign
    {
        return Campaign::where('id', $id)->where('user_id', Auth::id())->firstOrFail();
    }
}
