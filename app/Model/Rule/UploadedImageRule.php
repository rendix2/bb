<?php declare(strict_types=1);

namespace App\Model\Rule;

use Nette\Utils\ImageType;

/**
 * Which uploaded image is taken (avatars, images of ranks). No collaborators, the detected type, the dimensions and the bytes come in.
 */
class UploadedImageRule
{
    private const array TYPES = [ImageType::JPEG, ImageType::PNG, ImageType::GIF, ImageType::WEBP];

    /**
     * @param int|null $type ImageType detected from the content, null = not an image
     */
    public function isAllowedType(?int $type) : bool
    {
        return $type !== null && in_array($type, self::TYPES, true);
    }

    public function isTooBig(int $width, int $height, int $maxWidth, int $maxHeight) : bool
    {
        return $width > $maxWidth || $height > $maxHeight;
    }

    /**
     * More than one image in the GIF (its blocks are walked; GD would quietly take the first frame only).
     */
    public function isAnimatedGif(string $content) : bool
    {
        $length = strlen($content);

        if ($length < 13) {
            return false;
        }

        $packed = ord($content[10]);
        // the header (6), the logical screen descriptor (7) and the global color table
        $position = 13 + (($packed & 0x80) !== 0 ? 3 * (2 << ($packed & 0x07)) : 0);
        $frames = 0;

        while ($position < $length) {
            $block = ord($content[$position]);

            if ($block === 0x2C) {
                if (++$frames > 1) {
                    return true;
                }

                if ($position + 10 > $length) {
                    return false;
                }

                $packed = ord($content[$position + 9]);
                // the image descriptor (10), the local color table and the LZW minimum code size (1)
                $position += 10 + (($packed & 0x80) !== 0 ? 3 * (2 << ($packed & 0x07)) : 0) + 1;
            } elseif ($block === 0x21) {
                // an extension: the introducer and the label
                $position += 2;
            } else {
                // the trailer (0x3B) or garbage
                return false;
            }

            // the data sub-blocks up to the terminator
            while ($position < $length && ($size = ord($content[$position])) !== 0) {
                $position += $size + 1;
            }

            $position++;
        }

        return false;
    }
}
