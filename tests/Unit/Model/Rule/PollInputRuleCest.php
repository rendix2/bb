<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\PollInputProblem;
use App\Model\Rule\PollInputRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

class PollInputRuleCest
{
    public function theAnswersAreTrimmedAndTheEmptyOnesLeftOut(UnitTester $I) : void
    {
        $I->assertSame(['A', 'B c'], new PollInputRule()->answers([' A ', '', '   ', "B c\r\n"]));
    }

    /**
     * @param Example<int, mixed> $example
     */
    #[DataProvider('polls')]
    public function theQuestionAndTheNumberOfAnswersAreChecked(UnitTester $I, Example $example) : void
    {
        [$question, $count, $expected] = [$example[0], $example[1], $example[2]];
        assert(is_string($question) && is_int($count));

        $I->assertSame($expected, new PollInputRule()->problemOf($question, array_fill(0, $count, 'A')));
    }

    /**
     * @return list<array{string, int, PollInputProblem|null}>
     */
    protected function polls() : array
    {
        return [
            ['Q?', 2, null],
            ['Q?', 20, null],
            [str_repeat('ř', 1024), 2, null],
            ['', 2, PollInputProblem::Question],
            [str_repeat('ř', 1025), 2, PollInputProblem::Question],
            ['', 0, PollInputProblem::Question],
            ['Q?', 1, PollInputProblem::Answers],
            ['Q?', 21, PollInputProblem::Answers],
        ];
    }
}
