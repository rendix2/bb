<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Rule\ForumReadableRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Tests\Support\UnitTester;

class ForumReadableRuleCest
{
    /**
     * @param Example<int, bool|null> $example
     */
    #[DataProvider('forums')]
    public function theForumNeedsItselfAndItsOwnCategoryOn(UnitTester $I, Example $example) : void
    {
        $forum = $this->forum((bool) $example[0], $example[1]);

        $I->assertSame($example[2], new ForumReadableRule()->isForumShown($forum));
    }

    /**
     * @param Example<int, bool> $example
     */
    #[DataProvider('topics')]
    public function theTopicNeedsItsForumAndItsCategoryOn(UnitTester $I, Example $example) : void
    {
        $topic = new TopicEntity(new DateTimeImmutable('2026-01-01'));
        $topic->forum = $this->forum((bool) $example[0], null);
        $topic->category = $this->category((bool) $example[1]);

        $I->assertSame($example[2], new ForumReadableRule()->isTopicShown($topic));
    }

    public function theSubforumTakesTheCategoryOfItsRootForum(UnitTester $I) : void
    {
        foreach ([true, false] as $categoryActive) {
            $middle = $this->forum(true, null);
            $middle->id = 2;
            $middle->parent = $this->forum(true, $categoryActive);
            $middle->parent->id = 1;
            $middle->parent->parent = null;
            $subforum = $this->forum(true, null);
            $subforum->id = 3;
            $subforum->parent = $middle;

            $I->assertSame($categoryActive, new ForumReadableRule()->isForumShown($subforum));
        }
    }

    public function theSwitchedOffForumOrCategoryAboveHidesTheSubforumAndItsTopics(UnitTester $I) : void
    {
        $rule = new ForumReadableRule();

        foreach (['forum', 'category'] as $off) {
            $root = $this->forum($off !== 'forum', $off !== 'category');
            $middle = $this->forum(true, null);
            $middle->parent = $root;
            $subforum = $this->forum(true, null);
            $subforum->parent = $middle;
            $topic = new TopicEntity(new DateTimeImmutable('2026-01-01'));
            $topic->forum = $subforum;
            $topic->category = $this->category(true);

            $I->assertFalse($rule->isForumShown($subforum), $off);
            $I->assertFalse($rule->isTopicShown($topic), $off);
        }
    }

    public function theCycleOfParentsEnds(UnitTester $I) : void
    {
        $first = $this->forum(true, null);
        $second = $this->forum(true, null);
        $first->parent = $second;
        $second->parent = $first;

        $I->assertTrue(new ForumReadableRule()->isForumShown($first));
    }

    /**
     * @return list<array{bool, bool|null, bool}> forum on, its category on (null = a subforum), shown
     */
    protected function forums() : array
    {
        return [[true, true, true], [true, null, true], [true, false, false], [false, true, false], [false, null, false]];
    }

    /**
     * @return list<array{bool, bool, bool}> forum on, category of the topic on, shown
     */
    protected function topics() : array
    {
        return [[true, true, true], [true, false, false], [false, true, false], [false, false, false]];
    }

    private function forum(bool $active, ?bool $categoryActive) : ForumEntity
    {
        $forum = new ForumEntity(new DateTimeImmutable('2026-01-01'));
        $forum->active = $active;
        $forum->parent = null;
        $forum->category = $categoryActive === null ? null : $this->category($categoryActive);

        return $forum;
    }

    private function category(bool $active) : CategoryEntity
    {
        $category = new CategoryEntity(new DateTimeImmutable('2026-01-01'));
        $category->active = $active;

        return $category;
    }
}
