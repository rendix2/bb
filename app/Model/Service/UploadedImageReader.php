<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Rule\UploadedImageRule;
use Nette\Http\FileUpload;
use Nette\Utils\Image;
use Nette\Utils\ImageException;
use Nette\Utils\ImageType;

/**
 * Reads an uploaded image safely (avatars, images of ranks): the type from the content (the magic bytes), never the name or
 * the type sent by the client; the size of the file and the dimensions are checked before decoding (a small file can declare
 * a huge bitmap); an animated GIF is refused (GD would quietly take the first frame). The error is one of the ERROR_* codes,
 * the caller turns it into its own message.
 */
class UploadedImageReader
{
    public const string ERROR_UPLOAD = 'upload';
    public const string ERROR_SIZE = 'size';
    public const string ERROR_TYPE = 'type';
    public const string ERROR_DIMENSIONS = 'dimensions';
    public const string ERROR_ANIMATED = 'animated';

    public function __construct(
        private readonly UploadedImageRule $uploadedImageRule,
    )
    {
    }

    /**
     * @throws UploadedImageException
     */
    public function read(FileUpload $upload, int $maxFileSize, int $maxWidth, int $maxHeight) : Image
    {
        if (!$upload->isOk()) {
            throw new UploadedImageException(self::ERROR_UPLOAD);
        }

        if ($upload->getSize() > $maxFileSize) {
            throw new UploadedImageException(self::ERROR_SIZE);
        }

        $path = $upload->getTemporaryFile();
        $type = Image::detectTypeFromFile($path, $width, $height);

        if (!$this->uploadedImageRule->isAllowedType($type)) {
            throw new UploadedImageException(self::ERROR_TYPE);
        }

        if ($this->uploadedImageRule->isTooBig((int) $width, (int) $height, $maxWidth, $maxHeight)) {
            throw new UploadedImageException(self::ERROR_DIMENSIONS);
        }

        $content = (string) file_get_contents($path);

        if ($type === ImageType::GIF && $this->uploadedImageRule->isAnimatedGif($content)) {
            throw new UploadedImageException(self::ERROR_ANIMATED);
        }

        try {
            return Image::fromString($content);
        } catch (ImageException $exception) {
            throw new UploadedImageException(self::ERROR_TYPE, previous: $exception);
        }
    }
}
