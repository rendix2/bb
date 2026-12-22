<?php declare(strict_types=1);

namespace App\UI\Forum\Topic\Reply;

use Nette\Http\FileUpload;

/**
 * Values of the reply form (title is optional).
 */
final class ReplyValues
{
    public string $title;

    public string $text;

    /** @var list<FileUpload> */
    public array $attachments;
}
