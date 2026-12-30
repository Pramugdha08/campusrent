<?php

declare(strict_types=1);

namespace CampusRent\Support;

/**
 * Shared input normalization and validation helpers (M10 Common Utilities).
 */
class Validator
{
    public static function cleanString(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function normalizeUsn(string $usn): string
    {
        return strtoupper(trim($usn));
    }

    public static function isValidEmail(string $email): bool
    {
        return strlen($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Parses a strict Cambridge Institute of Technology student email:
     *   firstname.yearofadmissionbranch@cambridge.edu.in
     *   e.g. munmun.24cse@cambridge.edu.in
     *
     * Returns structured batch info or an error message string on failure.
     * Note: Batch graduation year is an eligibility estimate based on the
     * configured BE course duration — not independent proof of enrolment.
     *
     * @param list<string>|null $allowedBranches
     * @return array{
     *     ok: bool,
     *     error: ?string,
     *     email?: string,
     *     branch?: string,
     *     admission_year?: int,
     *     expected_graduation_year?: int
     * }
     */
    public static function validateCambridgeStudentEmail(
        string $email,
        ?string $domain = null,
        ?array $allowedBranches = null,
        ?int $courseDurationYears = null,
        ?int $minEligibleGradYear = null,
        ?int $currentYear = null
    ): array {
        $normalized = self::normalizeEmail($email);
        $expectedDomain = strtolower((string) ($domain ?? campusrent_config('cit_email_domain', 'cambridge.edu.in')));
        $branches = array_map(
            'strtoupper',
            $allowedBranches ?? (array) campusrent_config('cit_allowed_branches', ['CSE', 'ISE', 'ECE', 'AIML', 'AIDS', 'ME', 'CV'])
        );
        $duration = $courseDurationYears ?? (int) campusrent_config('course_duration_years', 4);
        $minGradYear = $minEligibleGradYear ?? (int) campusrent_config('min_eligible_graduation_year', 2027);
        $nowYear = $currentYear ?? (int) date('Y');

        if ($normalized === '') {
            return ['ok' => false, 'error' => 'Cambridge college email address is required.'];
        }

        if (!self::isValidEmail($normalized)) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.'];
        }

        [$localPart, $emailDomain] = explode('@', $normalized, 2);

        if ($emailDomain !== $expectedDomain) {
            return [
                'ok' => false,
                'error' => sprintf(
                    'Only official @%s student email addresses are allowed. Personal and other college emails are rejected.',
                    $expectedDomain
                ),
            ];
        }

        // Strict format: firstname.YYbranch (letters only for firstname, 2-digit year, letters for branch)
        if (preg_match('/^[a-z]+\.([0-9]{2})([a-z]+)$/', $localPart, $matches) !== 1) {
            return [
                'ok' => false,
                'error' => sprintf(
                    'Email must follow the format firstname.yearbranch@%s (for example: munmun.24cse@%s).',
                    $expectedDomain,
                    $expectedDomain
                ),
            ];
        }

        $admissionYear = 2000 + (int) $matches[1];
        $branch = strtoupper($matches[2]);

        if (!in_array($branch, $branches, true)) {
            return [
                'ok' => false,
                'error' => sprintf(
                    'Unsupported branch code "%s". Allowed branches: %s.',
                    $branch,
                    implode(', ', $branches)
                ),
            ];
        }

        if ($admissionYear > $nowYear) {
            return [
                'ok' => false,
                'error' => sprintf(
                    'Invalid admission year (%d). Admission year cannot be in the future.',
                    $admissionYear
                ),
            ];
        }

        $expectedGradYear = $admissionYear + $duration;
        if ($expectedGradYear < $minGradYear) {
            return [
                'ok' => false,
                'error' => sprintf(
                    'The %d admission batch (estimated graduation year %d) is no longer eligible based on the %d-year BE course rule.',
                    $admissionYear,
                    $expectedGradYear,
                    $duration
                ),
            ];
        }

        return [
            'ok' => true,
            'error' => null,
            'email' => $normalized,
            'branch' => $branch,
            'admission_year' => $admissionYear,
            'expected_graduation_year' => $expectedGradYear,
        ];
    }

    /**
     * Checks whether a stored expected graduation year meets the current configured cutoff.
     */
    public static function isGraduationYearEligible(?int $expectedGradYear, ?int $minEligibleGradYear = null): bool
    {
        if ($expectedGradYear === null) {
            return false;
        }
        $cutoff = $minEligibleGradYear ?? (int) campusrent_config('min_eligible_graduation_year', 2027);
        return $expectedGradYear >= $cutoff;
    }

    /**
     * Validates a college USN (alphanumeric, 5 to 20 chars, e.g. 1CD24CS185).
     */
    public static function isValidUsn(string $usn): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{5,20}$/', $usn);
    }

    /**
     * Prevents open redirects by allowing only local relative application paths.
     */
    public static function sanitizeRedirectPath(?string $target, string $fallback = 'dashboard.php'): string
    {
        if ($target === null) {
            return $fallback;
        }

        $trimmed = trim($target);
        if ($trimmed === '') {
            return $fallback;
        }

        // Strip configured base_url prefix when present so url() never doubles it
        $base = rtrim((string) campusrent_config('base_url', ''), '/');
        if ($base !== '' && str_starts_with($trimmed, $base . '/')) {
            $trimmed = substr($trimmed, strlen($base) + 1);
        }

        // Reject absolute URLs, protocol-relative URLs, backslashes, or control characters
        if (
            str_contains($trimmed, '://') ||
            str_starts_with($trimmed, '//') ||
            str_contains($trimmed, '\\') ||
            str_contains($trimmed, '..') ||
            preg_match('/[\r\n\0]/', $trimmed) === 1
        ) {
            return $fallback;
        }

        // Only allow known simple local PHP paths (optional query/fragment)
        if (preg_match('/^\/?[a-zA-Z0-9_\-]+\.php(\?[a-zA-Z0-9_\-=&%]+)?(#[a-zA-Z0-9_\-]+)?$/', $trimmed) !== 1) {
            return $fallback;
        }

        return ltrim($trimmed, '/');
    }
}
