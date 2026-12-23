<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\AttachmentProblem;

/**
 * The limits of the attachments of a post. No collaborators, the facts of the upload and the settings come in.
 */
class AttachmentRule
{
    public function isTooMany(int $count, int $maxFiles) : bool
    {
        return $count > $maxFiles;
    }

    /**
     * @param array<string, mixed> $allowedTypes the allowed content types are the keys
     */
    public function problemOf(bool $isOk, int $size, string $contentType, int $maxSize, array $allowedTypes) : ?AttachmentProblem
    {
        if (!$isOk) {
            return AttachmentProblem::Upload;
        }

        if ($size > $maxSize) {
            return AttachmentProblem::Size;
        }

        if (!isset($allowedTypes[$contentType])) {
            return AttachmentProblem::Type;
        }

        return null;
    }
}
