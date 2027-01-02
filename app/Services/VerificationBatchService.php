<?php

namespace App\Services;

use App\Jobs\VerifyEmailJob;
use App\Models\EmailVerification;
use App\Models\VerificationBatch;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VerificationBatchService
{
    public function __construct(private readonly EmailParser $parser) {}

    public function createFromText(int $userId, string $rawText, ?string $name = null): VerificationBatch
    {
        $parsed = $this->parser->parse($rawText);

        $batch = VerificationBatch::create([
            'user_id' => $userId,
            'name' => $name ?: ('Verification ' . now()->format('M j, Y g:i A')),
            'total_emails' => count($parsed['emails']),
            'status' => VerificationBatch::STATUS_PENDING,
        ]);

        if ($parsed['emails'] === []) {
            $batch->update([
                'status' => VerificationBatch::STATUS_COMPLETED,
                'started_at' => now(),
                'completed_at' => now(),
            ]);

            return $batch;
        }

        $now = now();
        $rows = [];
        foreach ($parsed['emails'] as $item) {
            $rows[] = [
                'batch_id' => $batch->id,
                'email' => $item['email'],
                'normalized_email' => $item['normalized_email'],
                'domain' => $item['domain'],
                'status' => 'UNKNOWN',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Chunk inserts keep memory low for 500+ address batches.
        foreach (array_chunk($rows, 250) as $chunk) {
            EmailVerification::insert($chunk);
        }

        $this->dispatchPending($batch);

        return $batch;
    }

    public function dispatchPending(VerificationBatch $batch): void
    {
        if ($batch->status === VerificationBatch::STATUS_PAUSED) {
            return;
        }

        $batch->verifications()
            ->whereNull('verified_at')
            ->orderBy('id')
            ->chunkById(250, function ($verifications) {
                foreach ($verifications as $verification) {
                    VerifyEmailJob::dispatch($verification->id);
                }
            });
    }

    /**
     * Re-queue indeterminate results (UNKNOWN / BLOCKED / TIMEOUT / ERROR).
     * Confirmed VALID / INVALID / CATCH_ALL results are never overwritten.
     */
    public function retryUnknown(VerificationBatch $batch): int
    {
        $count = 0;

        $batch->verifications()
            ->whereNotNull('verified_at')
            ->whereIn('status', ['UNKNOWN', 'BLOCKED', 'TIMEOUT', 'ERROR'])
            ->orderBy('id')
            ->chunkById(250, function ($verifications) use (&$count) {
                foreach ($verifications as $verification) {
                    $verification->update([
                        'status' => 'UNKNOWN',
                        'mx_records' => null,
                        'is_disposable' => false,
                        'is_role_based' => false,
                        'is_catch_all' => false,
                        'smtp_response' => null,
                        'verification_duration_ms' => null,
                        'raw_response' => null,
                        'verified_at' => null,
                    ]);

                    VerifyEmailJob::dispatch($verification->id);
                    $count++;
                }
            });

        if ($count > 0 && $batch->status !== VerificationBatch::STATUS_PAUSED) {
            $batch->update([
                'status' => VerificationBatch::STATUS_PROCESSING,
                'completed_at' => null,
            ]);
            $this->refreshCounters($batch->fresh());
        }

        return $count;
    }

    public function refreshCounters(VerificationBatch $batch): void
    {
        $counts = $batch->verifications()
            ->processed()
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $get = fn (string $status) => (int) ($counts[$status] ?? 0);

        // Deliverable but flagged addresses (DISPOSABLE / ROLE_BASED) count as
        // valid deliverability results; CATCH_ALL and ERROR have their own counters.
        $valid = $get('VALID') + $get('DISPOSABLE') + $get('ROLE_BASED');
        $invalid = $get('INVALID');
        $unknown = $get('UNKNOWN') + $get('BLOCKED') + $get('TIMEOUT');
        $catchAll = $get('CATCH_ALL');
        $error = $get('ERROR');
        $processed = $valid + $invalid + $unknown + $catchAll + $error;

        $updates = [
            'processed_emails' => $processed,
            'valid_count' => $valid,
            'invalid_count' => $invalid,
            'unknown_count' => $unknown,
            'catch_all_count' => $catchAll,
            'error_count' => $error,
        ];

        if ($processed > 0 && ! $batch->started_at) {
            $updates['started_at'] = now();
        }

        if ($batch->status !== VerificationBatch::STATUS_PAUSED
            && $batch->status !== VerificationBatch::STATUS_FAILED) {
            $updates['status'] = $processed >= $batch->total_emails
                ? VerificationBatch::STATUS_COMPLETED
                : VerificationBatch::STATUS_PROCESSING;
        }

        if ($processed >= $batch->total_emails && $batch->total_emails > 0) {
            $updates['completed_at'] = now();
        }

        $batch->update($updates);
    }

    public function pause(VerificationBatch $batch): void
    {
        if ($batch->status === VerificationBatch::STATUS_COMPLETED) {
            return;
        }

        $batch->update([
            'status' => VerificationBatch::STATUS_PAUSED,
            'completed_at' => null,
        ]);
    }

    public function resume(VerificationBatch $batch): void
    {
        if ($batch->status === VerificationBatch::STATUS_COMPLETED) {
            return;
        }

        $batch->update([
            'status' => VerificationBatch::STATUS_PROCESSING,
            'completed_at' => null,
        ]);

        $this->dispatchPending($batch);
    }

    public function exportCsv(VerificationBatch $batch): StreamedResponse
    {
        $filename = 'verification-batch-' . $batch->id . '-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($batch) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Email', 'Status', 'Domain', 'MX Status', 'MX Records',
                'Disposable', 'Role-based', 'Catch-all',
                'Duration (ms)', 'Verified At', 'SMTP Response',
            ]);

            $batch->verifications()->orderBy('id')->chunkById(500, function ($rows) use ($out) {
                foreach ($rows as $row) {
                    $mxStatus = empty($row->mx_records) ? 'NO_MX' : 'HAS_MX';
                    fputcsv($out, [
                        $row->email,
                        $row->verified_at ? $row->status : 'PENDING',
                        $row->domain,
                        $mxStatus,
                        implode(' | ', $row->mx_records ?? []),
                        $row->is_disposable ? 'Yes' : 'No',
                        $row->is_role_based ? 'Yes' : 'No',
                        $row->is_catch_all ? 'Yes' : 'No',
                        $row->verification_duration_ms,
                        $row->verified_at?->toDateTimeString(),
                        $row->smtp_response,
                    ]);
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
