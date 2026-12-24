<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\LinkState;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\LinkStateRule;
use App\Model\Rule\PasswordHashRule;
use App\Model\Service\PasswordResetException;
use App\Model\Service\RecordIdService;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Security\Passwords;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * A forgotten password set by the link of the mail. Every method takes the id of the user AND the secret of the link and checks
 * them again: no caller can set a password with an id alone, whatever action or signal of a presenter it came by.
 */
class PasswordResetFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly Passwords $passwords,
        private readonly ExpiryRule             $expiryRule,
        private readonly LinkStateRule          $linkStateRule,
        private readonly PasswordHashRule $passwordHashRule,
        private readonly RecordIdService $recordIds,
        private readonly ClockInterface $clock,
    )
    {
    }

    /**
     * The waiting request of the link. An expired one is removed.
     *
     * @throws PasswordResetException
     * @throws DbalException the request of an expired link is deleted
     */
    public function requestOfLink(string $userId, #[SensitiveParameter] string $forgetKey) : UserPasswordRequestEntity
    {
        // an id that no record can have is no link of ours (RecordIdService)
        $id = $this->recordIds->parse($userId);

        /** @var ?UserPasswordRequestEntity $request */
        $request = $id !== null && $forgetKey !== ''
            ? $this->em
            ->getRepository(UserPasswordRequestEntity::class)
            ->createQueryBuilder('_userPasswordRequest')
            ->where('_userPasswordRequest.user = :user')
            ->setParameter('user', $id)
            ->andWhere('_userPasswordRequest.forgetKey = :forgetKey')
            ->setParameter('forgetKey', $forgetKey)
            ->getQuery()
            ->getOneOrNullResult()
            : null;

        $expired = $request !== null && $this->expiryRule->isExpired($request->validUntil, $this->clock->now());
        $state = $this->linkStateRule->stateOf($request !== null, $expired);

        if ($request !== null && $state === LinkState::Expired) {
            $this->em->remove($request);
            $this->em->flush();
        }

        if ($request === null || $state !== LinkState::Valid) {
            throw new PasswordResetException($state === LinkState::Expired ? PasswordResetException::Expired : PasswordResetException::Unknown);
        }

        return $request;
    }

    /**
     * @throws PasswordResetException
     * @throws DbalException the request of an expired link is deleted
     */
    public function wasUsedBefore(
        string $userId,
        #[SensitiveParameter] string $forgetKey,
        #[SensitiveParameter] string $password,
    ) : bool
    {
        $used = $this->requestOfLink($userId, $forgetKey)->user->passwords;

        return $this->passwordHashRule->matchesAny($password, $used->map(static fn (UserPasswordEntity $item) : string => $item->password));
    }

    /**
     * Sets the password, uses up the link and forgets the "remember me" logins.
     *
     * @throws PasswordResetException
     * @throws DbalException the request of an expired link is deleted
     */
    public function reset(
        string $userId,
        #[SensitiveParameter] string $forgetKey,
        #[SensitiveParameter] string $password,
    ) : void
    {
        $request = $this->requestOfLink($userId, $forgetKey);
        $user = $request->user;
        $hash = $this->passwords->hash($password);

        $user->password = $hash;
        $user->updatedAt = $this->clock->now();

        $used = new UserPasswordEntity($this->clock->now());
        $used->user = $user;
        $used->password = $hash;
        $user->addUserPasswordEntity($used);

        foreach ($this->em->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user]) as $autoLogin) {
            $this->em->remove($autoLogin);
        }

        // one request for a user (unique in the database)
        $this->em->remove($request);
        $this->em->flush();
    }
}
