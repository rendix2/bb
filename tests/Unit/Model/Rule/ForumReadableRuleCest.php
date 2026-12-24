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
