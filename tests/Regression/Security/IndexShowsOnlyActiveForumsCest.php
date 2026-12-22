<?php declare(strict_types=1);

namespace Tests\Regression\Security;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use Tests\Support\RegressionTester;

/**
 * Symptom: the index of the forum showed a switched off forum, and its topic and post as the last ones.
 * Cause: the page listed every forum of a category and took the newest topic and post of the whole database.
 * Fix: only the forums of ForumVisibilityService (active, of an active category, the viewer may read).
 * Found: 2026-12-22, by the audit of queries without an order
 * Fails without the fix: the names of the inactive forum, of its topic and of its post are on the page.
 */
class IndexShowsOnlyActiveForumsCest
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

    public function nothingOfAnInactiveForumIsShown(RegressionTester $I) : void
    {
        $user = $I->createUser('Hidden');
        $category = new CategoryEntity();
        $category->name = 'Visibility category';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $I->em()->persist($category);

        $open = $this->forum($I, $category, 'Open forum', true);
        $this->post($I, $this->topic($I, $open, $user, 'Open topic'), $user, 'Open post');
        $closed = $this->forum($I, $category, 'Closed forum', false);
        $this->post($I, $this->topic($I, $closed, $user, 'Closed topic'), $user, 'Closed post');
        $I->em()->clear();

        $I->amOnPage('/forum.index/');

        $I->see('Open forum');
        $I->see('Open topic');
        $I->see('Open post');
        $I->dontSee('Closed forum');
        $I->dontSee('Closed topic');
        $I->dontSee('Closed post');
    }

    private function forum(RegressionTester $I, CategoryEntity $category, string $name, bool $active) : ForumEntity
    {
        $forum = new ForumEntity();
        $forum->name = $name;
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = $active;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $I->em()->persist($forum);
        $I->em()->flush();

        return $forum;
    }

    private function topic(RegressionTester $I, ForumEntity $forum, UserEntity $user, string $name) : TopicEntity
    {
        $topic = new TopicEntity();
        $topic->name = $name;
        $topic->category = $forum->category;
        $topic->forum = $forum;
        $topic->user = $user;
        $I->em()->persist($topic);
        $I->em()->flush();

        return $topic;
    }

    private function post(RegressionTester $I, TopicEntity $topic, UserEntity $user, string $title) : void
    {
        $post = new PostEntity();
        $post->topic = $topic;
        $post->user = $user;
        $post->title = $title;
        $post->text = $title . ' text';
        $post->addIpAddress = '127.0.0.1';
        $post->editIpAddress = null;
        $I->em()->persist($post);
        $I->em()->flush();
    }
}
