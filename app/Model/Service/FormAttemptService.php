<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\FormAttemptEntity;
use App\Model\Enum\FormAttemptType;
use App\Model\Rule\AttemptLimitRule;
use App\Model\Rule\IpAddressRule;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;

/**
 * Rate limits of public forms: per IP address and per e-mail, the limits of the form are in FormAttemptType.
 */
class FormAttemptService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly AttemptLimitRule $limits,
        private readonly IpAddressRule $ipAddressRule,
    )
    {
    }

    public function log(FormAttemptType $type, string $email, string $ipAddress) : void
    {
        $this->checkAddress($ipAddress);

        $attempt = new FormAttemptEntity($this->clock->now());
        $attempt->type = $type;
        $attempt->email = $this->limits->emailKey($email);
        $attempt->ipAddress = $ipAddress;

        $this->em->persist($attempt);
        $this->em->flush();
    }

    /**
     * Forgets the attempts of an e-mail (the right password ends the counting of the wrong ones).
     */
    public function clear(FormAttemptType $type, string $email) : void
    {
        $this->em
            ->createQueryBuilder()
            ->delete(FormAttemptEntity::class, '_attempt')
            ->where('_attempt.type = :type')
            ->setParameter('type', $type)
            ->andWhere('_attempt.email = :email')
            ->setParameter(
                'email',
                $this->limits
                    ->emailKey($email),
            )
            ->getQuery()
            ->execute();
    }

    public function isIpBlocked(FormAttemptType $type, string $ipAddress) : bool
    {
        $this->checkAddress($ipAddress);

        return $this->isBlocked($type, '_attempt.ipAddress', $ipAddress);
    }

    public function isEmailBlocked(FormAttemptType $type, string $email) : bool
    {
        return $this->isBlocked($type, '_attempt.email', $this->limits->emailKey($email));
    }

    private function isBlocked(FormAttemptType $type, string $field, string $value) : bool
    {
        $since = $this->limits->windowStart($type, $this->clock->now());

        $count = $this->em
            ->getRepository(FormAttemptEntity::class)
            ->createQueryBuilder('_attempt')
            ->select('count(_attempt.id)')
            ->where('_attempt.type = :type')
            ->setParameter('type', $type)
            ->andWhere(
                $this->em
                    ->getExpressionBuilder()
                    ->eq($field, ':value'),
            )
            ->setParameter('value', $value)
            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();

        return $this->limits->isBlocked($type, (int) $count);
    }

    /**
     * bb: a text that is no IP address is a mistake of the caller, said before the database says it
     */
    private function checkAddress(string $ipAddress) : void
    {
        if (!$this->ipAddressRule->isValid($ipAddress)) {
            throw new InvalidArgumentException("Neplatná IP adresa: $ipAddress");
        }
    }
}
