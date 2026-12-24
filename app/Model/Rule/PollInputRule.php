<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\PollInputProblem;
use Nette\Utils\Strings;

/**
 * What a new poll may look like. No collaborators, the written texts come in. Who may add one and vote is PollService.
 */
class PollInputRule
{
    public const int MIN_ANSWERS = 2;

    public const int MAX_ANSWERS = 20;

    /** the length of the column `question` */
    private const int QUESTION_MAX_LENGTH = 1024;

    /**
     * The answers as they are stored: trimmed, the empty ones left out.
     *
     * @param list<string> $answers
     * @return list<string>
     */
    public function answers(array $answers) : array
    {
        return array_values(
            array_filter(
                array_map(static fn (string $answer) : string => Strings::trim($answer), $answers),
                static fn (string $answer) : bool => $answer !== '',
            ),
        );
    }

    /**
     * The question is asked about first.
     *
     * @param string $question trimmed
     * @param list<string> $answers as answers() returns them
     */
    public function problemOf(string $question, array $answers) : ?PollInputProblem
    {
        if ($question === '' || Strings::length($question) > self::QUESTION_MAX_LENGTH) {
            return PollInputProblem::Question;
        }

        if (count($answers) < self::MIN_ANSWERS || count($answers) > self::MAX_ANSWERS) {
            return PollInputProblem::Answers;
        }

        return null;
    }
}
