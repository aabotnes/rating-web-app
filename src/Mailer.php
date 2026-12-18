<?php
declare(strict_types=1);

namespace App;

/**
 * Outgoing email. Phase 1 only records messages in data/logs/mail.log; SMTP sending
 * (PHPMailer) arrives in phase 7. Until then every flow works without email.
 */
final class Mailer
{
    public static function enabled(): bool
    {
        return false;
    }

    public static function send(string $to, string $subject, string $body): bool
    {
        // Bodies may hold reset links, so only the envelope is logged.
        $line = sprintf("[%s] not sent (email disabled) to=%s subject=%s\n", gmdate('c'), $to, $subject);
        file_put_contents(App::dataDir() . '/logs/mail.log', $line, FILE_APPEND | LOCK_EX);
        return self::enabled();
    }
}
