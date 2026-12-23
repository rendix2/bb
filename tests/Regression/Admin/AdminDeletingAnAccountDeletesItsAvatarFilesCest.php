<?php declare(strict_types=1);

namespace Tests\Regression\Admin;

use App\Model\Entity\UserEntity;
use App\Model\Service\UserAvatarService;
use App\Settings\ImagesDir;
use Nette\Http\FileUpload;
use Nette\Utils\FileSystem;
use Nette\Utils\Image;
use Nette\Utils\ImageColor;
use Nette\Utils\ImageType;
use Tests\Support\RegressionTester;

/**
 * An administrator deleting an account in the list deletes the files of its avatar from the disk, and only when the account was deleted.
 *
 * Symptom: the original and the thumbnails of the avatar stayed on the disk after the account was gone (an image of a person nobody can
 * delete any more); the first version of the protection of the last administrator would have deleted the files of the account it kept.
 * Cause: the files are not rows of the database, the foreign keys do not reach them; `AccountDeletionFacade` (taken from the template)
 * knows nothing about files.
 * Fix: the grid reads the avatar BEFORE the delete and calls `UserAvatarService::removeFiles()` only after `AccountDeletionResult::Deleted`.
 * Found: 2026-12-23, moving the delete to `AccountDeletionFacade` (bb keeps the avatars on the disk, the template has none).
 * Fails without the fix: the files of the deleted account exist, or the files of the last administrator that stays are gone.
 */
class AdminDeletingAnAccountDeletesItsAvatarFilesCest
{
    public function _after(RegressionTester $I) : void
    {
        FileSystem::delete($this->imagesDir($I));
    }

    public function theFilesOfTheDeletedAccountAreGone(RegressionTester $I) : void
    {
        $user = $I->createUser('delavatar', role: 'Normal');
        $this->service($I)->change($user, $this->upload());
        $avatar = (string) $user->avatar;
        $uuid = $user->uuid->toString();
        $I->assertFileExists($this->paths($I, $avatar)[48]);

        $I->loginAsAdmin();
        $this->deleteInTheList($I, $uuid);

        foreach ($this->paths($I, $avatar) as $path) {
            $I->assertFileDoesNotExist($path);
        }
    }

    public function theFilesOfTheLastAdministratorStayWithHim(RegressionTester $I) : void
    {
        $admin = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $I->assertNotNull($admin);
        $id = $admin->id;
        $uuid = $admin->uuid->toString();
        $I->loginAsAdmin();

        // the account of all tests: whatever goes wrong here is rolled back
        $I->em()->getConnection()->beginTransaction();

        try {
            $this->service($I)->change($admin, $this->upload());
            $avatar = (string) $admin->avatar;

            $this->deleteInTheList($I, $uuid);

            $I->assertNotNull($I->reload(UserEntity::class, $id), 'The last administrator was deleted.');

            foreach ($this->paths($I, $avatar) as $path) {
                $I->assertFileExists($path);
            }
        } finally {
            $I->em()->getConnection()->rollBack();
            $I->em()->clear();
        }
    }

    private function deleteInTheList(RegressionTester $I, string $uuid) : void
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
        $I->seeResponseCodeIs(200);
    }

    private function service(RegressionTester $I) : UserAvatarService
    {
        return $I->grabService(UserAvatarService::class);
    }

    private function imagesDir(RegressionTester $I) : string
    {
        return (string) $I->grabService(ImagesDir::class)->get();
    }

    /**
     * @return array<int, string> size => path (256 the stored original)
     */
    private function paths(RegressionTester $I, string $avatar) : array
    {
        $dir = $this->imagesDir($I);
        $name = basename($avatar);

        return [
            256 => $dir . '/media/avatars/' . $name,
            128 => $dir . '/cache/avatars/_avatar128/' . $name,
            48 => $dir . '/cache/avatars/_avatar48/' . $name,
        ];
    }

    private function upload() : FileUpload
    {
        $content = Image::fromBlank(50, 50, ImageColor::rgb(200, 20, 20))->toString(ImageType::PNG);
        $tmp = (string) tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($tmp, $content);

        return new FileUpload(
            [
                'name' => 'avatar.png',
                'full_path' => 'avatar.png',
                'size' => strlen($content),
                'tmp_name' => $tmp,
                'error' => UPLOAD_ERR_OK,
            ],
        );
    }
}
