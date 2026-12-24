<?php declare(strict_types=1);

namespace App\Model\Rule;

use Nette\Utils\Strings;

/**
 * A name or a subject of one line: not empty and not longer than its column. No collaborators, the text and the length come in.
 */
class NameRule
{
    /**
     * @param string $name trimmed
     */
    public function isValid(string $name, int $maxLength) : bool
    {
        return $name !== '' && Strings::length($name) <= $maxLength;
    }
}
