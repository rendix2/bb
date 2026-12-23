<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\BanProblem;
use DateTimeImmutable;
use Nette\Http\IPAddress;
use Nette\Utils\Strings;
use Nette\Utils\Validators;

/**
 * What a ban must look like to be saved. No collaborators, the written values and the instant come in.
 */
class BanInputRule
{
    /** the length of the column `email` of a ban */
    private const int EMAIL_LENGTH = 512;

    /**
     * A ban needs at least one of: a user, an e-mail, an address.
     */
    public function hasTarget(?string $username, ?string $email, ?string $ipAddress) : bool
    {
        return $username !== null || $email !== null || $ipAddress !== null;
    }

    public function problemOf(?string $email, ?string $ipAddress, string $reason, ?DateTimeImmutable $expiresAt, DateTimeImmutable $now) : ?BanProblem
    {
        if ($email !== null && (!Validators::isEmail($email) || Strings::length($email) > self::EMAIL_LENGTH)) {
            return BanProblem::Email;
        }

        if ($ipAddress !== null && !IPAddress::isValid($ipAddress)) {
            return BanProblem::IpAddress;
        }

        if ($reason === '') {
            return BanProblem::Reason;
        }

        if ($expiresAt !== null && $expiresAt <= $now) {
            return BanProblem::Expiry;
        }

        return null;
    }
}
