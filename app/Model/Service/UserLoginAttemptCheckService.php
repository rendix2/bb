<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Rule\IpAddressRule;
use App\Model\Rule\LoginAttemptRule;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;

class UserLoginAttemptCheckService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly GeoIpService           $geoIpService,
        private readonly BrowserNameService     $browserName,
        private readonly LoginAttemptRule $loginAttemptRule,
        private readonly IpAddressRule $ipAddressRule,
        private readonly ClockInterface $clock,
    )
    {
    }

    public function logAttempt(string $username, string $ipAddress) : void
    {
        if (!$this->ipAddressRule->isValid($ipAddress)) {
            throw new InvalidArgumentException("Neplatná IP adresa: $ipAddress");
        }

        $geoIpArray = $this->geoIpService->getInfo($ipAddress);

        $userLoginAttemptEntity = new UserLoginAttemptEntity($this->clock->now());
        $userLoginAttemptEntity->username = $this->loginAttemptRule->usernameKey($username);
        $userLoginAttemptEntity->ipAddress = $ipAddress;
        $userLoginAttemptEntity->userAgent = $this->browserName->current();
        $userLoginAttemptEntity->countryCode = $geoIpArray['country'];

        $this->em->persist($userLoginAttemptEntity);
        $this->em->flush();
    }

    public function isIpBlocked(string $ipAddress) : bool
    {
        $since = $this->loginAttemptRule->windowStart($this->clock->now());

        if (!$this->ipAddressRule->isValid($ipAddress)) {
            throw new InvalidArgumentException("Neplatná IP adresa: $ipAddress");
        }

        $count = $this->em
            ->getRepository(UserLoginAttemptEntity::class)
            ->createQueryBuilder('_attempt')

            ->select('count(_attempt.id)')

            ->where('_attempt.ipAddress = :ipAddress')
            ->setParameter('ipAddress', $ipAddress)

            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since)

            ->getQuery()
            ->getSingleScalarResult();

        return $this->loginAttemptRule->isBlocked((int) $count);
    }

    public function isUserNameBlocked(string $username) : bool
    {
        $since = $this->loginAttemptRule->windowStart($this->clock->now());

        $count = $this->em
            ->getRepository(UserLoginAttemptEntity::class)
            ->createQueryBuilder('_attempt')

            ->select('count(_attempt.id)')

            ->where('LOWER(_attempt.username) = :username')
            ->setParameter(
                'username',
                $this->loginAttemptRule
                    ->usernameKey($username),
            )

            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since)

            ->getQuery()
            ->getSingleScalarResult();

        return $this->loginAttemptRule->isBlocked((int) $count);
    }

    /**
     * A successful login clears the attempts of THAT USERNAME. Never those of the IP: whoever owns any account would reset the limit
     * of his IP between the guesses of the passwords of the others (password spraying).
     */
    public function clearAttempts(string $username) : void
    {
        $this->em
            ->createQueryBuilder()
            ->delete(UserLoginAttemptEntity::class, 'a')

            ->where('LOWER(a.username) = :username')
            ->setParameter(
                'username',
                $this->loginAttemptRule
                    ->usernameKey($username),
            )

            ->getQuery()
            ->execute();
    }
}
