<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration;

use OwnPass\Auth\SecurityNotices;
use OwnPass\Account\AccountService;
use OwnPass\Auth\AuthContext;
use OwnPass\Auth\Mailer;
use OwnPass\Auth\RateLimiter;
use OwnPass\Emergency\EmergencyService;

/** Alice (the owner) and Bob (her contact), with the emergency access service. */
abstract class EmergencyTestCase extends SessionTestCase
{
    protected const GRANT = '0193a7c0-0000-7000-8000-000000000e01';
    protected const RECORD = '0193a7c0-0000-7000-8000-000000000a01';

    protected EmergencyService $emergency;
    protected string $bobId;
    protected AuthContext $bob;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bobId = $this->foreignAccount();
        $this->bob = $this->asAccount($this->bobId);
        $this->emergency = $this->service($this->recordingMailer());
        $this->mails = [];
    }

    protected function service(Mailer $mailer, bool $enabled = true): EmergencyService
    {
        $limiter = new RateLimiter($this->db);
        $accounts = new AccountService($this->db, $this->login, $limiter, new SecurityNotices($this->recordingMailer()));

        return new EmergencyService($this->db, $accounts, $limiter, $mailer, 'https://vault.example.com', $enabled);
    }

    protected function failingMailer(): Mailer
    {
        return new class implements Mailer {
            public function send(string $to, string $subject, string $body, ?string $code = null, ?\OwnPass\Auth\MailLink $link = null): void
            {
                throw new \RuntimeException('no mail server');
            }
        };
    }

    /** @return array<string, mixed> */
    protected function grant(int $waitDays = 14): array
    {
        return $this->emergency->create($this->access, self::AUTH_KEY, self::GRANT, $this->bobId, $waitDays, self::enc('G'));
    }

    /** Moves a running request into the past, as if it was made this many days ago. */
    protected function age(int $days): void
    {
        $this->db->executeStatement(
            'UPDATE emergency_grants SET requested_at = ?',
            [gmdate('Y-m-d H:i:s', time() - $days * 86400 - 60)],
        );
    }

    protected function record(string $ownerId, string $id = self::RECORD): void
    {
        $this->db->executeStatement(
            'INSERT INTO records (id, owner_id, record_key, data, change_seq) VALUES (?, ?, ?, ?, 0)',
            [$id, $ownerId, self::enc('K'), self::enc('P')],
        );
    }
}
