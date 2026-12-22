<?php declare(strict_types=1);

namespace App\Core;

use Contributte\Imagist\Filesystem\FilesystemAbstract;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;
use League\Flysystem\Visibility;

/**
 * The filesystem of contributte/imagist (config/ext/imagist.neon): its LocalFilesystem is final and keeps the default of flysystem,
 * which makes directories "private" (0700), so only the web server could read the images. Here they are 0755.
 *
 * @package App\Core
 */
class ImageFilesystem extends FilesystemAbstract
{
    public function __construct(string $root)
    {
        parent::__construct(
            new LocalFilesystemAdapter($root, new PortableVisibilityConverter(defaultForDirectories: Visibility::PUBLIC))
        );
    }
}
