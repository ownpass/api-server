<?php

declare(strict_types=1);

namespace OwnPass\Icons;

/**
 * Asks websites for their icon. Vault owners choose the host names, so this must not reach into the network of the
 * server: a name is resolved once, every address has to be public, and the connection is pinned to what was checked.
 * Only IPv4, which keeps that check simple. No cookies, credentials or proxy.
 */
final class CurlWebClient implements WebClient
{
    public function get(string $host, string $path, int $maxBytes, int $timeoutSeconds): ?Response
    {
        $addresses = gethostbynamel($host);
        if ($addresses === false || $addresses === []) {
            return null;
        }
        foreach ($addresses as $address) {
            if (!self::isPublic($address)) {
                return null;
            }
        }

        $body = '';
        $location = null;
        $cut = false;
        $curl = curl_init('https://' . $host . $path);
        curl_setopt_array($curl, [
            CURLOPT_RESOLVE => [$host . ':443:' . $addresses[0]],
            CURLOPT_PROXY => '',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; OwnPass icons)',
            CURLOPT_HTTPHEADER => ['Accept: image/*, text/html;q=0.8'],
            // Lets curl undo whatever compression the site uses, so the size limit is on the real content.
            CURLOPT_ENCODING => '',
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$location): int {
                if (stripos($line, 'location:') === 0) {
                    $location = trim(substr($line, 9));
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body, &$cut, $maxBytes): int {
                $body .= $chunk;
                if (strlen($body) <= $maxBytes) {
                    return strlen($chunk);
                }
                $body = substr($body, 0, $maxBytes);
                $cut = true;

                return 0; // Stops the transfer.
            },
        ]);
        $done = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        return ($done === false && !$cut) || $status === 0 ? null : new Response($status, $body, $location);
    }

    public static function isPublic(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) !== false
            // Multicast is not covered by the flag above.
            && (int) explode('.', $address)[0] < 224;
    }
}
