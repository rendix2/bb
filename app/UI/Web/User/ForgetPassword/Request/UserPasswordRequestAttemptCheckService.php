<?php declare(strict_types=1);

namespace App\UI\Web\User\ForgetPassword\Request;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Rule\IpAddressRule;
use DateTimeImmutable;
use InvalidArgumentException;
use Nette\Utils\Strings;

/**
 * class UserPasswordRequestAttemptCheckService
 *
 * Rate limiting žádostí o obnovu hesla - stejný princip jako UserLoginAttemptCheckService
 * u loginu (app/UI/Web/User/Login/), ale s vlastní tabulkou/limity (žádost o heslo se
 * nemá počítat do login pokusů a naopak - jsou to nezávislá rizika: login throttling brání
 * uhodnutí hesla, tohle brání spamování cizí schránky odkazy na obnovu hesla).
 *
 * @package App\UI\Web\User\ForgetPassword\Request
 */
class UserPasswordRequestAttemptCheckService
{
    private int $maxAttempts;

    private int $lockTimeSeconds;

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly IpAddressRule $ipAddressRule,
    )
    {
        $this->maxAttempts = 5;
        $this->lockTimeSeconds = 900;
    }

    public function logAttempt(string $email, string $ipAddress) : void
    {
        if (!$this->ipAddressRule->isValid($ipAddress)) {
            throw new InvalidArgumentException("Neplatná IP adresa: $ipAddress");
        }

        $userPasswordRequestAttemptEntity = new UserPasswordRequestAttemptEntity();
        $userPasswordRequestAttemptEntity->email = Strings::lower($email);
        $userPasswordRequestAttemptEntity->ipAddress = $ipAddress;

        $this->em->persist($userPasswordRequestAttemptEntity);
        $this->em->flush();
    }

    public function isIpBlocked(string $ipAddress) : bool
    {
        if (!$this->ipAddressRule->isValid($ipAddress)) {
            throw new InvalidArgumentException("Neplatná IP adresa: $ipAddress");
        }

        $since = new DateTimeImmutable("-{$this->lockTimeSeconds} seconds");

        $count = $this->em
            ->getRepository(UserPasswordRequestAttemptEntity::class)
            ->createQueryBuilder('_attempt')

            ->select('count(_attempt.id)')

            ->where('_attempt.ipAddress = :ipAddress')
            ->setParameter('ipAddress', $ipAddress)

            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since)

            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count >= $this->maxAttempts;
    }

    public function isEmailBlocked(string $email) : bool
    {
        $since = new DateTimeImmutable("-{$this->lockTimeSeconds} seconds");

        $count = $this->em
            ->getRepository(UserPasswordRequestAttemptEntity::class)
            ->createQueryBuilder('_attempt')

            ->select('count(_attempt.id)')

            ->where('LOWER(_attempt.email) = :email')
            ->setParameter('email', Strings::lower($email))

            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since)

            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count >= $this->maxAttempts;
    }
}
