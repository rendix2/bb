<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use Codeception\Attribute\Group;
use Tests\Support\FunctionalTester;

/**
 * `allowRowsAction()` of the datagrid only decides what the page SHOWS: the grids are `SecuredDatagrid`s (App\UI\Grid), which ask the
 * very same condition on the server before any handler runs. Every "forbidden" case has a twin that is allowed, so the hand made request
 * is known to be well formed.
 */
#[Group('grid')]
class GridRowPermissionsCest
{
    public function _before(FunctionalTester $I) : void
    {
        $I->loginAs(FunctionalTester::ROLE_ADMIN);
    }

    public function anAdminCannotDeleteHimselfBySignal(FunctionalTester $I) : void
    {
        $own = $this->em($I)->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);

        if ($own === null) {
            $I->fail('The fixture user TestUsername is missing.');
        }

        $uuid = $own->uuid->toString();
        $I->amOnPage($this->deleteUrl($uuid));

        $I->seeRefused(403, 'delete own account');
        $I->assertTrue($this->userExists($I, $uuid), 'The admin deleted his own account by a hand made request.');
    }

    public function anAdminDeletesAnotherUserBySignal(FunctionalTester $I) : void
    {
        $uuid = $I->createUser('gridperm')->uuid->toString();

        $I->amOnPage($this->deleteUrl($uuid));

        $I->seePageIsOk('delete another account');
        $I->assertFalse($this->userExists($I, $uuid), 'The hand made delete request does not work at all (the test request is wrong).');
    }

    private function deleteUrl(string $id) : string
    {
        return '/admin.user.list/?' . http_build_query(
            [
                'grid-__id' => $id,
                'grid-__key' => 'delete',
                'do' => 'grid-actionCallback',
            ],
        );
    }

    private function userExists(FunctionalTester $I, string $uuid) : bool
    {
        $em = $this->em($I);
        $em->clear();

        return $em->getRepository(UserEntity::class)->findOneBy(['uuid' => $uuid]) !== null;
    }

    private function em(FunctionalTester $I) : EntityManagerDecorator
    {
        return $I->grabService(EntityManagerDecorator::class);
    }
}
