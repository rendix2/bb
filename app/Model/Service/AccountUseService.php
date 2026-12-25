<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\BanEntity;
use App\Model\Entity\FileEntity;
use App\Model\Entity\MassMailEntity;
use App\Model\Entity\PollAnswerEntity;
use App\Model\Entity\PollEntity;
use App\Model\Entity\PollVoteEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\PostHistoryEntity;
use App\Model\Entity\PrivateMessageEntity;
use App\Model\Entity\PrivateMessageParticipantEntity;
use App\Model\Entity\PrivateMessageThreadEntity;
use App\Model\Entity\ReportEntity;
use App\Model\Entity\SessionEntity;
use App\Model\Entity\ThankEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\TopicMoveEntity;
use App\Model\Entity\TopicWatchEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserFavouriteUserEntity;
use App\Model\Entity\UserForumPermissionEntity;
use App\Model\Entity\UserGroupMemberEntity;
use App\Model\Entity\UserModeratorEntity;
use App\Model\Entity\UserPasswordEntity;

/**
 * Whether an account has any sign of use. An activation row alone does not say "never activated": one can be left over from before
 * an administrator's decision removed it, or come with data of an older bb. A used account is neither cleaned up nor given a new
 * activation link. In doubt the account is used: what the cleanup deletes does not come back.
 * bb: the template has no content of users, it needs no such check.
 */
class AccountUseService
{
    /**
     * Who points at a user, and by which property (guarded by Integration/AccountUseCoversEveryRelationCest).
     */
    public const array TRACES = [
        BanEntity::class => ['user', 'createdBy'],
        FileEntity::class => ['user'],
        MassMailEntity::class => ['sentBy'],
        PollAnswerEntity::class => ['user'],
        PollEntity::class => ['user'],
        PollVoteEntity::class => ['user'],
        PostEntity::class => ['user'],
        PostHistoryEntity::class => ['user'],
        PrivateMessageEntity::class => ['user'],
        PrivateMessageParticipantEntity::class => ['user'],
        PrivateMessageThreadEntity::class => ['user'],
        ReportEntity::class => ['user', 'handledBy'],
        SessionEntity::class => ['user'],
        ThankEntity::class => ['user'],
        TopicEntity::class => ['user'],
        TopicMoveEntity::class => ['user'],
        TopicWatchEntity::class => ['user'],
        UserAutoLoginEntity::class => ['user'],
        UserEmailChangeRequestEntity::class => ['user'],
        UserFavouriteUserEntity::class => ['user', 'favouriteUser'],
        UserForumPermissionEntity::class => ['user'],
        UserGroupMemberEntity::class => ['user'],
        UserModeratorEntity::class => ['user'],
    ];

    public function __construct(
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    public function isUsed(UserEntity $user) : bool
    {
        // every change after the registration stamps it: an activation, a save by an administrator, a change of the password
        if ($user->updatedAt !== null || $user->avatar !== null || $user->signature !== null || $user->rank !== null) {
            return true;
        }

        if (!$user->roles->isEmpty()) {
            return true;
        }

        // the registration writes one of each
        if (
            $this->em->getRepository(UserPasswordEntity::class)->count(['user' => $user]) > 1
            || $this->em->getRepository(UserEmailEntity::class)->count(['user' => $user]) > 1
        ) {
            return true;
        }

        foreach (self::TRACES as $entity => $properties) {
            foreach ($properties as $property) {
                if ($this->em->getRepository($entity)->count([$property => $user]) > 0) {
                    return true;
                }
            }
        }

        return false;
    }
}
