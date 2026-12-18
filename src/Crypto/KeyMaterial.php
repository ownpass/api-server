<?php

declare(strict_types=1);

namespace OwnPass\Crypto;

use OwnPass\Http\ProblemException;

/** Shape checks for the key material the server stores but cannot read: KDF settings and EncStrings. */
final class KeyMaterial
{
    private const KDF_FIELDS = ['version', 'algorithm', 'memoryKiB', 'iterations', 'parallelism', 'salt'];

    /** @param list<array{field: string, message: string}> $errors */
    public static function encString(string $field, string $value, array &$errors): void
    {
        if (strlen($value) > 131072) {
            $errors[] = ['field' => $field, 'message' => 'Too long'];
        } elseif (preg_match('/^(\d+)\./', $value, $m) === 1 && $m[1] !== '1') {
            $errors[] = ['field' => $field, 'message' => 'Unsupported suite'];
        } elseif (!preg_match('/^1\.[A-Za-z0-9_-]{16}\.[A-Za-z0-9_-]{22,}$/', $value)) {
            $errors[] = ['field' => $field, 'message' => 'Not an EncString of suite 1'];
        }
    }

    /**
     * @param list<array{field: string, message: string}> $errors
     * @return array{version: int, algorithm: string, memoryKiB: int, iterations: int, parallelism: int, salt: string}|null
     */
    public static function kdf(mixed $kdf, array &$errors): ?array
    {
        if (!is_array($kdf) || array_is_list($kdf) && $kdf !== []) {
            $errors[] = ['field' => 'kdf', 'message' => 'Required, and must be an object'];

            return null;
        }

        $before = count($errors);
        foreach (array_diff(array_keys($kdf), self::KDF_FIELDS) as $unknown) {
            $errors[] = ['field' => 'kdf.' . $unknown, 'message' => 'Unknown field'];
        }

        foreach (['version', 'memoryKiB', 'iterations', 'parallelism'] as $field) {
            if (!isset($kdf[$field]) || !is_int($kdf[$field])) {
                $errors[] = ['field' => 'kdf.' . $field, 'message' => 'Required, and must be an integer'];
            }
        }
        foreach (['algorithm', 'salt'] as $field) {
            if (!isset($kdf[$field]) || !is_string($kdf[$field])) {
                $errors[] = ['field' => 'kdf.' . $field, 'message' => 'Required, and must be a string'];
            }
        }
        if (count($errors) > $before) {
            return null;
        }

        $range = [];
        $kdf['version'] === 1 || $range[] = 'version';
        $kdf['algorithm'] === 'argon2id' || $range[] = 'algorithm';
        ($kdf['memoryKiB'] >= 19456 && $kdf['memoryKiB'] <= 262144) || $range[] = 'memoryKiB';
        ($kdf['iterations'] >= 2 && $kdf['iterations'] <= 10) || $range[] = 'iterations';
        $kdf['parallelism'] === 1 || $range[] = 'parallelism';
        preg_match('/^[0-9a-f]{32}$/', $kdf['salt']) === 1 || $range[] = 'salt';
        foreach ($range as $field) {
            $errors[] = ['field' => 'kdf.' . $field, 'message' => 'kdf_out_of_range'];
        }

        return $range !== [] ? null : [
            'version' => $kdf['version'],
            'algorithm' => $kdf['algorithm'],
            'memoryKiB' => $kdf['memoryKiB'],
            'iterations' => $kdf['iterations'],
            'parallelism' => $kdf['parallelism'],
            'salt' => $kdf['salt'],
        ];
    }

    /** @param list<array{field: string, message: string}> $errors */
    public static function problem(array $errors): ProblemException
    {
        $messages = array_column($errors, 'message');
        $code = in_array('kdf_out_of_range', $messages, true)
            ? 'kdf_out_of_range'
            : (in_array('Unsupported suite', $messages, true) ? 'unsupported_suite' : 'validation_failed');

        return new ProblemException(400, $code, 'The request is not valid', $errors);
    }
}
