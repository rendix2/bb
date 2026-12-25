<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * The forms whose use is limited per IP address (and per e-mail), App\Model\Service\FormAttemptService.
 */
enum FormAttemptType : string
{
    case Registration = 'registration';
    case ActivationResend = 'activation_resend';
    /** the current password asked again of a signed in user (a stolen session must not guess it) */
    case CurrentPassword = 'current_password';
    /** a request to change the e-mail sends a mail to any address the signed in user types */
    case EmailChange = 'email_change';
    /** bb: a request for a new password is counted here too (the template keeps a table of its own for it) */
    case PasswordRequest = 'password_request';

    /**
     * Whether the attempts of one IP address are limited; the current password is asked only of a signed in user.
     */
    public function limitsIp() : bool
    {
        return $this !== self::CurrentPassword;
    }

    /**
     * Whether the attempts of one e-mail are limited; a registration may be repeated for an address after a mistake.
     */
    public function limitsEmail() : bool
    {
        return $this !== self::Registration;
    }

    /**
     * How many attempts are allowed within windowSeconds().
     */
    public function maxAttempts() : int
    {
        return match ($this) {
            self::ActivationResend => 3,
            self::Registration, self::CurrentPassword, self::EmailChange, self::PasswordRequest => 5,
        };
    }

    public function windowSeconds() : int
    {
        return match ($this) {
            self::Registration, self::EmailChange => 3600,
            self::ActivationResend, self::CurrentPassword, self::PasswordRequest => 900,
        };
    }
}
