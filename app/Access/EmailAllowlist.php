<?php

namespace BookStack\Access;

/**
 * An application-level allowlist of the email addresses permitted to use the
 * system, configured via the AUTH_EMAIL_ALLOWLIST option.
 *
 * Entries may be exact addresses ("jane@example.com") or whole domains
 * ("@example.com" or "*@example.com"), separated by commas, semicolons or
 * whitespace. Matching is case-insensitive.
 * An empty allowlist means no restriction is applied.
 */
class EmailAllowlist
{
    /**
     * @var string[]
     */
    protected array $entries;

    public function __construct(?string $rawList = null)
    {
        $rawList ??= (string) config('auth.email_allowlist', '');
        $parts = preg_split('/[\s,;]+/', mb_strtolower($rawList), -1, PREG_SPLIT_NO_EMPTY);

        $this->entries = array_values(array_unique(array_map(function (string $entry) {
            return str_starts_with($entry, '*@') ? mb_substr($entry, 1) : $entry;
        }, $parts)));
    }

    /**
     * Check if the allowlist has any entries, and is therefore restricting access.
     */
    public function isActive(): bool
    {
        return count($this->entries) > 0;
    }

    /**
     * Check if the given email address is permitted by the allowlist.
     * Always true when the allowlist is not active.
     */
    public function allows(?string $email): bool
    {
        if (!$this->isActive()) {
            return true;
        }

        $email = mb_strtolower(trim($email ?? ''));
        $atPos = mb_strrpos($email, '@');
        if ($atPos === false || $atPos === 0) {
            return false;
        }

        $domain = mb_substr($email, $atPos);

        return in_array($email, $this->entries, true) || in_array($domain, $this->entries, true);
    }
}
