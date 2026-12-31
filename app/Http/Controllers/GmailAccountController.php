<?php

namespace App\Http\Controllers;

use App\Models\GmailAccount;
use App\Services\GmailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GmailAccountController extends Controller
{
    public function index()
    {
        $accounts = GmailAccount::where('user_id', Auth::id())->get();
        return view('gmail-accounts.index', compact('accounts'));
    }

    public function destroy($id)
    {
        $account = GmailAccount::where('id', $id)
                               ->where('user_id', Auth::id())
                               ->firstOrFail();
        $account->delete();

        return redirect()->route('gmail-accounts.index')
                         ->with('success', '✅ Account removed successfully!');
    }

    public function toggleActive($id)
    {
        $account = GmailAccount::where('id', $id)
                               ->where('user_id', Auth::id())
                               ->firstOrFail();

        $account->update(['is_active' => !$account->is_active]);

        return redirect()->route('gmail-accounts.index')
                         ->with('success', '✅ Account status updated!');
    }

    public function updateLimit($id)
    {
        $account = GmailAccount::where('id', $id)
                               ->where('user_id', Auth::id())
                               ->firstOrFail();

        $account->update([
            'daily_limit' => request()->validate([
                'daily_limit' => 'required|integer|min:1|max:25'
            ])['daily_limit']
        ]);

        return redirect()->route('gmail-accounts.index')
                         ->with('success', '✅ Daily limit updated!');
    }

    public function labels($id)
    {
        $account = GmailAccount::where('id', $id)
                               ->where('user_id', Auth::id())
                               ->firstOrFail();
        $service = new GmailService($account);
        $result = $service->listLabels();
        return response()->json($result);
    }

    public function deleteLabel(Request $request, $id)
    {
        $account = GmailAccount::where('id', $id)
                               ->where('user_id', Auth::id())
                               ->firstOrFail();
        $request->validate([
            'label_id' => 'nullable|string',
            'label_ids' => 'nullable|array',
            'label_ids.*' => 'string',
        ]);
        $service = new GmailService($account);

        $ids = $request->input('label_ids', []);
        if ($request->filled('label_id')) {
            $ids[] = $request->input('label_id');
        }
        $ids = array_values(array_unique(array_filter($ids, fn($v) => is_string($v) && trim($v) !== '')));

        if (empty($ids)) {
            return response()->json(['success' => false, 'error' => 'No labels selected.'], 422);
        }

        $deleted = 0;
        $failed = [];
        foreach ($ids as $labelId) {
            $result = $service->deleteLabel($labelId);
            if (!empty($result['success'])) {
                $deleted++;
            } else {
                $failed[] = ['id' => $labelId, 'error' => $result['error'] ?? 'Unknown error'];
            }
        }

        return response()->json([
            'success' => count($failed) === 0,
            'deleted' => $deleted,
            'failed' => $failed,
            'error' => count($failed) ? ('Some labels could not be deleted (' . count($failed) . ').') : null,
        ]);
    }
}