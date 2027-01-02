<?php

namespace App\Http\Controllers;

use App\Http\Requests\VerifyEmailsRequest;
use App\Models\EmailVerification;
use App\Models\VerificationBatch;
use App\Services\EmailParser;
use App\Services\VerificationBatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VerificationController extends Controller
{
    public function __construct(
        private readonly EmailParser $parser,
        private readonly VerificationBatchService $batches,
    ) {}

    public function dashboard(): View
    {
        $userId = auth()->id();
        $base = EmailVerification::whereHas('batch', fn ($q) => $q->where('user_id', $userId));

        $verificationStats = [
            'total_verified' => (clone $base)->processed()->count(),
            'valid' => (clone $base)->whereIn('status', ['VALID', 'DISPOSABLE', 'ROLE_BASED'])->count(),
            'invalid' => (clone $base)->where('status', 'INVALID')->count(),
            'unknown' => (clone $base)->whereIn('status', ['UNKNOWN', 'BLOCKED', 'TIMEOUT'])->count(),
            'catch_all' => (clone $base)->where('status', 'CATCH_ALL')->count(),
            'batches' => VerificationBatch::where('user_id', $userId)->count(),
        ];

        $recentBatches = VerificationBatch::where('user_id', $userId)
            ->orderBy('created_at', 'desc')->limit(5)->get();

        return view('dashboard', compact('verificationStats', 'recentBatches'));
    }

    public function index(): View
    {
        $recentBatches = VerificationBatch::where('user_id', auth()->id())
            ->orderBy('created_at', 'desc')->limit(5)->get();

        return view('verification.verify', compact('recentBatches'));
    }

    public function store(VerifyEmailsRequest $request): RedirectResponse
    {
        $parsed = $this->parser->parse((string) $request->input('emails'));

        if ($parsed['emails'] === []) {
            return back()->withInput()
                ->with('error', 'No valid email addresses found. Check the pasted text and try again.');
        }

        $max = (int) config('reacher.max_emails_per_batch', 5000);
        if (count($parsed['emails']) > $max) {
            return back()->withInput()
                ->with('error', "This batch has " . count($parsed['emails']) . " unique emails; the limit is {$max}. Please split the list.");
        }

        $batch = $this->batches->createFromText(
            auth()->id(),
            (string) $request->input('emails'),
            $request->input('name')
        );

        return redirect()->route('verification.batches.show', $batch)
            ->with('success', "Batch #{$batch->id} created with {$batch->total_emails} emails. Verification is running in the background.");
    }

    public function batches(): View
    {
        $batches = VerificationBatch::where('user_id', auth()->id())
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return view('verification.batches', compact('batches'));
    }

    public function show(Request $request, int $batch): View
    {
        $record = $this->findBatch($batch);
        $statuses = EmailVerification::STATUSES;

        return view('verification.show', compact('record', 'statuses'));
    }

    public function results(Request $request, int $batch): JsonResponse
    {
        $record = $this->findBatch($batch);
        $status = strtoupper((string) $request->query('status', ''));
        $search = trim((string) $request->query('search', ''));

        $query = $record->verifications();

        if ($status !== '' && in_array($status, EmailVerification::STATUSES, true)) {
            $query->where('status', $status);
        }
        if ($search !== '') {
            $like = '%' . strtolower(addcslashes($search, '%_\\')) . '%';
            $query->whereRaw('(LOWER(normalized_email) LIKE ? OR LOWER(domain) LIKE ?)', [$like, $like]);
        }

        $rows = $query->orderBy('id')->paginate(25)->withQueryString();

        return response()->json([
            'batch' => [
                'id' => $record->id,
                'name' => $record->name,
                'total_emails' => $record->total_emails,
                'processed_emails' => $record->processed_emails,
                'valid_count' => $record->valid_count,
                'invalid_count' => $record->invalid_count,
                'unknown_count' => $record->unknown_count,
                'catch_all_count' => $record->catch_all_count,
                'error_count' => $record->error_count,
                'status' => $record->status,
                'created_at' => $record->created_at?->toDateTimeString(),
                'completed_at' => $record->completed_at?->toDateTimeString(),
            ],
            'results' => $rows->items(),
            'pagination' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'total' => $rows->total(),
                'per_page' => $rows->perPage(),
            ],
        ]);
    }

    public function copyEmails(Request $request, int $batch): JsonResponse
    {
        $record = $this->findBatch($batch);
        $status = strtoupper((string) $request->query('status', ''));

        $query = $record->verifications()->processed()->orderBy('id');
        $groups = [
            'VALID' => ['VALID', 'DISPOSABLE', 'ROLE_BASED'],
            'UNKNOWN' => ['UNKNOWN', 'BLOCKED', 'TIMEOUT'],
        ];
        if (isset($groups[$status])) {
            $query->whereIn('status', $groups[$status]);
        } elseif ($status !== '' && in_array($status, EmailVerification::STATUSES, true)) {
            $query->where('status', $status);
        }

        return response()->json([
            'emails' => $query->limit(5000)->pluck('email')->all(),
        ]);
    }

    public function pause(int $batch): RedirectResponse
    {
        $record = $this->findBatch($batch);
        $this->batches->pause($record);

        return back()->with('success', 'Batch paused. Pending verifications will wait until resumed.');
    }

    public function resume(int $batch): RedirectResponse
    {
        $record = $this->findBatch($batch);
        $this->batches->resume($record);

        return back()->with('success', 'Batch resumed.');
    }

    public function retryUnknown(int $batch): RedirectResponse
    {
        $count = $this->batches->retryUnknown($this->findBatch($batch));

        return back()->with('success', $count > 0
            ? "Re-queued {$count} unknown / timed-out email(s). Verification is running in the background."
            : 'No unknown or timed-out emails to retry.');
    }

    public function export(int $batch): StreamedResponse
    {
        return $this->batches->exportCsv($this->findBatch($batch));
    }

    private function findBatch(int $id): VerificationBatch
    {
        return VerificationBatch::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();
    }
}
