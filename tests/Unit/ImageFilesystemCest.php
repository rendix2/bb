<?php declare(strict_types=1);

namespace Tests\Unit;

use App\Core\ImageFilesystem;
use Contributte\Imagist\PathInfo\PathInfo;
use Nette\Utils\FileSystem;
use Nette\Utils\Random;
use Tests\Support\UnitTester;

/**
 * Symptom: Functional/UserAvatarCest failed: the thumbnail of an uploaded avatar "did not exist".
 * Cause: the filesystem of contributte/imagist made directories with the default of flysystem, "private" = 0700: only the web server
 * (www-data) could enter data/images/cache/avatars/_avatar48 - not the tests of the developer, ESLint or a backup.
 * Fix: App\Core\ImageFilesystem makes them 0755.
 */
class ImageFilesystemCest
{
    private string $root;

    private int $umask;

    public function _before(UnitTester $I) : void
    {
        $this->root = sys_get_temp_dir() . '/bb-images-' . Random::generate(16);
        $this->umask = umask(0022);
    }

    public function _after(UnitTester $I) : void
    {
        umask($this->umask);
        FileSystem::delete($this->root);
    }

    public function theDirectoriesOfImagesCanBeReadByOtherUsers(UnitTester $I) : void
    {
        $filesystem = new ImageFilesystem($this->root);
        $filesystem->putWithMkdir(new PathInfo('cache', 'avatars', '_avatar48', 'a.webp'), 'image');

        $directories = ['', '/cache', '/cache/avatars', '/cache/avatars/_avatar48'];

        foreach ($directories as $directory) {
            $I->assertSame(0755, fileperms($this->root . $directory) & 0777, 'the directory "' . $directory . '"');
        }
    }

    public function aPrivateDirectoryMadeBeforeIsOpened(UnitTester $I) : void
    {
        FileSystem::createDir($this->root . '/cache/avatars/_avatar48', 0700);

        $filesystem = new ImageFilesystem($this->root);
        $filesystem->putWithMkdir(new PathInfo('cache', 'avatars', '_avatar48', 'a.webp'), 'image');

        clearstatcache();
        $I->assertSame(0755, fileperms($this->root . '/cache/avatars/_avatar48') & 0777);
    }
}
