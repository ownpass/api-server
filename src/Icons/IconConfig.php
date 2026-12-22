<?php

declare(strict_types=1);

namespace OwnPass\Icons;

/** The server switch for website icons. */
final class IconConfig
{
    /** On, unless ICONS says otherwise. */
    public static function enabledFromEnvironment(): bool
    {
        $value = getenv('ICONS');

        return $value === false || $value === '' || filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) !== false;
    }
}
