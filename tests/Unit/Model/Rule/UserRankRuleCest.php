<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Entity\RankEntity;
use App\Model\Rule\UserRankRule;
use DateTimeImmutable;
use LogicException;
use Tests\Support\UnitTester;

/**
 * UserRankRule: the special rank wins, else the first rank whose minimum is reached (a minimum is reached exactly at it).
 */
class UserRankRuleCest
{
    public function theSpecialRankWinsAndTheOthersAreNotAsked(UnitTester $I) : void
    {
        $special = new RankEntity(new DateTimeImmutable());

        $rank = new UserRankRule()->rankOf($special, 1000, static fn () : array => throw new LogicException('not to be asked'));

        $I->assertSame($special, $rank);
    }

    public function theHighestReachedMinimumIsTheRank(UnitTester $I) : void
    {
        $high = new RankEntity(new DateTimeImmutable());
        $high->minPosts = 10;
        $low = new RankEntity(new DateTimeImmutable());
        $low->minPosts = 1;
        $ranks = static fn () : array => [$high, $low];
        $rule = new UserRankRule();

        $I->assertNull($rule->rankOf(null, 0, $ranks));
        $I->assertSame($low, $rule->rankOf(null, 1, $ranks));
        $I->assertSame($low, $rule->rankOf(null, 9, $ranks));
        $I->assertSame($high, $rule->rankOf(null, 10, $ranks));
    }
}
