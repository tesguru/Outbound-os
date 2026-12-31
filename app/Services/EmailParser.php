<?php

namespace App\Services;

class EmailParser
{
    /**
     * Extract, normalize and deduplicate email addresses from pasted text.
     *
     * @return array{detected:int, valid_count:int, duplicates_removed:int, invalid_formats:int, emails:array<int,array{email:string,normalized_email:string,domain:string}>, invalid:array<int,string>}
     */
    public function parse(string $input): array
    {
        // Collapse "Display Name <user@domain.com>" into one email token before
        // splitting, so the display name is not counted as a separate entry.
        $collapsed = preg_replace('/[^\s,;]+?\s*<([^<>\s]+@[^<>\s]+)>/u', '$1', trim($input)) ?? trim($input);
        $tokens = preg_split('/[\s,;]+/u', $collapsed) ?: [];
        $tokens = array_values(array_filter(array_map('trim', $tokens), fn ($t) => $t !== ''));

        $detected = count($tokens);
        $valid = [];
        $invalid = [];

        foreach ($tokens as $token) {
            $clean = rtrim($token, ".,;:!?|/\\>()[]\"'");
            $clean = ltrim($clean, "<([)\"'");
            if (preg_match('/<([^<>]+@[^<>]+)>/', $token, $m)) {
                $clean = $m[1];
            }

            if (filter_var($clean, FILTER_VALIDATE_EMAIL) && $this->hasValidDomain($clean)) {
                $valid[] = $clean;
            } else {
                $invalid[] = $token;
            }
        }

        $seen = [];
        $emails = [];
        foreach ($valid as $address) {
            $normalized = strtolower($address);
            if (isset($seen[$normalized])) {
                continue;
            }
            $seen[$normalized] = true;
            $parts = explode('@', $normalized);
            $emails[] = [
                'email' => $address,
                'normalized_email' => $normalized,
                'domain' => $parts[1] ?? '',
            ];
        }

        return [
            'detected' => $detected,
            'valid_count' => count($valid),
            'duplicates_removed' => count($valid) - count($emails),
            'invalid_formats' => count($invalid),
            'emails' => $emails,
            'invalid' => $invalid,
        ];
    }

    private function hasValidDomain(string $email): bool
    {
        $domain = substr(strrchr($email, '@') ?: '', 1);
        if ($domain === '') {
            return false;
        }

        return (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', $domain);
    }
}
