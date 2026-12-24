<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Entity\PrivateMessageThreadEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\PrivateMessageRecipientProblem;
use Nette\Utils\Strings;

/**
 * Who may take part in a thread of private messages and what its subject may be. No collaborators, the accounts and counts come in.
 * The text of a message is MessageTextRule, the flood FloodRule.
 */
class PrivateMessageRule
{
    /** the author included */
    public const int MAX_PARTICIPANTS = 20;

    /** the length of the column `subject` */
    public const int SUBJECT_MAX_LENGTH = 1024;

    /**
     * Usernames written by the user ("a, b" or one per line) as a list without empty items.
     *
     * @return list<string>
     */
    public function parseUsernames(string $usernames) : array
    {
        return array_values(
            array_filter(
                array_map(static fn (string $username) : string => Strings::trim($username), Strings::split($usernames, '~[,;\n]~')),
                static fn (string $username) : bool => $username !== '',
            ),
        );
    }

    /**
     * @param string $subject trimmed
     */
    public function isSubjectValid(string $subject) : bool
    {
        return $subject !== '' && Strings::length($subject) <= self::SUBJECT_MAX_LENGTH;
    }

    public function problemOfRecipient(?UserEntity $recipient, UserEntity $author) : ?PrivateMessageRecipientProblem
    {
        if ($recipient === null || !$recipient->isActive) {
            return PrivateMessageRecipientProblem::Unknown;
        }

        return $recipient->id === $author->id ? PrivateMessageRecipientProblem::Self : null;
    }

    public function isTooMany(int $participants) : bool
    {
        return $participants > self::MAX_PARTICIPANTS;
    }

    /**
     * Only the founder adds participants.
     */
    public function isFounder(PrivateMessageThreadEntity $thread, UserEntity $user) : bool
    {
        return $thread->user?->id === $user->id;
    }

    /**
     * @param list<int> $participantIds those who take part now
     * @param list<UserEntity> $recipients those to be added
     * @return UserEntity|null the first of the recipients who already takes part
     */
    public function alreadyParticipating(array $participantIds, array $recipients) : ?UserEntity
    {
        foreach ($recipients as $recipient) {
            if (in_array($recipient->id, $participantIds, true)) {
                return $recipient;
            }
        }

        return null;
    }

    /**
     * A message of the application in the name of the author is not sent to himself nor to an inactive account.
     */
    public function isAutomaticMessageSent(UserEntity $author, UserEntity $recipient) : bool
    {
        return $recipient->id !== $author->id && $recipient->isActive;
    }
}
