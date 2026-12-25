<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Enum\FormAttemptType;
use App\Model\Rule\IpAddressRule;
use App\Model\Rule\PasswordRequestAttemptRule;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;

/**
 * class UserPasswordRequestAttemptCheckService
 *
 * Also the requests for a change of the e-mail, each form counted apart (FormAttemptType).
 *
 * Rate limiting žádostí o obnovu hesla - stejný princip jako UserLoginAttemptCheckService
 * u loginu, ale s vlastní tabulkou/limity (žádost o heslo se
 * nemá počítat do login pokusů a naopak - jsou to nezávislá rizika: login throttling brání
 * uhodnutí hesla, tohle brání spamování cizí schránky odkazy na obnovu hesla).
 *
 * @package App\Model\Service
 */
class UserPasswordRequestAttemptCheckService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly IpAddressRule $ipAddressRule,
        private readonly PasswordRequestAttemptRule $passwordRequestAttemptRule,
        private readonly ClockInterface $clock,
    )
    {
    }

    public function logAttempt(FormAttemptType $type, string $email, string $ipAddress) : void
    {
        if (!$this->ipAddressRule->isValid($ipAddress)) {
            throw new InvalidArgumentException("Neplatná IP adresa: $ipAddress");
        }

        $userPasswordRequestAttemptEntity = new UserPasswordRequestAttemptEntity($type, $this->clock->now());
        $userPasswordRequestAttemptEntity->email = $this->passwordRequestAttemptRule->emailKey($email);
        $userPasswordRequestAttemptEntity->ipAddress = $ipAddress;

        $this->em->persist($userPasswordRequestAttemptEntity);
        $this->em->flush();
    }

    /**
     * Forgets the attempts of the e-mail (a right current password).
     */
    public function clear(FormAttemptType $type, string $email) : void
    {
        $this->em
            ->createQueryBuilder()
            ->delete(UserPasswordRequestAttemptEntity::class, '_attempt')

            ->where('LOWER(_attempt.email) = :email')
            ->setParameter(
                'email',
                $this->passwordRequestAttemptRule
                    ->emailKey($email),
            )

            ->andWhere('_attempt.type = :type')
            ->setParameter('type', $type)

            ->getQuery()
            ->execute();
    }

    public function isIpBlocked(FormAttemptType $type, string $ipAddress) : bool
    {
        if (!$this->ipAddressRule->isValid($ipAddress)) {
            throw new InvalidArgumentException("Neplatná IP adresa: $ipAddress");
        }

        $since = $this->passwordRequestAttemptRule->windowStart($type, $this->clock->now());

        $count = $this->em
            ->getRepository(UserPasswordRequestAttemptEntity::class)
            ->createQueryBuilder('_attempt')

            ->select('count(_attempt.id)')

            ->where('_attempt.ipAddress = :ipAddress')
            ->setParameter('ipAddress', $ipAddress)

            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since)

            ->andWhere('_attempt.type = :type')
            ->setParameter('type', $type)

            ->getQuery()
            ->getSingleScalarResult();

        return $this->passwordRequestAttemptRule->isBlocked((int) $count);
    }

    public function isEmailBlocked(FormAttemptType $type, string $email) : bool
    {
        $since = $this->passwordRequestAttemptRule->windowStart($type, $this->clock->now());

        $count = $this->em
            ->getRepository(UserPasswordRequestAttemptEntity::class)
            ->createQueryBuilder('_attempt')

            ->select('count(_attempt.id)')

            ->where('LOWER(_attempt.email) = :email')
            ->setParameter(
                'email',
                $this->passwordRequestAttemptRule
                    ->emailKey($email),
            )

            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since)

            ->andWhere('_attempt.type = :type')
            ->setParameter('type', $type)

            ->getQuery()
            ->getSingleScalarResult();

        return $this->passwordRequestAttemptRule->isBlocked((int) $count);
    }
}
