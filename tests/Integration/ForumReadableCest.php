<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Security\ForumVisibilityService;
use App\Model\Service\TopicMoveService;
use DateTimeImmutable;
use Tests\Support\IntegrationTester;

/**
 * Which pages of a forum and of a topic are there, by what is switched off: the forum, the category. Asked as the administrator, so
 * only "switched off" refuses. A subforum has no category of its own.
 */
class ForumReadableCest
{
    private const array FORUM_PAGES = ['forum.forum.view', 'forum.forum.rules', 'forum.topic.create'];

    private const array TOPIC_PAGES = [
        'forum.topic.view',
        'forum.topic.reply',
        'forum.topic.watchers',
        'forum.topic.attachments',
        'forum.topic.delete',
        'forum.topic.poll',
        'forum.topic.thanks',
        'forum.topic.move',
    ];

    private const array POST_PAGES = ['forum.post.edit', 'forum.post.history', 'forum.post.delete', 'forum.post.report'];

    public function _before(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->beginTransaction();
    }

    public function _after(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->rollBack();
        $I->em()->clear();
    }

    public function everyPageIsThereWhenNothingIsSwitchedOff(IntegrationTester $I) : void
    {
        $author = $I->createUser('Author', role: 'Normal');
        $I->loginAsAdmin();

        foreach ([false, true] as $subforum) {
            [$forum, $topic, $reply] = $this->create($I, $author, $subforum);

            foreach ($this->urls($forum, $topic, $reply) as $url) {
                $I->amOnPage($url);
                $I->seeResponseCodeIsSuccessful();
            }
        }
    }

    public function nothingOfSwitchedOffForumIsThere(IntegrationTester $I) : void
    {
        $author = $I->createUser('Author', role: 'Normal');
        $I->loginAsAdmin();

        foreach ([false, true] as $subforum) {
            [$forum, $topic, $reply] = $this->create($I, $author, $subforum);
            $forum->active = false;
            $I->em()->flush();

            foreach ($this->urls($forum, $topic, $reply) as $url) {
                $I->seePageIsRefused($url, 404);
            }

            $this->seeUnreadable($I, $topic);
        }
    }

    public function nothingOfSwitchedOffCategoryIsThere(IntegrationTester $I) : void
    {
        $author = $I->createUser('Author', role: 'Normal');
        $I->loginAsAdmin();
        [$forum, $topic, $reply, $category] = $this->create($I, $author, false);
        $category->active = false;
        $I->em()->flush();

        foreach ($this->urls($forum, $topic, $reply) as $url) {
            $I->seePageIsRefused($url, 404);
        }

        $this->seeUnreadable($I, $topic);
    }

    public function theTopicsOfSubforumInSwitchedOffCategoryAreNotThere(IntegrationTester $I) : void
    {
        $author = $I->createUser('Author', role: 'Normal');
        $I->loginAsAdmin();
        [, $topic, $reply, $category] = $this->create($I, $author, true);
        $category->active = false;
        $I->em()->flush();

        foreach ($this->topicUrls($topic, $reply) as $url) {
            $I->seePageIsRefused($url, 404);
        }

        $this->seeUnreadable($I, $topic);
    }

    public function theForumPagesOfSubforumInSwitchedOffCategoryAreNotThere(IntegrationTester $I) : void
    {
        $author = $I->createUser('Author', role: 'Normal');
        $I->loginAsAdmin();
        [$forum, , , $category] = $this->create($I, $author, true);
        $category->active = false;
        $I->em()->flush();

        foreach (self::FORUM_PAGES as $page) {
            $I->seePageIsRefused('/' . $page . '/' . $forum->uuid->toString(), 404);
        }

        // nor among the forums of the search and of the activity of a user
        $I->assertNotContains($forum->id, $I->grabService(ForumVisibilityService::class)->visibleForumIds(null));
    }

    public function nothingOfSubforumUnderSwitchedOffForumIsThere(IntegrationTester $I) : void
    {
        $author = $I->createUser('Author', role: 'Normal');
        $I->loginAsAdmin();
        [$forum, $topic, $reply] = $this->create($I, $author, true);
        $parent = $forum->parent;
        assert($parent !== null);
        $parent->active = false;
        $I->em()->flush();

        foreach ($this->urls($forum, $topic, $reply) as $url) {
            $I->seePageIsRefused($url, 404);
        }

        $this->seeUnreadable($I, $topic);
        $I->assertNotContains($forum->id, $I->grabService(ForumVisibilityService::class)->visibleForumIds(null));
    }

    /**
     * A topic cannot be moved into a hidden subforum and a move that ended in one is not announced.
     */
    public function theMovesLeaveOutHiddenSubforums(IntegrationTester $I) : void
    {
        $author = $I->createUser('Author', role: 'Normal');
        $admin = $I->createUser('Mover', role: 'Admin');
        $moves = $I->grabService(TopicMoveService::class);
        [$from, $topic] = $this->create($I, $author, false);
        [$subforum] = $this->create($I, $author, true);

        $I->assertContains($subforum, $moves->targets($admin, $topic));
        $moves->move($admin, $topic, $subforum);
        $I->assertCount(1, $moves->recentMovesFrom($from));

        $parent = $subforum->parent;
        assert($parent !== null);
        $parent->active = false;
        $I->em()->flush();

        $I->assertSame([], $moves->recentMovesFrom($from));
        [, $other] = $this->create($I, $author, false);
        $I->assertNotContains($subforum, $moves->targets($admin, $other));
    }

    private function seeUnreadable(IntegrationTester $I, TopicEntity $topic) : void
    {
        $visibility = $I->grabService(ForumVisibilityService::class);
        $I->assertFalse($visibility->canReadTopic(null, $topic));
    }

    /**
     * @return array{ForumEntity, TopicEntity, PostEntity, CategoryEntity} the forum of the topic (the subforum), the topic, its reply
     */
    private function create(IntegrationTester $I, UserEntity $author, bool $subforum) : array
    {
        $now = new DateTimeImmutable('-1 day');
        $em = $I->em();

        $category = new CategoryEntity($now);
        $category->name = 'Readable category';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $em->persist($category);

        $forum = $this->forum($now, 'Readable forum');
        $forum->category = $category;
        $em->persist($forum);

        if ($subforum) {
            $parent = $forum;
            $forum = $this->forum($now, 'Readable subforum');
            $forum->parent = $parent;
            $em->persist($forum);
        }

        $topic = new TopicEntity($now);
        $topic->name = 'Readable topic';
        $topic->category = $category;
        $topic->forum = $forum;
        $topic->user = $author;
        $em->persist($topic);

        $posts = [];

        foreach (['The first post', 'The reply'] as $text) {
            $post = new PostEntity($now);
            $post->user = $author;
            $post->topic = $topic;
            $post->title = null;
            $post->text = $text;
            $post->addIpAddress = '127.0.0.1';
            $post->editIpAddress = null;
            $em->persist($post);
            $posts[] = $post;
        }

        $em->flush();

        return [$forum, $topic, $posts[1], $category];
    }

    private function forum(DateTimeImmutable $now, string $name) : ForumEntity
    {
        $forum = new ForumEntity($now);
        $forum->name = $name;
        $forum->description = null;
        $forum->category = null;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = 'Be nice';
        $forum->sortOrder = 1;

        return $forum;
    }

    /**
     * @return list<string>
     */
    private function urls(ForumEntity $forum, TopicEntity $topic, PostEntity $reply) : array
    {
        $urls = [];

        foreach (self::FORUM_PAGES as $page) {
            $urls[] = '/' . $page . '/' . $forum->uuid->toString();
        }

        return [...$urls, ...$this->topicUrls($topic, $reply)];
    }

    /**
     * @return list<string>
     */
    private function topicUrls(TopicEntity $topic, PostEntity $reply) : array
    {
        $urls = [];

        foreach (self::TOPIC_PAGES as $page) {
            $urls[] = '/' . $page . '/' . $topic->uuid->toString();
        }

        foreach (self::POST_PAGES as $page) {
            $urls[] = '/' . $page . '/' . $reply->uuid->toString();
        }

        return $urls;
    }
}
