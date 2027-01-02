<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Thin client for the self-hosted Reacher HTTP backend.
 *
 * Official endpoint (reacherhq/check-if-email-exists):
 *   POST {REACHER_BASE_URL}/v0/check_email
 *   Body: {"to_email": "someone@example.com"}
 *   Optional header: x-reacher-secret
 *
 * Only documented response fields are read. Internal Reacher errors are
 * logged server-side and never exposed to the browser.
 */
class ReacherService
{
    public function verify(string $email): array
    {
        $this->throttle();

        $started = microtime(true);
        $email = trim($email);

        $headers = ['Accept' => 'application/json'];
        $secret = (string) config('reacher.secret', '');
        if ($secret !== '') {
            $headers['x-reacher-secret'] = $secret;
        }

        $url = config('reacher.base_url') . '/v0/check_email';

        try {
            $response = Http::withHeaders($headers)
                ->timeout((int) config('reacher.timeout', 25))
                ->connectTimeout((int) config('reacher.connect_timeout', 5))
                ->post($url, ['to_email' => $email]);
        } catch (ConnectionException $e) {
            $duration = $this->durationMs($started);
            $timeout = str_contains(strtolower($e->getMessage()), 'timed out')
                || str_contains(strtolower($e->getMessage()), 'timeout');
            $status = $timeout ? 'TIMEOUT' : 'ERROR';

            Log::warning('Reacher connection failure', [
                'email' => $email,
                'status' => $status,
                'error' => $e->getMessage(),
            ]);

            return $this->result($status, [], $duration, [], $status === 'ERROR' ? $e->getMessage() : 'Reacher request timed out', true);
        } catch (Throwable $e) {
            Log::error('Reacher unexpected failure', ['email' => $email, 'error' => $e->getMessage()]);

            return $this->result('ERROR', [], $this->durationMs($started), [], 'Unexpected verification error', false);
        }

        $duration = $this->durationMs($started);

        if ($response->failed()) {
            Log::warning('Reacher HTTP error', [
                'email' => $email,
                'http_status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            $retryable = $response->status() >= 500 || $response->status() === 429;

            return $this->result(
                $response->status() === 429 || $response->status() === 504 ? 'TIMEOUT' : 'ERROR',
                [],
                $duration,
                ['http_status' => $response->status()],
                'Reacher returned HTTP ' . $response->status(),
                $retryable
            );
        }

        $data = $response->json();
        if (! is_array($data)) {
            Log::warning('Reacher non-JSON response', ['email' => $email]);

            return $this->result('ERROR', [], $duration, [], 'Invalid response from verification engine', false);
        }

        return array_merge($this->normalize($data, $duration), ['retryable' => false]);
    }

    /**
     * Map documented Reacher fields onto our application statuses.
     * UNKNOWN is never treated as INVALID.
     */
    public function normalize(array $data, int $durationMs = 0): array
    {
        $syntax = is_array($data['syntax'] ?? null) ? $data['syntax'] : [];
        $mx = is_array($data['mx'] ?? null) ? $data['mx'] : [];
        $smtp = is_array($data['smtp'] ?? null) ? $data['smtp'] : [];
        $misc = is_array($data['misc'] ?? null) ? $data['misc'] : [];

        $records = array_values(array_filter(is_array($mx['records'] ?? null) ? $mx['records'] : []));
        $disposable = (bool) ($misc['is_disposable'] ?? false);
        $roleBased = (bool) ($misc['is_role_account'] ?? false);
        $catchAll = (bool) ($smtp['is_catch_all'] ?? false);
        $reachable = strtolower((string) ($data['is_reachable'] ?? 'unknown'));

        $status = 'UNKNOWN';

        if (array_key_exists('is_valid_syntax', $syntax) && $syntax['is_valid_syntax'] === false) {
            $status = 'INVALID';
        } elseif ($disposable) {
            $status = 'DISPOSABLE';
        } elseif (array_key_exists('accepts_mail', $mx) && ($mx['accepts_mail'] === false || empty($records))) {
            $status = 'INVALID';
        } elseif ($roleBased) {
            $status = 'ROLE_BASED';
        } elseif ($catchAll) {
            $status = 'CATCH_ALL';
        } elseif ($reachable === 'safe'
            && ($smtp['is_disabled'] ?? false) === false
            && ($smtp['has_full_inbox'] ?? false) === false
            && ($smtp['is_deliverable'] ?? null) !== false) {
            // Conservative: only documented "safe" results are shown as VALID.
            // Reacher "risky" / "unknown" results are never claimed as deliverable.
            $status = 'VALID';
        } elseif (($smtp['is_disabled'] ?? false) === true
            || ($reachable === 'invalid' && ($smtp['can_connect_smtp'] ?? false) === true)) {
            $status = 'INVALID';
        }

        $smtpResponse = trim(implode('; ', array_filter([
            'reachable=' . ($data['is_reachable'] ?? 'unknown'),
            'can_connect_smtp=' . $this->boolText($smtp['can_connect_smtp'] ?? null),
            'is_deliverable=' . $this->boolText($smtp['is_deliverable'] ?? null),
            'is_disabled=' . $this->boolText($smtp['is_disabled'] ?? null),
            'has_full_inbox=' . $this->boolText($smtp['has_full_inbox'] ?? null),
            'is_catch_all=' . $this->boolText($smtp['is_catch_all'] ?? null),
            'accepts_mail=' . $this->boolText($mx['accepts_mail'] ?? null),
        ])));

        return [
            'status' => $status,
            'mx_records' => $records,
            'is_disposable' => $disposable,
            'is_role_based' => $roleBased,
            'is_catch_all' => $catchAll,
            'smtp_response' => $smtpResponse,
            'verification_duration_ms' => $durationMs,
            'raw_response' => $data,
            'retryable' => false,
        ];
    }

    private function result(
        string $status,
        array $mxRecords,
        int $durationMs,
        array $rawResponse,
        string $smtpResponse,
        bool $retryable
    ): array {
        return [
            'status' => $status,
            'mx_records' => $mxRecords,
            'is_disposable' => false,
            'is_role_based' => false,
            'is_catch_all' => false,
            'smtp_response' => $smtpResponse,
            'verification_duration_ms' => $durationMs,
            'raw_response' => $rawResponse,
            'retryable' => $retryable,
        ];
    }

    private function durationMs(float $started): int
    {
        return max(1, (int) round((microtime(true) - $started) * 1000));
    }

    /**
     * Serialize and space out outgoing verification requests across workers.
     * MX servers (especially Gmail) often reply "421 too many connections"
     * when several checks start at the same time.
     */
    private function throttle(): void
    {
        $intervalMs = (int) config('reacher.min_interval_ms', 1000);
        if ($intervalMs <= 0) {
            return;
        }

        $lockSeconds = max(15, (int) ceil($intervalMs / 1000) + 45);

        Cache::lock('reacher-throttle', $lockSeconds)->block($lockSeconds, function () use ($intervalMs) {
            $now = (int) round(microtime(true) * 1000);
            $last = (int) Cache::get('reacher-last-request-ms', 0);
            $wait = $last > 0 ? $intervalMs - ($now - $last) : 0;

            if ($wait > 0) {
                usleep($wait * 1000);
            }

            Cache::put('reacher-last-request-ms', (int) round(microtime(true) * 1000), 30);
        });
    }

    private function boolText($value): string
    {
        if ($value === null) {
            return 'null';
        }

        return $value ? 'true' : 'false';
    }
}
