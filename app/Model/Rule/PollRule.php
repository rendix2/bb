<?php declare(strict_types=1);

namespace App\Model\Rule;

use DateTimeImmutable;

/**
 * Who may add a poll to a topic and until when a poll takes votes. No collaborators, the facts and the instant come in.
 */
class PollRule
{
    /**
     * The author of an unlocked topic, or a moderator of it.
     *
     * @param callable(): bool $mayModerate asked only when the author rule does not allow it (it is a query)
     */
    public function mayAdd(bool $isAuthor, bool $isLocked, callable $mayModerate) : bool
    {
        return ($isAuthor && !$isLocked) || $mayModerate();
    }

    /**
     * A poll without an end is always open; at the instant of its end it is closed already.
     */
    public function isOpen(?DateTimeImmutable $endsAt, DateTimeImmutable $now) : bool
    {
        return $endsAt === null || $endsAt > $now;
    }
}
