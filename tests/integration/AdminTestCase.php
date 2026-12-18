<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration;

use OwnPass\Admin\AdminService;

/** Alice is the first account and so an administrator. Bob is a plain user. */
abstract class AdminTestCase extends SessionTestCase
{
    protected AdminService $admin;
    protected string $bobId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = new AdminService($this->pdo, $this->recordingMailer(), 'https://vault.example.com');
        $this->bobId = $this->foreignAccount();
        $this->pdo->exec("UPDATE accounts SET role = 'admin' WHERE email = 'alice@example.com'");
        $this->mails = [];
    }
}
