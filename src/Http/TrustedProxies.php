<?php

declare(strict_types=1);

namespace OwnPass\Http;

/**
 * Finds the address of the real client when the server runs behind a reverse proxy. Without trusted proxies
 * REMOTE_ADDR is used as it is. X-Forwarded-For is only believed when the direct peer is a trusted proxy, and then it is
 * read from the right: the first address that is not itself a trusted proxy is the client.
 */
final class TrustedProxies
{
    /** @var list<array{string, int}> packed address and prefix length */
    private array $ranges = [];

    /** @param list<string> $cidrs addresses or ranges such as 10.0.0.0/8, ::1 or fd00::/8 */
    public function __construct(array $cidrs)
    {
        foreach ($cidrs as $cidr) {
            $range = self::parse(trim($cidr));
            if ($range === null) {
                throw new \InvalidArgumentException('Not an address or range: ' . $cidr);
            }
            $this->ranges[] = $range;
        }
    }

    /** @param string $list comma separated, as in the TRUSTED_PROXIES environment variable */
    public static function fromList(string $list): self
    {
        return new self(array_values(array_filter(array_map('trim', explode(',', $list)), static fn (string $s): bool => $s !== '')));
    }

    /** @param array<string, mixed> $server the $_SERVER array */
    public function clientAddress(array $server): string
    {
        $peer = is_string($server['REMOTE_ADDR'] ?? null) ? $server['REMOTE_ADDR'] : '';
        $forwarded = $server['HTTP_X_FORWARDED_FOR'] ?? null;
        if ($this->ranges === [] || !is_string($forwarded) || !$this->trusts($peer)) {
            return $peer;
        }

        $client = $peer;
        foreach (array_reverse(explode(',', $forwarded)) as $entry) {
            $entry = trim($entry);
            if (filter_var($entry, FILTER_VALIDATE_IP) === false) {
                return $client;
            }
            $client = $entry;
            if (!$this->trusts($entry)) {
                return $client;
            }
        }

        return $client;
    }

    public function trusts(string $address): bool
    {
        $packed = @inet_pton($address);
        if ($packed === false) {
            return false;
        }
        foreach ($this->ranges as [$network, $bits]) {
            if (strlen($network) === strlen($packed) && self::within($packed, $network, $bits)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{string, int}|null */
    private static function parse(string $cidr): ?array
    {
        [$address, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
        $packed = @inet_pton((string) $address);
        if ($packed === false) {
            return null;
        }
        $max = strlen($packed) * 8;
        if ($bits === null) {
            return [$packed, $max];
        }

        return preg_match('/^\d{1,3}$/', $bits) === 1 && (int) $bits <= $max ? [$packed, (int) $bits] : null;
    }

    private static function within(string $address, string $network, int $bits): bool
    {
        $whole = intdiv($bits, 8);
        if (substr($address, 0, $whole) !== substr($network, 0, $whole)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xff << (8 - $rest)) & 0xff;

        return (ord($address[$whole]) & $mask) === (ord($network[$whole]) & $mask);
    }
}
