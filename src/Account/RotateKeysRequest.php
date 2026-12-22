<?php

declare(strict_types=1);

namespace OwnPass\Account;

use OwnPass\Emergency\EmergencyService;
use OwnPass\Http\Fields;

/** The validated body of POST /v1/account/rotate-keys. */
final class RotateKeysRequest
{
    /**
     * @param list<RotatedRecord> $records
     * @param array<string, string> $emergencyGrants grant id to the newly wrapped vault key
     */
    public function __construct(
        public readonly string $currentAuthKey,
        public readonly string $protectedVaultKey,
        public readonly string $recoveryProtectedVaultKey,
        public readonly string $encryptedPrivateKey,
        public readonly array $records,
        public readonly array $emergencyGrants = [],
    ) {
    }

    /** @param array<string, mixed> $body */
    public static function fromBody(array $body): self
    {
        $fields = new Fields($body, ['currentAuthKey', 'protectedVaultKey', 'recoveryProtectedVaultKey', 'encryptedPrivateKey', 'records', 'emergencyGrants']);
        $current = $fields->key32('currentAuthKey');
        $vault = $fields->encString('protectedVaultKey');
        $recovery = $fields->encString('recoveryProtectedVaultKey');
        $private = $fields->encString('encryptedPrivateKey');

        $records = [];
        $seen = [];
        foreach ($fields->list('records', 100000) ?? [] as $index => $item) {
            if (!is_array($item) || array_is_list($item)) {
                $fields->error("records[$index]", 'Must be an object');
                continue;
            }
            /** @var array<string, mixed> $item */
            $record = self::record($item, "records[$index].", $fields);
            if ($record === null) {
                continue;
            }
            if (isset($seen[$record->id])) {
                $fields->error("records[$index].id", 'Duplicate record');
            }
            $seen[$record->id] = true;
            $records[] = $record;
        }
        $grants = self::grants($fields);
        $fields->done();
        \assert($current !== null && $vault !== null && $recovery !== null && $private !== null);

        return new self($current, $vault, $recovery, $private, $records, $grants);
    }

    /** @return array<string, string> */
    private static function grants(Fields $parent): array
    {
        $grants = [];
        foreach ($parent->list('emergencyGrants', EmergencyService::MAX_CONTACTS, required: false) ?? [] as $index => $item) {
            if (!is_array($item) || array_is_list($item)) {
                $parent->error("emergencyGrants[$index]", 'Must be an object');
                continue;
            }
            /** @var array<string, mixed> $item */
            $fields = new Fields($item, ['id', 'key'], "emergencyGrants[$index].");
            $id = $fields->uuid('id');
            $key = $fields->encString('key');
            $parent->absorb($fields);
            if ($id !== null && $key !== null) {
                if (isset($grants[$id])) {
                    $parent->error("emergencyGrants[$index].id", 'Duplicate grant');
                }
                $grants[$id] = $key;
            }
        }

        return $grants;
    }

    /** @param array<string, mixed> $item */
    private static function record(array $item, string $prefix, Fields $parent): ?RotatedRecord
    {
        $fields = new Fields($item, ['id', 'expectedRevision', 'key', 'data', 'shares'], $prefix);
        $id = $fields->uuid('id');
        $revision = $fields->integer('expectedRevision', 1, 2147483647);
        $key = $fields->encString('key');
        $data = $fields->encString('data', required: false);
        $shares = self::shares($item, $fields);
        if ($shares !== null && $data === null) {
            $fields->error('shares', 'Only allowed together with data (a full rotation)');
        }
        $parent->absorb($fields);

        return $id !== null && $revision !== null && $key !== null ? new RotatedRecord($id, $revision, $key, $data, $shares) : null;
    }

    /**
     * @param array<string, mixed> $item
     * @return list<array{recipientId: string, access: string, key: string}>|null
     */
    private static function shares(array $item, Fields $record): ?array
    {
        $list = $item['shares'] ?? null;
        if ($list === null) {
            return null;
        }
        if (!is_array($list) || !array_is_list($list) || count($list) > 1000) {
            $record->error('shares', 'Must be a list of at most 1000 items');

            return null;
        }

        $out = [];
        foreach ($list as $n => $share) {
            if (!is_array($share) || array_is_list($share)) {
                $record->error("shares[$n]", 'Must be an object');
                continue;
            }
            /** @var array<string, mixed> $share */
            $fields = new Fields($share, ['recipientId', 'access', 'key'], "shares[$n].");
            $recipient = $fields->uuid('recipientId');
            $access = $fields->string('access', '/^(view|edit)$/', 4, 4);
            $key = $fields->encString('key');
            $record->absorb($fields);
            if ($recipient !== null && $access !== null && $key !== null) {
                $out[] = ['recipientId' => $recipient, 'access' => $access, 'key' => $key];
            }
        }

        return $out;
    }
}
