<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration;

use OwnPass\Auth\AuthContext;
use OwnPass\Record\RecordService;
use OwnPass\Record\RecordStore;
use OwnPass\Record\ShareService;

/** Alice (the signed in account) and Bob, with the services for records and shares. */
abstract class RecordTestCase extends SessionTestCase
{
    protected const RECORD = '0193a7c0-0000-7000-8000-000000000a01';
    protected const OTHER_RECORD = '0193a7c0-0000-7000-8000-000000000a02';

    protected RecordService $records;
    protected ShareService $shares;
    protected string $bobId;
    protected AuthContext $bob;

    protected function setUp(): void
    {
        parent::setUp();
        $store = new RecordStore($this->pdo);
        $this->records = new RecordService($this->pdo, $store);
        $this->shares = new ShareService($this->pdo, $store);
        $this->bobId = $this->foreignAccount();
        $this->bob = $this->asAccount($this->bobId);
    }

    /** @return array<string, mixed> */
    protected function create(string $id = self::RECORD, string $key = 'K', string $data = 'D'): array
    {
        return $this->records->create($this->access, $id, self::enc($key), self::enc($data));
    }

    /** Alice shares the record with Bob. */
    protected function shareWithBob(string $access = 'view', string $recordId = self::RECORD, string $key = 'S'): void
    {
        $this->shares->create($this->access, $recordId, $this->bobId, $access, self::enc($key));
    }

    protected function cursorOf(AuthContext $who): string
    {
        return $this->records->list($who, null, 500)['cursor'];
    }
}
