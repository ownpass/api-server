<?php

declare(strict_types=1);

namespace OwnPass\Icons;

use OwnPass\Auth\RateLimiter;

/**
 * Icons of websites, kept for a week in files so that a site is asked once and not for every device. A file is named
 * after a hash of the domain and is shared by all accounts: nothing records who asked.
 */
final class IconService
{
    private const FOUND_SECONDS = 604800;
    private const MISSING_SECONDS = 86400;
    private const FETCHES_PER_HOUR = 1000;

    public function __construct(private readonly IconFetcher $fetcher, private readonly RateLimiter $limiter, private readonly string $directory)
    {
    }

    public function find(string $domain, string $accountId): ?Icon
    {
        $file = $this->directory . '/' . hash('sha256', $domain);
        $modified = @filemtime($file);
        if ($modified !== false) {
            $bytes = (string) @file_get_contents($file);
            if (time() - $modified < ($bytes === '' ? self::MISSING_SECONDS : self::FOUND_SECONDS)) {
                return Icon::fromBytes($bytes);
            }
        }

        // Only what goes out to the network counts.
        $this->limiter->hit('icons:' . $accountId, self::FETCHES_PER_HOUR, 3600);
        $icon = $this->fetcher->fetch($domain);
        if (is_dir($this->directory) || @mkdir($this->directory, 0700, true) || is_dir($this->directory)) {
            @file_put_contents($file, $icon === null ? '' : $icon->bytes, LOCK_EX);
        }

        return $icon;
    }
}
