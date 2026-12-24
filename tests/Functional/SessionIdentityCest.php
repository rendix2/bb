<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\FunctionalTester;

/**
 * The signed in identity is checked against the database at every request (Core/SessionIdentityService), over HTTP.
 */
class SessionIdentityCest
{
    public function aRemovedRoleStopsWorking(FunctionalTester $I) : void
    {
        $user = $this->signedInAdmin($I);
        $role = $this->em($I)->getRepository(RoleEntity::class)->findOneBy(['name' => 'Admin']);
        $I->assertNotNull($role);
        $user->removeRoleEntity($role);
        $this->em($I)->flush();

        $I->amOnPage('/admin.role.list/');
        $I->seeRefused(403, 'the role is gone');
    }

    public function aDeactivatedAccountIsSignedOut(FunctionalTester $I) : void
    {
        $user = $this->signedInAdmin($I);
        $user->isActive = false;
        $this->em($I)->flush();

        $I->amOnPage('/admin.role.list/');
        $I->seeRefused(401, 'the account is off or gone');
    }

    public function aDeletedAccountIsSignedOut(FunctionalTester $I) : void
    {
        $user = $this->signedInAdmin($I);
        $this->em($I)->remove($user);
        $this->em($I)->flush();

        $I->amOnPage('/admin.role.list/');
        $I->seeRefused(401, 'the account is off or gone');
    }

    public function aPasswordChangedElsewhereSignsOut(FunctionalTester $I) : void
    {
        $user = $this->signedInAdmin($I);
        $user->password = 'another';
        $this->em($I)->flush();

        $I->amOnPage('/admin.role.list/');
        $I->seeRefused(401, 'the password changed');
        $I->amOnPage('/web.user.login/');
        $I->see('protože se změnilo heslo');
    }

    public function theOwnChangeOfThePasswordKeepsTheSession(FunctionalTester $I) : void
    {
        $this->signedInAdmin($I);
        $I->amOnPage('/web.user.change-password/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changePasswordForm']),
            [
                'currentPassword' => FunctionalTester::PASSWORD,
                'password' => 'Nove-heslo-123456!x',
                'password2' => 'Nove-heslo-123456!x',
            ],
        );
        $I->see('Heslo bylo');

        $I->amOnPage('/admin.role.list/');
        $I->seeResponseCodeIs(200);
    }

    public function theOwnChangeInTheAdministrationKeepsTheSession(FunctionalTester $I) : void
    {
        $user = $this->signedInAdmin($I);
        $I->amOnPage('/admin.user.edit/default/' . $user->uuid->toString());
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-editForm']),
            [
                'password' => 'Nove-heslo-123456!x',
                'password2' => 'Nove-heslo-123456!x',
            ],
        );
        $I->seePageIsOk('change the own password');

        $I->amOnPage('/admin.role.list/');
        $I->seeResponseCodeIs(200);
    }

    private function signedInAdmin(FunctionalTester $I) : UserEntity
    {
        $user = $I->createUser('identity');
        $role = $this->em($I)->getRepository(RoleEntity::class)->findOneBy(['name' => 'Admin']);
        $I->assertNotNull($role);
        $user->addRoleEntity($role);
        $this->em($I)->flush();
        $I->login($user->username, FunctionalTester::PASSWORD);
        $I->amOnPage('/admin.role.list/');
        $I->seeResponseCodeIs(200);

        return $user;
    }

    private function em(FunctionalTester $I) : EntityManagerDecorator
    {
        return $I->grabService(EntityManagerDecorator::class);
    }
}
