<?php

declare(strict_types=1);

namespace OwnPass\Emergency;

use Doctrine\DBAL\Connection;
use OwnPass\Auth\Mailer;
use OwnPass\Auth\MailLink;

/**
 * Mails about a running waiting period, sent by bin/purge: halfway, one day before the release and at the release. A
 * mail that cannot be sent is tried again on the next run.
 */
class ReminderService
{
    private const HALFWAY = 1;
    private const LAST_DAY = 2;
    private const RELEASED = 3;

    public function __construct(private readonly Connection $db, private readonly Mailer $mailer, private readonly string $publicUrl)
    {
    }

    /** @return int how many grants were mailed about */
    public function send(?int $now = null): int
    {
        $now ??= time();
        $rows = $this->db->fetchAllAssociative(
            'SELECT g.id, g.wait_days, g.requested_at, g.notice_stage, o.email AS owner_email, o.name AS owner_name,'
            . ' c.email AS contact_email, c.name AS contact_name'
            . ' FROM emergency_grants g JOIN accounts o ON o.id = g.owner_id JOIN accounts c ON c.id = g.contact_id'
            . ' WHERE g.requested_at IS NOT NULL AND g.notice_stage < ?',
            [self::RELEASED],
        );

        $sent = 0;
        foreach ($rows as $row) {
            $stage = self::due((string) $row['requested_at'], (int) $row['wait_days'], $now);
            if ($stage <= (int) $row['notice_stage']) {
                continue;
            }
            try {
                $this->mail($row, $stage);
            } catch (\Throwable $e) {
                error_log('Emergency access reminder failed: ' . $e->getMessage());
                continue;
            }
            // Only while the same request runs: a refusal in the meantime starts again at 0.
            $this->db->executeStatement('UPDATE emergency_grants SET notice_stage = ? WHERE id = ? AND requested_at = ?', [$stage, $row['id'], $row['requested_at']]);
            $sent++;
        }

        return $sent;
    }

    /** The latest mail that is due: earlier ones that were missed are not sent anymore. */
    public static function due(string $requestedAt, int $waitDays, int $now): int
    {
        $available = (int) Grant::availableAt($requestedAt, $waitDays);

        return match (true) {
            $now >= $available => self::RELEASED,
            // With a single day, the request mail itself already came one day before.
            $waitDays > 1 && $now >= $available - Grant::DAY => self::LAST_DAY,
            $now >= $available - intdiv($waitDays * Grant::DAY, 2) => self::HALFWAY,
            default => 0,
        };
    }

    /** @param array<string, mixed> $row */
    private function mail(array $row, int $stage): void
    {
        $link = new MailLink('Open OwnPass', rtrim($this->publicUrl, '/') . '/#/emergency');
        $owner = (string) $row['owner_email'];
        $contact = (string) $row['contact_name'];

        if ($stage === self::RELEASED) {
            $this->mailer->send($owner, 'Emergency access to your vault is now open', "The waiting period is over: {$contact} can read your passwords. You can still take the access back.", link: $link);
            $this->mailer->send((string) $row['contact_email'], 'Emergency access is open', "The waiting period is over: you can now read the passwords of {$row['owner_name']}.", link: $link);

            return;
        }
        $when = $stage === self::LAST_DAY ? 'in less than a day' : 'when half of the waiting period is left';
        $this->mailer->send(
            $owner,
            'Reminder: emergency access to your vault was requested',
            $stage === self::LAST_DAY
                ? "{$contact} gets access to your passwords {$when}. Sign in and refuse if you do not want this."
                : "{$contact} asked for access to your passwords and half of the waiting period has passed. Sign in and refuse if you do not want this.",
            link: $link,
        );
    }
}
