<?php

declare(strict_types=1);

namespace OwnPass\Icons;

/** The host names the server is willing to ask for an icon. */
final class Domain
{
    /** Names that only mean something inside a network. */
    private const PRIVATE_SUFFIXES = ['local', 'localhost', 'localdomain', 'internal', 'intranet', 'lan', 'home', 'arpa', 'corp', 'test', 'invalid', 'onion'];

    /** The name in lower case, or null when it is not a public host name: no IP addresses, ports or single labels. */
    public static function normalize(string $domain): ?string
    {
        $domain = strtolower($domain);
        if (strlen($domain) > 253 || preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/D', $domain) !== 1) {
            return null;
        }
        $suffix = substr($domain, (int) strrpos($domain, '.') + 1);

        return in_array($suffix, self::PRIVATE_SUFFIXES, true) ? null : $domain;
    }
}
