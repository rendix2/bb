<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Entity\ForumEntity;
use App\Model\Rule\ForumTreeRule;
use DateTimeImmutable;
use Tests\Support\UnitTester;

/**
 * ForumTreeRule: the forum itself and everything under it is its subtree, a cycle does not loop.
 */
class ForumTreeRuleCest
{
    public function theForumAndItsSubforumsAreInTheSubtree(UnitTester $I) : void
    {
        $root = $this->forum(1, null);
        $child = $this->forum(2, $root);
        $grandChild = $this->forum(3, $child);
        $other = $this->forum(4, null);
        $rule = new ForumTreeRule();

        $I->assertTrue($rule->isInSubtree($root, $root));
        $I->assertTrue($rule->isInSubtree($root, $grandChild));
        $I->assertFalse($rule->isInSubtree($child, $root));
        $I->assertFalse($rule->isInSubtree($root, $other));
    }

    public function cycleInTheDataEnds(UnitTester $I) : void
    {
        $first = $this->forum(1, null);
        $second = $this->forum(2, $first);
        $first->parent = $second;

        $I->assertFalse(new ForumTreeRule()->isInSubtree($this->forum(3, null), $second));
    }

    private function forum(int $id, ?ForumEntity $parent) : ForumEntity
    {
        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->id = $id;
        $forum->parent = $parent;

        return $forum;
    }
}
