<?php declare(strict_types=1);

namespace App\Model\Service;

use RuntimeException;

/**
 * A reset link that cannot set a password: `unknown` (no such user, no waiting request, another secret) or `expired`.
 */
final class PasswordResetException extends RuntimeException
{
    public const string Unknown = 'unknown';

    public const string Expired = 'expired';

    public function __construct(
        public readonly string $reason,
    )
    {
        parent::__construct('Password reset refused: ' . $reason);
    }
}
