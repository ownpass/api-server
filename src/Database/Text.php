<?php

declare(strict_types=1);

namespace OwnPass\Database;

/** Names and addresses are compared and sorted in this form. Databases differ too much to leave it to them. */
final class Text
{
    public static function key(string $value): string
    {
        return mb_strtolower($value, 'UTF-8');
    }
}
