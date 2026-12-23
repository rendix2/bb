<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * Why an upload cannot be attached to a post (`Model\Rule\AttachmentRule`).
 */
enum AttachmentProblem
{
    case Upload;
    case Size;
    case Type;
}
