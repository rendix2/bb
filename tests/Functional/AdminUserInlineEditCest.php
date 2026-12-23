<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\FunctionalTester;

/**
 * The quick edit of the list of the users over real HTTP: it goes through `UserFacade::update()`, so the last active administrator is not
 * deactivated by it either. `_after` makes the fixture administrator active again, so a failure here does not break the other tests.
 */
class AdminUserInlineEditCest
{
    public function _after(FunctionalTester $I) : void
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $em->clear();
        $admin = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);

        if ($admin !== null && !$admin->isActive) {
            $admin->isActive = true;
            $em->flush();
        }
    }

    public function anotherUserIsDeactivatedAndTheChangedEmailIsRemembered(FunctionalTester $I) : void
    {
        $user = $I->createUser('inlineoff');
        $id = $user->id;
        $email = 'new' . $user->email;
        $I->loginAs(FunctionalTester::ROLE_ADMIN);

        $this->quickEdit(
            $I,
            $user->uuid->toString(),
            [
                'isActive' => '0',
                'email' => $email,
            ],
        );
        $I->seePageIsOk('quick edit');

        $saved = $this->userOf($I, $id);
        $I->assertNotNull($saved);
        $I->assertFalse($saved->isActive);
        $I->assertSame($email, $saved->email);
        $I->assertCount(1, $saved->emails);
    }

    public function everyFieldOfTheRowIsSaved(FunctionalTester $I) : void
    {
        $user = $I->createUser('inlineall', false);
        $id = $user->id;
        $username = 'x' . $user->username;
        $email = 'x' . $user->email;
        $I->loginAs(FunctionalTester::ROLE_ADMIN);

        $this->quickEdit(
            $I,
            $user->uuid->toString(),
            [
                'name' => 'Every',
                'surname' => 'Field',
                'username' => $username,
                'email' => $email,
                'isActive' => '1',
            ],
        );
        $I->seePageIsOk('quick edit');

        $saved = $this->userOf($I, $id);
        $I->assertNotNull($saved);
        $I->assertSame(['Every', 'Field', $username, $email, true], [$saved->name, $saved->surname, $saved->username, $saved->email, $saved->isActive]);
    }

    public function theLastAdministratorIsNotDeactivated(FunctionalTester $I) : void
    {
        $I->loginAs(FunctionalTester::ROLE_ADMIN);
        $admin = $I->grabService(EntityManagerDecorator::class)->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $I->assertNotNull($admin);
        $id = $admin->id;

        $this->quickEdit(
            $I,
            $admin->uuid->toString(),
            [
                'isActive' => '0',
                'name' => 'Changed',
                'surname' => 'Person',
            ],
        );

        $saved = $this->userOf($I, $id);
        $I->assertNotNull($saved);
        $I->assertTrue($saved->isActive);
        $I->assertNotSame('Changed', $saved->name, 'A refused quick edit changed the other fields.');
        $I->seePageIsOk('quick edit');
        $I->seeInSource('Poslední aktivní správce musí zůstat aktivní a mít roli Admin.');
    }

    /**
     * @param array<string, string> $values
     */
    private function quickEdit(FunctionalTester $I, string $uuid, array $values) : void
    {
        $I->amOnPage('/admin.user.list/?grid-id=' . $uuid . '&do=grid-inlineEdit');
        $I->submitForm(Locator::find('form', ['id' => 'frm-grid-filter']), ['inline_edit' => $values], 'inline_edit[submit]');
    }

    private function userOf(FunctionalTester $I, int $id) : ?UserEntity
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $em->clear();

        return $em->find(UserEntity::class, $id);
    }
}
