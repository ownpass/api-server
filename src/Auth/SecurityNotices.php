<?php

declare(strict_types=1);

namespace OwnPass\Auth;

/** Mails the owner of an account when something about its security changed, so that a stranger cannot do it quietly. */
final class SecurityNotices
{
    public function __construct(private readonly Mailer $mailer)
    {
    }

    /** Never fails: the change has been made already. */
    public function tell(string $to, string $subject, string $whatHappened): void
    {
        try {
            $this->mailer->send($to, $subject, $whatHappened . "\nIf this was not you, change your master password and tell your administrator.");
        } catch (\Throwable $e) {
            error_log('Security notice mail failed: ' . $e->getMessage());
        }
    }
}
