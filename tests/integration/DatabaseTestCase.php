<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration;

use OwnPass\Account\PdoAccountRegistrar;
use OwnPass\Account\RegisterRequestValidator;
use OwnPass\Auth\Mailer;
use OwnPass\Database\Migrator;
use OwnPass\Tests\Unit\OwnPass\Account\RegisterRequestValidator\ValidateTest;
use PDO;
use PHPUnit\Framework\TestCase;

/** A scratch schema with the real migrations, dropped after each test. Needs the `db` service. */
abstract class DatabaseTestCase extends TestCase
{
    public const AUTH_KEY = 'ST6C_HRGSlkmiBdiPSBTxeuOLMSpiLT-4XnsawENUx0';

    protected PDO $pdo;

    /** @var list<string> the bodies of the mails that were sent */
    protected array $mails = [];

    protected function setUp(): void
    {
        $this->pdo = new PDO(
            (string) getenv('DATABASE_URL'),
            (string) getenv('DATABASE_USER'),
            (string) getenv('DATABASE_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $this->pdo->exec('DROP SCHEMA IF EXISTS scratch CASCADE; CREATE SCHEMA scratch; SET search_path TO scratch, public');
        (new Migrator($this->pdo, __DIR__ . '/../../migrations'))->migrate();
    }

    protected function tearDown(): void
    {
        $this->pdo->exec('SET search_path TO public; DROP SCHEMA IF EXISTS scratch CASCADE');
    }

    protected function createAccount(string $email = 'alice@example.com'): string
    {
        $id = '0193a7c0-0000-7000-8000-' . substr(md5($email), 0, 12);
        $data = (new RegisterRequestValidator())->validate(['accountId' => $id, 'email' => $email] + ValidateTest::validBody());
        (new PdoAccountRegistrar($this->pdo))->register($data);

        return $id;
    }

    protected function authenticate(string $token, string $kind): \OwnPass\Auth\AuthContext
    {
        return (new \OwnPass\Auth\TokenAuthenticator($this->pdo))->authenticate(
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
