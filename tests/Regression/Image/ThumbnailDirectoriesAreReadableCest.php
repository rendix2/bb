<?php declare(strict_types=1);

namespace Tests\Regression\Image;

use App\Core\ImageFilesystem;
use Contributte\Imagist\PathInfo\PathInfo;
use Nette\Utils\FileSystem;
use Nette\Utils\Random;
use Tests\Support\RegressionTester;

/**
 * Symptom: the thumbnail of an uploaded avatar "did not exist" for the developer (UserAvatarCest failed, ESLint stopped on EACCES)
 * Cause: contributte/imagist made directories with the default of flysystem, "private" = 0700: only www-data could enter them
 * Fix: App\Core\ImageFilesystem (config/ext/imagist.neon) makes them 0755
 * Found: 2026-12-22
 * Fails without the fix: without the public default both tests see 0700 instead of 0755
 */
class ThumbnailDirectoriesAreReadableCest
{
    private string $root;

    private int $umask;

    public function _before(RegressionTester $I) : void
    {
        $this->root = sys_get_temp_dir() . '/bb-images-' . Random::generate(16);
        $this->umask = umask(0022);
    }

    public function _after(RegressionTester $I) : void
    {
        umask($this->umask);
        FileSystem::delete($this->root);
    }

    public function theDirectoriesOfImagesCanBeReadByOtherUsers(RegressionTester $I) : void
    {
        $filesystem = new ImageFilesystem($this->root);
        $filesystem->putWithMkdir(new PathInfo('cache', 'avatars', '_avatar48', 'a.webp'), 'image');

        $directories = ['', '/cache', '/cache/avatars', '/cache/avatars/_avatar48'];

        foreach ($directories as $directory) {
            $I->assertSame(0755, fileperms($this->root . $directory) & 0777, 'the directory "' . $directory . '"');
        }
    }

    public function aPrivateDirectoryMadeBeforeIsOpened(RegressionTester $I) : void
    {
        FileSystem::createDir($this->root . '/cache/avatars/_avatar48', 0700);

        $filesystem = new ImageFilesystem($this->root);
        $filesystem->putWithMkdir(new PathInfo('cache', 'avatars', '_avatar48', 'a.webp'), 'image');

        clearstatcache();
        $I->assertSame(0755, fileperms($this->root . '/cache/avatars/_avatar48') & 0777);
    }
}
