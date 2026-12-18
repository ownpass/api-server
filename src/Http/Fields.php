<?php

declare(strict_types=1);

namespace OwnPass\Http;

use OwnPass\Crypto\KeyMaterial;

/** Collects field errors while reading a JSON object, then throws one 400 problem. */
final class Fields
{
    private const MAX_ERRORS = 50;

    /** @var list<array{field: string, message: string}> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $body
     * @param list<string> $allowed
     * @param string $prefix put before every field name in an error, for nested objects such as `records[3].`
     */
    public function __construct(private readonly array $body, array $allowed, private readonly string $prefix = '')
    {
        foreach (array_diff(array_keys($body), $allowed) as $unknown) {
            $this->fail((string) $unknown, 'Unknown field');
        }
    }

    public function string(string $field, ?string $pattern = null, int $min = 1, int $max = 256, bool $required = true): ?string
    {
        $value = $this->body[$field] ?? null;
        if ($value === null && !$required) {
            return null;
        }
        if (!is_string($value) || mb_strlen($value) < $min || mb_strlen($value) > $max || ($pattern !== null && preg_match($pattern, $value) !== 1)) {
            $this->fail($field, 'Missing or not valid');

            return null;
        }

        return $value;
    }

    public function email(string $field = 'email'): ?string
    {
        $value = $this->string($field, max: 254);
        if ($value !== null && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->fail($field, 'Must be an email address');

            return null;
        }

        return $value;
    }

    /** 32 bytes as base64url without padding. */
    public function key32(string $field): ?string
    {
        return $this->string($field, '/^[A-Za-z0-9_-]{43}$/', 43, 43);
    }

    public function uuid(string $field): ?string
    {
        return $this->string($field, '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', 36, 36);
    }

    public function encString(string $field, bool $required = true): ?string
    {
        $value = $this->body[$field] ?? null;
        if ($value === null && !$required) {
            return null;
        }
        if (!is_string($value)) {
            $this->fail($field, 'Required, and must be a string');

            return null;
        }
        $problems = [];
        KeyMaterial::encString($field, $value, $problems);
        $this->merge($problems);

        return $problems === [] ? $value : null;
    }

    /** @return array{version: int, algorithm: string, memoryKiB: int, iterations: int, parallelism: int, salt: string}|null */
    public function kdf(string $field = 'kdf'): ?array
    {
        $problems = [];
        $kdf = KeyMaterial::kdf($this->body[$field] ?? null, $problems);
        $this->merge($problems);

        return $kdf;
    }

    public function integer(string $field, int $min, int $max): ?int
    {
        $value = $this->body[$field] ?? null;
        if (!is_int($value) || $value < $min || $value > $max) {
            $this->fail($field, 'Must be a whole number from ' . $min . ' to ' . $max);

            return null;
        }

        return $value;
    }

    /** @return list<mixed>|null a JSON array of at most $max items */
    public function list(string $field, int $max, bool $required = true): ?array
    {
        $value = $this->body[$field] ?? null;
        if ($value === null && !$required) {
            return null;
        }
        if (!is_array($value) || !array_is_list($value) || count($value) > $max) {
            $this->fail($field, 'Must be a list of at most ' . $max . ' items');

            return null;
        }

        return $value;
    }

    /** Adds the errors of a nested object. */
    public function absorb(self $child): void
    {
        $this->merge($child->errors);
    }

    public function done(): void
    {
        if ($this->errors !== []) {
            throw KeyMaterial::problem($this->errors);
        }
    }

    /** Records an error that the field readers cannot see, such as a rule across two fields. */
    public function error(string $field, string $message): void
    {
        $this->merge([['field' => $field, 'message' => $message]]);
    }

    private function fail(string $field, string $message): void
    {
        $this->error($field, $message);
    }

    /** @param list<array{field: string, message: string}> $errors */
    private function merge(array $errors): void
    {
        foreach ($errors as $error) {
            if (count($this->errors) < self::MAX_ERRORS) {
                $this->errors[] = ['field' => $this->prefix . $error['field'], 'message' => $error['message']];
            }
        }
    }
}
