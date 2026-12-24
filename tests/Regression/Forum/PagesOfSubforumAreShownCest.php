<?php declare(strict_types=1);

namespace Tests\Regression\Forum;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\TopicEntity;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * A subforum and its topics are shown.
 *
 * Symptom: the page of a subforum and the page of every topic in it ended with an error 500 ("Value ... is out of allowed set").
 * Cause: the "jump to a forum" select offers the forums of the categories; a subforum has none, and both pages preselected it.
 * Fix: nothing is preselected for a forum without a category.
 * Found: 2026-12-24, by a test of which pages are refused when a forum or a category is switched off.
 * Fails without the fix: both pages throw Nette\InvalidArgumentException.
 */
class PagesOfSubforumAreShownCest
{
    public function _before(RegressionTester $I) : void
    {
        $I->em()->getConnection()->beginTransaction();
    }

    public function _after(RegressionTester $I) : void
    {
        $I->em()->getConnection()->rollBack();
        $I->em()->clear();
    }

    public function thePageOfSubforumAndOfItsTopicAreThere(RegressionTester $I) : void
    {
        $now = new DateTimeImmutable('-1 day');
        $em = $I->em();
        $author = $I->createUser('Author', role: 'Normal');

        $category = new CategoryEntity($now);
        $category->name = 'Category of a subforum';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $em->persist($category);

        $forum = new ForumEntity($now);
        $forum->name = 'Parent forum';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $em->persist($forum);

        $subforum = new ForumEntity($now);
        $subforum->name = 'Subforum';
        $subforum->description = null;
        $subforum->category = null;
        $subforum->parent = $forum;
        $subforum->active = true;
        $subforum->rules = null;
        $subforum->sortOrder = 1;
        $em->persist($subforum);

        $topic = new TopicEntity($now);
        $topic->name = 'Topic of a subforum';
        $topic->category = $category;
        $topic->forum = $subforum;
        $topic->user = $author;
        $em->persist($topic);
        $em->flush();

        $I->loginAsAdmin();

        foreach (['/forum.forum.view/' . $subforum->uuid->toString(), '/forum.topic.view/' . $topic->uuid->toString()] as $url) {
            $I->amOnPage($url);
            $I->seeResponseCodeIsSuccessful();
        }
    }
}
