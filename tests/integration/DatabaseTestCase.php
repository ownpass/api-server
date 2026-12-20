<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration;

use OwnPass\Account\PdoAccountRegistrar;
use OwnPass\Account\RegisterRequestValidator;
use OwnPass\Auth\Mailer;
use OwnPass\Tests\Unit\OwnPass\Account\RegisterRequestValidator\ValidateTest;
use Doctrine\DBAL\Connection;
use OwnPass\Database\Migrations;
use PHPUnit\Framework\TestCase;

/** A scratch database with the real migrations, dropped after each test. */
abstract class DatabaseTestCase extends TestCase
{
    public const AUTH_KEY = 'ST6C_HRGSlkmiBdiPSBTxeuOLMSpiLT-4XnsawENUx0';

    protected Connection $db;

    private ScratchDatabase $scratch;

    /** @var list<string> the bodies of the mails that were sent */
    protected array $mails = [];

    protected function setUp(): void
    {
        $this->scratch = ScratchDatabase::open();
        $this->db = $this->scratch->db;
        Migrations::migrate($this->db);
    }

    protected function tearDown(): void
    {
        $this->scratch->drop();
    }

    protected function createAccount(string $email = 'alice@example.com'): string
    {
        $id = '0193a7c0-0000-7000-8000-' . substr(md5($email), 0, 12);
        $data = (new RegisterRequestValidator())->validate(['accountId' => $id, 'email' => $email] + ValidateTest::validBody());
        (new PdoAccountRegistrar($this->db))->register($data);

        return $id;
    }

    protected function authenticate(string $token, string $kind): \OwnPass\Auth\AuthContext
    {
        return (new \OwnPass\Auth\TokenAuthenticator($this->db))->authenticate(
            (new \Laminas\Diactoros\ServerRequest())->withHeader('Authorization', 'Bearer ' . $token),
            [$kind],
        );
    }

    protected function recordingMailer(): Mailer
    {
        $test = $this;

        return new class ($test) implements Mailer {
            public function __construct(private readonly DatabaseTestCase $test)
            {
            }

            public function send(string $to, string $subject, string $body, ?string $code = null, ?\OwnPass\Auth\MailLink $link = null): void
            {
                $this->test->recordMail($body);
            }
        };
    }

    public function recordMail(string $body): void
    {
        $this->mails[] = $body;
    }

    protected function lastCode(): string
    {
        self::assertNotSame([], $this->mails);
        preg_match('/code is (\d{8})/', (string) end($this->mails), $m);

        return $m[1] ?? '';
    }
}
