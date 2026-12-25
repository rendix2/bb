<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserActivationEntity;
use App\Model\Enum\AccountDeletionResult;
use App\Model\Rule\RetentionRule;
use App\Model\Service\AccountUseService;
use Doctrine\DBAL\Types\Types;
use Psr\Clock\ClockInterface;

/**
 * The use-case "throw away what has expired" (`bin/console app:cleanup`).
 */
class CleanupFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly RetentionRule $retention,
        private readonly AccountDeletionFacade $accounts,
        private readonly AccountUseService $accountUse,
    )
    {
    }

    /**
     * @return array<string, int> what => how many rows were deleted
     */
    public function cleanUp() : array
    {
        return ['accounts never activated' => $this->deleteNeverActivated()];
    }

    /**
     * An inactive account whose activation expired long ago: nobody can activate it any more, and it keeps its username and e-mail.
     * An account an administrator deactivated has no activation (UserEntity::forgetActivationDecidedByAdmin()) and stays.
     * A used account with a left over activation stays too (AccountUseService).
     * bb: deleted as every account (AccountDeletionFacade), so its mails and attempts go too.
     */
    private function deleteNeverActivated() : int
    {
        /** @var list<UserActivationEntity> $activations */
        $activations = $this->em
            ->getRepository(UserActivationEntity::class)
            ->createQueryBuilder('_activation')
            ->addSelect('_user')
            ->join('_activation.user', '_user')
            ->where('_activation.validUntil < :limit')
            ->setParameter(
                'limit',
                $this->retention
                    ->activationsExpiredBefore(
                        $this->clock
                            ->now(),
                    ),
                Types::DATETIMETZ_IMMUTABLE,
            )
            ->andWhere('_user.isActive = :active')
            ->setParameter('active', false)
            ->getQuery()
            ->getResult();

        $users = [];

        foreach ($activations as $activation) {
            $users[$activation->user->id] = $activation->user;
        }

        $deleted = 0;

        foreach ($users as $user) {
            if (!$this->accountUse->isUsed($user) && $this->accounts->delete($user) === AccountDeletionResult::Deleted) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
