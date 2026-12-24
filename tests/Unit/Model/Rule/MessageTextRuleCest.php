<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\MessageTextProblem;
use App\Model\Rule\MessageTextRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

class MessageTextRuleCest
{
    public function theTextIsTrimmedAndHasUnixNewLines(UnitTester $I) : void
    {
        $I->assertSame("a\nb\nc", new MessageTextRule()->normalize("  \r\na\r\nb\rc\n  "));
    }

    /**
     * @param Example<int, mixed> $example
     */
    #[DataProvider('lengths')]
    public function theLengthIsCheckedAgainstTheLimits(UnitTester $I, Example $example) : void
    {
        [$text, $min, $max, $expected] = [$example[0], $example[1], $example[2], $example[3]];
        assert(is_string($text) && ($min === null || is_int($min)) && ($max === null || is_int($max)));

        $I->assertSame($expected, new MessageTextRule()->problemOf($text, $min, $max));
    }

    /**
     * @return list<array{string, int|null, int|null, MessageTextProblem|null}>
     */
    protected function lengths() : array
    {
        return [
            ['', null, null, MessageTextProblem::TooShort],
            ['', 0, 10, MessageTextProblem::TooShort],
            ['a', null, null, null],
            ['řřř', 4, null, MessageTextProblem::TooShort],
            ['řřřř', 4, null, null],
            ['řřřř', null, 4, null],
            ['řřřřř', null, 4, MessageTextProblem::TooLong],
        ];
    }
}
