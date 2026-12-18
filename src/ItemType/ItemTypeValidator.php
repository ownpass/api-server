<?php

declare(strict_types=1);

namespace OwnPass\ItemType;

use OwnPass\Crypto\KeyMaterial;

/** The strict shape of an item type definition (openapi.yaml ItemType, crypto-spec 7.7). Unknown properties are errors. */
final class ItemTypeValidator
{
    private const FIELD_KEYS = [
        'name', 'label', 'type', 'secret', 'password', 'otp', 'barcode', 'barcodeFormat', 'primary', 'copy', 'open',
        'optional', 'expires', 'choices',
    ];
    private const FLAGS = ['secret', 'password', 'otp', 'barcode', 'barcodeFormat', 'primary', 'copy', 'open', 'optional', 'expires'];
    private const KINDS = ['text', 'textarea', 'url', 'email', 'date'];

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed> the definition, with only the properties that were given
     */
    public static function validate(array $body): array
    {
        $errors = [];
        foreach (array_diff(array_keys($body), ['id', 'label', 'plural', 'subtitle', 'fields']) as $unknown) {
            $errors[] = ['field' => (string) $unknown, 'message' => 'Unknown field'];
        }

        $definition = [];
        $definition['id'] = self::text($body, 'id', $errors, 1, 32, '/^[a-z][a-z0-9-]{0,31}$/');
        $definition['label'] = self::text($body, 'label', $errors, 1, 60);
        if (array_key_exists('plural', $body)) {
            $definition['plural'] = self::text($body, 'plural', $errors, 0, 60);
        }

        $names = [];
        $fields = [];
        $list = $body['fields'] ?? null;
        if (!is_array($list) || !array_is_list($list) || $list === [] || count($list) > 40) {
            $errors[] = ['field' => 'fields', 'message' => 'Must be a list of 1 to 40 fields'];
        } else {
            foreach ($list as $i => $field) {
                $fields[] = is_array($field) && !array_is_list($field)
                    ? self::field($field, "fields[$i].", $errors, $names)
                    : self::reject("fields[$i]", 'Must be an object', $errors);
            }
        }
        $definition['fields'] = $fields;

        if (array_key_exists('subtitle', $body)) {
            $subtitle = $body['subtitle'];
            if (!is_string($subtitle) || !in_array($subtitle, $names, true)) {
                $errors[] = ['field' => 'subtitle', 'message' => 'Must be the name of one of the fields'];
            } else {
                $definition['subtitle'] = $subtitle;
            }
        }

        if ($errors !== []) {
            throw KeyMaterial::problem($errors);
        }

        return $definition;
    }

    /**
     * @param array<string, mixed> $field
     * @param list<array{field: string, message: string}> $errors
     * @param list<string> $names
     * @return array<string, mixed>
     */
    private static function field(array $field, string $prefix, array &$errors, array &$names): array
    {
        foreach (array_diff(array_keys($field), self::FIELD_KEYS) as $unknown) {
            $errors[] = ['field' => $prefix . $unknown, 'message' => 'Unknown field'];
        }

        $out = [];
        $out['name'] = self::text($field, 'name', $errors, 1, 32, '/^[a-z][A-Za-z0-9_]{0,31}$/', $prefix);
        if (in_array($out['name'], $names, true)) {
            $errors[] = ['field' => $prefix . 'name', 'message' => 'Used twice'];
        }
        $names[] = $out['name'];
        $out['label'] = self::text($field, 'label', $errors, 1, 60, null, $prefix);

        if (array_key_exists('type', $field)) {
            if (!in_array($field['type'], self::KINDS, true)) {
                $errors[] = ['field' => $prefix . 'type', 'message' => 'Must be one of ' . implode(', ', self::KINDS)];
            } else {
                $out['type'] = $field['type'];
            }
        }
        foreach (self::FLAGS as $flag) {
            if (!array_key_exists($flag, $field)) {
                continue;
            }
            if (!is_bool($field[$flag])) {
                $errors[] = ['field' => $prefix . $flag, 'message' => 'Must be true or false'];
            } else {
                $out[$flag] = $field[$flag];
            }
        }
        if (array_key_exists('choices', $field)) {
            $choices = $field['choices'];
            $valid = is_array($choices) && array_is_list($choices) && count($choices) <= 50;
            foreach ($valid ? $choices : [] as $choice) {
                $valid = $valid && is_string($choice) && mb_strlen($choice) >= 1 && mb_strlen($choice) <= 60;
            }
            if (!$valid) {
                $errors[] = ['field' => $prefix . 'choices', 'message' => 'Must be a list of at most 50 texts of 1 to 60 characters'];
            } else {
                $out['choices'] = $choices;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $source
     * @param list<array{field: string, message: string}> $errors
     */
    private static function text(array $source, string $key, array &$errors, int $min, int $max, ?string $pattern = null, string $prefix = ''): string
    {
        $value = $source[$key] ?? null;
        if (!is_string($value) || mb_strlen($value) < $min || mb_strlen($value) > $max || ($pattern !== null && preg_match($pattern, $value) !== 1)
            || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
            $errors[] = ['field' => $prefix . $key, 'message' => 'Missing or not valid'];

            return '';
        }

        return $value;
    }

    /**
     * @param list<array{field: string, message: string}> $errors
     * @return array<string, mixed>
     */
    private static function reject(string $field, string $message, array &$errors): array
    {
        $errors[] = ['field' => $field, 'message' => $message];

        return [];
    }
}
