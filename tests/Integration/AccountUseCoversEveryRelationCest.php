<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Service\AccountUseService;
use Tests\Support\IntegrationTester;

/**
 * The cleanup deletes accounts without a sign of use (AccountUseService): a new relation to a user must be listed there, or here as
 * one that says nothing about use.
 */
class AccountUseCoversEveryRelationCest
{
    /** what a registration creates or a guest can ask for; the roles and the histories are asked separately */
    private const array NOT_A_TRACE = [
        RoleEntity::class,
        UserActivationEntity::class,
        UserEmailEntity::class,
        UserPasswordEntity::class,
        UserPasswordRequestEntity::class,
    ];

    public function everyRelationToUserIsAsked(IntegrationTester $I) : void
    {
        $missing = [];

        foreach ($I->grabService(EntityManagerDecorator::class)->getMetadataFactory()->getAllMetadata() as $metadata) {
            $entity = $metadata->getName();

            if (in_array($entity, self::NOT_A_TRACE, true)) {
                continue;
            }

            foreach ($metadata->getAssociationMappings() as $property => $mapping) {
                $asked = AccountUseService::TRACES[$entity] ?? [];

                if ($mapping->isOwningSide() && $mapping->targetEntity === UserEntity::class && !in_array($property, $asked, true)) {
                    $missing[] = $entity . '::' . $property;
                }
            }
        }

        $I->assertSame([], $missing);
    }
}
