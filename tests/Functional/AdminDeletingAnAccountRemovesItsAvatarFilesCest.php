<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use Codeception\Util\Locator;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\Support\FunctionalTester;

/**
 * An administrator who deletes an account in the list of the users deletes the files of its avatar too, and only then.
 *
 * `AccountDeletionFacade` (from web-project, which keeps no avatar files) knows nothing about files: `UserDataGrid` reads the avatar before the
 * delete and calls `UserAvatarService::removeFiles()` only after `AccountDeletionResult::Deleted`, so the last active administrator, who is
 * kept, keeps the files. Nobody is offered his own deletion (`OwnAccountRule`), so the request for him comes from a second administrator
 * whose role Admin was taken away after he signed in: the roles stay in the session until it ends. The test web server writes to temp/web-test/images (config/env/testDatabase.neon).
 */
class AdminDeletingAnAccountRemovesItsAvatarFilesCest
{
    /** @var list<string> the names of the avatars written by the test */
    private array $names;

    public function _before(FunctionalTester $I) : void
    {
        $this->names = [];
    }

    public function _after(FunctionalTester $I) : void
    {
        $dir = codecept_root_dir('temp/web-test/images');

        foreach ($this->names as $name) {
            if (!is_dir($dir)) {
                break;
            }

            foreach (Finder::findFiles($name)->from($dir) as $file) {
                FileSystem::delete($file->getPathname());
            }
        }

        $this->names = [];
    }

    public function theFilesOfTheDeletedAccountAreGone(FunctionalTester $I) : void
    {
        $user = $I->createUser('delavatar');
        $I->login($user->username, FunctionalTester::PASSWORD);
        $name = $this->uploadAvatar($I, $user->id);

        $I->loginAs(FunctionalTester::ROLE_ADMIN);
        $this->deleteInTheList($I, $user->uuid->toString());
        $I->seePageIsOk('delete');

        $I->assertNull($this->userOf($I, $user->id), 'The account was not deleted.');
        $I->assertFileDoesNotExist($this->thumbnail($name));
        $I->assertFileDoesNotExist($this->original($name));
    }

    public function theFilesOfTheLastAdministratorStayWithHim(FunctionalTester $I) : void
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $admin = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $role = $em->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($admin);
        $I->assertNotNull($role);
        $id = $admin->id;
        $uuid = $admin->uuid->toString();
        $second = $I->createUser('formeradmin');
        $second->addRoleEntity($role);
        $em->flush();
        $secondId = $second->id;
        $secondName = $second->username;

        $I->loginAs(FunctionalTester::ROLE_ADMIN);
        $name = $this->uploadAvatar($I, $id);

        try {
            $I->resetCookie('PHPSESSID');
            $I->login($secondName, FunctionalTester::PASSWORD);
            $em->clear();
            $former = $em->find(UserEntity::class, $secondId);
            $I->assertNotNull($former);
            // the role side owns the relation: clearing only the collection of the user would save nothing
            $adminRole = $em->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
            $I->assertNotNull($adminRole);
            $former->removeRoleEntity($adminRole);
            $em->flush();

            $this->deleteInTheList($I, $uuid);

            $I->seePageIsOk('delete the last administrator');
            $I->seeInSource('Poslední aktivní správce musí zůstat aktivní a mít roli Admin.');
            $I->assertNotNull($this->userOf($I, $id), 'The last administrator was deleted.');
            $I->assertFileExists($this->thumbnail($name));
            $I->assertFileExists($this->original($name));
        } finally {
            // the account of all tests gets back without an avatar, as the fixtures made it
            $I->resetCookie('PHPSESSID');
            $I->loginAs(FunctionalTester::ROLE_ADMIN);
            $I->amOnPage('/web.user.edit/');
            $I->submitForm(Locator::find('form', ['id' => 'frm-avatarDeleteForm']), [], 'delete');
        }
    }

    private function uploadAvatar(FunctionalTester $I, int $userId) : string
    {
        $I->amOnPage('/web.user.edit/');
        $I->attachFile(Locator::find('input', ['name' => 'avatar']), 'attachments/pixel.png');
        $I->submitForm(Locator::find('form', ['id' => 'frm-avatarForm']), [], 'send');
        $I->seePageIsOk('upload');

        $avatar = $this->userOf($I, $userId)?->avatar;
        $I->assertNotNull($avatar);
        $name = basename($avatar);
        $this->names[] = $name;
        $I->assertFileExists($this->thumbnail($name));

        return $name;
    }

    private function deleteInTheList(FunctionalTester $I, string $uuid) : void
    {
        $I->amOnPage(
            '/admin.user.list/?' . http_build_query(
                [
                    'grid-__id' => $uuid,
                    'grid-__key' => 'delete',
                    'do' => 'grid-actionCallback',
                ],
            ),
        );
    }

    private function userOf(FunctionalTester $I, int $id) : ?UserEntity
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $em->clear();

        return $em->find(UserEntity::class, $id);
    }

    private function thumbnail(string $name) : string
    {
        return codecept_root_dir('temp/web-test/images/cache/avatars/_avatar48/' . $name);
    }

    private function original(string $name) : string
    {
        return codecept_root_dir('temp/web-test/images/media/avatars/' . $name);
    }
}
