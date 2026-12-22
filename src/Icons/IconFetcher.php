<?php

declare(strict_types=1);

namespace OwnPass\Icons;

/** Finds the icon of a website: the one its front page names, or else /favicon.ico. */
final class IconFetcher
{
    private const MAX_ICON_BYTES = 102400;
    private const MAX_PAGE_BYTES = 262144;
    private const MAX_REDIRECTS = 3;
    private const MAX_CANDIDATES = 3;
    private const REQUEST_SECONDS = 4;
    private const TOTAL_SECONDS = 10;

    public function __construct(private readonly WebClient $web)
    {
    }

    public function fetch(string $domain): ?Icon
    {
        $deadline = time() + self::TOTAL_SECONDS;
        $candidates = [];

        $page = $this->follow($domain, '/', self::MAX_PAGE_BYTES, $deadline);
        if ($page !== null) {
            [$response, $host, $path] = $page;
            $candidates = self::iconLinks($response->body, $host, $path);
        }
        $candidates[] = [$domain, '/favicon.ico'];

        foreach ($candidates as [$host, $path]) {
            // One byte more than allowed, so that a cut off image is told apart from one that fits.
            $found = $this->follow($host, $path, self::MAX_ICON_BYTES + 1, $deadline);
            if ($found === null || strlen($found[0]->body) > self::MAX_ICON_BYTES) {
                continue;
            }
            $icon = Icon::fromBytes($found[0]->body);
            if ($icon !== null) {
                return $icon;
            }
        }

        return null;
    }

    /** @return array{Response, string, string}|null the successful answer and where it came from */
    private function follow(string $host, string $path, int $maxBytes, int $deadline): ?array
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $left = $deadline - time();
            if ($left < 1) {
                return null;
            }
            $response = $this->web->get($host, $path, $maxBytes, min($left, self::REQUEST_SECONDS));
            if ($response === null) {
                return null;
            }
            if ($response->status === 200) {
                return [$response, $host, $path];
            }
            $next = $response->status >= 300 && $response->status < 400 && $response->location !== null
                ? self::resolve($response->location, $host, $path)
                : null;
            if ($next === null) {
                return null;
            }
            [$host, $path] = $next;
        }

        return null;
    }

    /** @return list<array{string, string}> host and path of the raster icons a page names, the best first */
    private static function iconLinks(string $page, string $host, string $path): array
    {
        preg_match_all('/<link\b[^>]*>/i', $page, $tags);
        $found = [];
        foreach ($tags[0] as $tag) {
            preg_match_all('/([a-z-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $tag, $matches, PREG_SET_ORDER);
            $attributes = [];
            foreach ($matches as $m) {
                $attributes[strtolower($m[1])] = html_entity_decode(($m[2] ?? '') . ($m[3] ?? '') . ($m[4] ?? ''), ENT_QUOTES | ENT_HTML5);
            }
            $rel = preg_split('/\s+/', strtolower($attributes['rel'] ?? '')) ?: [];
            if (!array_intersect($rel, ['icon', 'apple-touch-icon']) || !isset($attributes['href'])) {
                continue;
            }
            $target = self::resolve($attributes['href'], $host, $path);
            if ($target === null || str_ends_with(strtolower(explode('?', $target[1])[0]), '.svg')) {
                continue;
            }
            // Lists show icons at about 48 pixels on a dense screen: take the smallest that is at least that.
            $size = (int) ($attributes['sizes'] ?? (in_array('apple-touch-icon', $rel, true) ? '180' : '32'));
            $found[] = [$size >= 48 ? $size - 48 : 1000 - $size, $target];
        }
        usort($found, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_slice(array_column($found, 1), 0, self::MAX_CANDIDATES);
    }

    /** @return array{string, string}|null host and path of a link found on a page, null when it may not be followed */
    private static function resolve(string $link, string $host, string $path): ?array
    {
        $link = trim($link);
        if (str_starts_with($link, '//')) {
            $link = 'https:' . $link;
        }
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $link) !== 1) {
            $base = substr(explode('?', $path)[0], 0, (int) strrpos(explode('?', $path)[0], '/') + 1);
            $link = 'https://' . $host . (str_starts_with($link, '/') ? '' : $base) . $link;
        }
        $parts = parse_url($link);
        // A plain http link is asked over https: the site either has it there or has no icon for us.
        if ($parts === false || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || !in_array($parts['port'] ?? 443, [80, 443], true)) {
            return null;
        }
        $target = Domain::normalize($parts['host'] ?? '');
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');

        return $target === null || preg_match('/^[\x21-\x7E]+$/D', $path) !== 1 ? null : [$target, $path];
    }
}
