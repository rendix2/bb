<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AdminUserRoleResult;
use App\Model\Enum\BuiltInRole;
use App\Model\Service\LastAdministratorService;
use DateTimeImmutable;
use Doctrine\DBAL\Exception as DbalException;

/**
 * An administrator takes a role from an account. The role Admin is not taken from the last active administrator: asked BEFORE the account is
 * touched, here and not in each caller.
 */
class AdminUserRoleRemoveFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly LastAdministratorService $administrators,
    )
    {
    }

    /**
     * @throws DbalException
     */
    public function remove(UserEntity $userEntity, RoleEntity $roleEntity) : AdminUserRoleResult
    {
        return $this->em
            ->wrapInTransaction(
                function () use ($userEntity, $roleEntity) : AdminUserRoleResult {
                    if ($roleEntity->name === BuiltInRole::Admin->value && $this->administrators->isLast($userEntity)) {
                        return AdminUserRoleResult::LastAdministrator;
                    }

                    $userEntity->removeRoleEntity($roleEntity);
                    // bb: no ClockInterface in this project yet, the other facades take the time the same way
                    $userEntity->updatedAt = new DateTimeImmutable();

                    $this->em->persist($userEntity);

                    return AdminUserRoleResult::Changed;
                }
            );
    }
}
