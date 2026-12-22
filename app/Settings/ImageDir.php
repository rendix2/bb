<?php declare(strict_types=1);

namespace App\Settings;

use Nette\Utils\Finder;
use SplFileInfo;

/**
 * Description of ImageDir
 *
 * @author rendix2
 * @package App\Settings
 */
abstract class ImageDir
{
    public const DIR = 'dir';

    public const RELATIVE_DIR = 'relativeDir';

    public const MAX_HEIGHT = 'maxHeight';

    public const MAX_WIDTH = 'maxWidth';

    public const MAX_FILE_SIZE = 'maxFileSize';

    public const ENABLED_EXTENSIONS = 'enabledExtension';

    /** @var array<string, mixed> */
    private array $dir;

    /**
     * @param array<string, mixed> $dir
     */
    public function __construct(array $dir)
    {
        $this->dir = $dir;

        /*
        if (!file_exists($this->dir[self::DIR]) && !is_dir($this->dir[self::DIR])) {
            mkdir($this->dir[self::DIR]);
        }
        */
    }

    public function getDir() : string
    {
        return $this->dir[self::DIR];
    }

    public function getTemplateDir() : string
    {
        return $this->dir[self::RELATIVE_DIR];
    }

    public function getMaxHeight() : int
    {
        return $this->dir[self::MAX_HEIGHT];
    }

    public function getMaxWidth() : int
    {
        return $this->dir[self::MAX_WIDTH];
    }

    public function getMaxFileSize() : int
    {
        return $this->dir[self::MAX_FILE_SIZE];
    }

    /**
     * @return list<string>
     */
    public function getEnabledExtensions() : array
    {
        return $this->dir[self::ENABLED_EXTENSIONS];
    }

    public function getSplDir() : SplFileInfo
    {
        return new SplFileInfo($this->getDir());
    }

    public function getDirSize() : int
    {
        $size = 0;
        $extensions = [];

        foreach ($this->getEnabledExtensions() as $extension) {
            $extensions[] = '*.' . $extension;
        }

        foreach (Finder::findFiles($extensions)->in($this->getDir()) as $file) {
            $size += $file->getSize();
        }

        return $size;
    }

    public function getImageCount() : int
    {
        $extensions = [];

        foreach ($this->getEnabledExtensions() as $ext) {
            $extensions[] = '*.' . $ext;
        }

        return count(Finder::findFiles($extensions)->in($this->getDir()));
    }
}
