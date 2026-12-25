<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\FormAttemptType;
use DateTimeImmutable;
use Nette\Utils\Strings;

/**
 * The limit of the requests for a new password and for a change of the e-mail (per IP address and per e-mail, each form apart): 5 requests
 * within 900 seconds for a password, within an hour for a change of the e-mail and for a registration (as in web-project). A limit of its own, not the
 * one of the sign in: it protects a mailbox from being flooded with links, the other one the passwords from being guessed - two risks that
 * may get two numbers.
 */
class PasswordRequestAttemptRule
{
    private const int MAX_ATTEMPTS = 5;

    private const int PASSWORD_REQUEST_WINDOW_SECONDS = 900;

    private const int HOUR_SECONDS = 3600;

    /**
     * The oldest instant that still counts.
     */
    public function windowStart(FormAttemptType $type, DateTimeImmutable $now) : DateTimeImmutable
    {
        $seconds = match ($type) {
            FormAttemptType::PasswordRequest, FormAttemptType::CurrentPassword => self::PASSWORD_REQUEST_WINDOW_SECONDS,
            FormAttemptType::EmailChange, FormAttemptType::Registration => self::HOUR_SECONDS,
        };

        return $now->modify('-' . $seconds . ' seconds');
    }

    public function isBlocked(int $attemptsInWindow) : bool
    {
        return $attemptsInWindow >= self::MAX_ATTEMPTS;
    }

    public function emailKey(string $email) : string
    {
        return Strings::lower($email);
    }
}
