<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\MessageTextProblem;
use Nette\Utils\Strings;

/**
 * The text a user writes (a post, a private message): how it is stored and how long it may be. No collaborators, the limits come in.
 */
class MessageTextRule
{
    /**
     * Trimmed and with unix new lines: the length is counted and the text is stored in this form.
     */
    public function normalize(string $text) : string
    {
        return Strings::trim(Strings::unixNewLines($text));
    }

    /**
     * An empty text is always too short; a limit that is null does not apply.
     *
     * @param string $text the normalized text
     */
    public function problemOf(string $text, ?int $minLength, ?int $maxLength) : ?MessageTextProblem
    {
        $length = Strings::length($text);

        if ($length === 0 || ($minLength !== null && $length < $minLength)) {
            return MessageTextProblem::TooShort;
        }

        if ($maxLength !== null && $length > $maxLength) {
            return MessageTextProblem::TooLong;
        }

        return null;
    }
}
