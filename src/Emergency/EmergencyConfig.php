<?php

declare(strict_types=1);

namespace OwnPass\Emergency;

/** The server switch for emergency access (crypto-spec 7.10.3). */
final class EmergencyConfig
{
    /** On, unless EMERGENCY_ACCESS says otherwise. */
    public static function enabledFromEnvironment(): bool
    {
        $value = getenv('EMERGENCY_ACCESS');

        return $value === false || $value === '' || filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) !== false;
    }
}
