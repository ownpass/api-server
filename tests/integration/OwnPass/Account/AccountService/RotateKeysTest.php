<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Account\AccountService;

use OwnPass\Auth\SecurityNotices;
use OwnPass\Account\AccountService;
use OwnPass\Account\RotateKeysRequest;
use OwnPass\Auth\RateLimiter;
use OwnPass\Tests\Integration\SessionTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(AccountService::class)]
#[CoversMethod(AccountService::class, 'rotateKeys')]
final class RotateKeysTest extends SessionTestCase
{
    private const RECORD = '0193a7c0-0000-7000-8000-000000000a01';

    private AccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = new AccountService($this->db, $this->login, new RateLimiter($this->db), new SecurityNotices($this->recordingMailer()));
        $this->db->executeStatement(
            'INSERT INTO records (id, owner_id, record_key, data, change_seq) VALUES (?, ?, ?, ?, 0)',
            [self::RECORD, $this->access->accountId, self::enc('K'), self::enc('P')],
        );
    }

    /**
     * @param list<array<string, mixed>>|null $records
     * @param array<string, mixed> $override
     */
    private function request(?array $records = null, array $override = []): RotateKeysRequest
    {
        return RotateKeysRequest::fromBody($override + [
            'currentAuthKey' => self::AUTH_KEY,
            'protectedVaultKey' => self::enc('V'),
            'recoveryProtectedVaultKey' => self::enc('R'),
            'encryptedPrivateKey' => self::enc('E'),
            'records' => $records ?? [['id' => self::RECORD, 'expectedRevision' => 1, 'key' => self::enc('N')]],
        ]);
    }

    private function share(): void
    {
        $this->foreignAccount();
        $this->db->executeStatement(
            "INSERT INTO record_shares (record_id, recipient_id, access, share_key, change_seq) VALUES (?, ?, 'view', ?, 0)",
            [self::RECORD, self::FOREIGN_ACCOUNT, self::enc('S')],
        );
    }

    public function testStoresTheNewAccountKeysAndTheRewrappedRecordKey(): void
    {
        // Arrange
        $request = $this->request();

        // Act
        $this->accounts->rotateKeys($this->access, $request);

        // Assert
        self::assertSame(self::enc('V'), $this->scalar('SELECT protected_vault_key FROM accounts WHERE id = ' . "'{$this->access->accountId}'"));
        self::assertSame(self::enc('R'), $this->scalar("SELECT recovery_protected_vault_key FROM accounts WHERE id = '{$this->access->accountId}'"));
        self::assertSame(self::enc('E'), $this->scalar("SELECT encrypted_private_key FROM accounts WHERE id = '{$this->access->accountId}'"));
        self::assertSame(self::enc('N'), $this->scalar("SELECT record_key FROM records WHERE id = '" . self::RECORD . "'"));
    }

    public function testALightRotationLeavesTheDataAndBumpsTheRevision(): void
    {
        // Arrange
        $request = $this->request();

        // Act
        $this->accounts->rotateKeys($this->access, $request);

        // Assert
        self::assertSame(self::enc('P'), $this->scalar("SELECT data FROM records WHERE id = '" . self::RECORD . "'"));
        self::assertSame(2, $this->scalar("SELECT revision FROM records WHERE id = '" . self::RECORD . "'"));
    }

    public function testAFullRotationReplacesDataAndTheShareKeys(): void
    {
        // Arrange
        $this->share();
        $request = $this->request([[
            'id' => self::RECORD, 'expectedRevision' => 1, 'key' => self::enc('N'), 'data' => self::enc('Q'),
            'shares' => [['recipientId' => self::FOREIGN_ACCOUNT, 'access' => 'view', 'key' => self::enc('T')]],
        ]]);

        // Act
        $this->accounts->rotateKeys($this->access, $request);

        // Assert
        self::assertSame(self::enc('Q'), $this->scalar("SELECT data FROM records WHERE id = '" . self::RECORD . "'"));
        self::assertSame(self::enc('T'), $this->scalar("SELECT share_key FROM record_shares WHERE record_id = '" . self::RECORD . "'"));
    }

    public function testAMovedRevisionRejectsTheWholeRequestAndNamesTheRecord(): void
    {
        // Arrange
        $this->db->executeStatement("UPDATE records SET revision = 2 WHERE id = '" . self::RECORD . "'");
        $request = $this->request();

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->rotateKeys($this->access, $request));

        // Assert
        self::assertSame(409, $problem->status);
        self::assertSame('revision_conflict', $problem->problemCode);
        self::assertSame([self::RECORD], $problem->extra['conflictingIds']);
    }

    public function testAConflictChangesNothingAtAll(): void
    {
        // Arrange
        $this->db->executeStatement("UPDATE records SET revision = 2 WHERE id = '" . self::RECORD . "'");
        $before = $this->row("SELECT protected_vault_key, (SELECT record_key FROM records) AS record_key FROM accounts WHERE id = '{$this->access->accountId}'");

        // Act
        $this->problemOf(fn () => $this->accounts->rotateKeys($this->access, $this->request()));

        // Assert
        self::assertSame($before, $this->row("SELECT protected_vault_key, (SELECT record_key FROM records) AS record_key FROM accounts WHERE id = '{$this->access->accountId}'"));
    }

    public function testARecordLeftOutOfTheRequestIsAConflict(): void
    {
        // Arrange
        $request = $this->request([]);

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->rotateKeys($this->access, $request));

        // Assert
        self::assertSame([self::RECORD], $problem->extra['conflictingIds']);
    }

    public function testAFullRotationThatMissesARecipientIsAConflict(): void
    {
        // Arrange
        $this->share();
        $request = $this->request([['id' => self::RECORD, 'expectedRevision' => 1, 'key' => self::enc('N'), 'data' => self::enc('Q')]]);

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->rotateKeys($this->access, $request));

        // Assert
        self::assertSame([self::RECORD], $problem->extra['conflictingIds']);
    }

    public function testADeletedRecordNeedsNoRotation(): void
    {
        // Arrange
        $this->db->executeStatement("UPDATE records SET record_key = NULL, data = NULL, deleted_at = CURRENT_TIMESTAMP WHERE id = '" . self::RECORD . "'");
        $request = $this->request([]);

        // Act
        $this->accounts->rotateKeys($this->access, $request);

        // Assert
        self::assertSame(self::enc('V'), $this->scalar("SELECT protected_vault_key FROM accounts WHERE id = '{$this->access->accountId}'"));
    }

    public function testEndsEveryOtherSession(): void
    {
        // Arrange
        $other = $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', $this->deviceToken, '10.0.0.1');

        // Act
        $this->accounts->rotateKeys($this->access, $this->request());

        // Assert
        $problem = $this->problemOf(fn () => $this->authenticate($other['session']['accessToken'], 'access'));
        self::assertSame(401, $problem->status);
        self::assertSame($this->access->accountId, $this->authenticate($this->accessToken, 'access')->accountId);
    }

    public function testAWrongCurrentKeyChangesNothing(): void
    {
        // Arrange
        $request = $this->request(null, ['currentAuthKey' => str_repeat('A', 43)]);

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->rotateKeys($this->access, $request));

        // Assert
        self::assertSame(401, $problem->status);
        self::assertSame(1, $this->scalar("SELECT revision FROM records WHERE id = '" . self::RECORD . "'"));
    }

    public function testAFullRotationIgnoresSharesThatEnded(): void
    {
        // Arrange
        $this->share();
        $this->db->executeStatement('UPDATE record_shares SET share_key = NULL, removed_at = CURRENT_TIMESTAMP');
        $request = $this->request([['id' => self::RECORD, 'expectedRevision' => 1, 'key' => self::enc('N'), 'data' => self::enc('Q'), 'shares' => []]]);

        // Act
        $this->accounts->rotateKeys($this->access, $request);

        // Assert
        self::assertSame(self::enc('Q'), $this->scalar("SELECT data FROM records WHERE id = '" . self::RECORD . "'"));
        self::assertNull($this->scalar('SELECT share_key FROM record_shares'));
    }

    private function grant(): void
    {
        $this->foreignAccount();
        $this->db->executeStatement(
            'INSERT INTO emergency_grants (id, owner_id, contact_id, wait_days, grant_key) VALUES (?, ?, ?, 14, ?)',
            ['0193a7c0-0000-7000-8000-000000000e01', $this->access->accountId, self::FOREIGN_ACCOUNT, self::enc('G')],
        );
    }

    public function testStoresTheRewrappedKeyOfATrustedContact(): void
    {
        // Arrange
        $this->grant();
        $request = $this->request(override: ['emergencyGrants' => [['id' => '0193a7c0-0000-7000-8000-000000000e01', 'key' => self::enc('H')]]]);

        // Act
        $this->accounts->rotateKeys($this->access, $request);

        // Assert
        self::assertSame(self::enc('H'), $this->scalar('SELECT grant_key FROM emergency_grants'));
    }

    public function testRefusesARotationThatLeavesAContactOut(): void
    {
        $this->grant();

        $problem = $this->problemOf(fn () => $this->accounts->rotateKeys($this->access, $this->request()));

        self::assertSame('grants_mismatch', $problem->problemCode);
    }
}
