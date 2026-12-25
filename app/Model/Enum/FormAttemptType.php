<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * The forms whose requests are counted in user_password_request_attempt, each form apart (App\Model\Rule\PasswordRequestAttemptRule).
 * bb: the template has a table form_attempt of its own for this; to be unified with it later.
 */
enum FormAttemptType : string
{
    case PasswordRequest = 'password_request';
    case EmailChange = 'email_change';
    /** the wrong current passwords of a signed in user (App\Model\Service\CurrentPasswordCheckService) */
    case CurrentPassword = 'current_password';
    case Registration = 'registration';
}
