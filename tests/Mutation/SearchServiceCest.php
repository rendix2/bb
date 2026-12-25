<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Service\SearchService;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * The search of topics says how many there are, not only the ones of the page.
 *
 * Target: app/Model/Service/SearchService.php
 * Missed because: no test looked at the count of the topics
 * Found: 2026-12-25 by `make infection`
 */
class SearchServiceCest
{
    public function theTopicSearchCountsAllMatches(MutationTester $I) : void
    {
        $author = $I->createUser('mutsearch', role: 'Normal');
        $word = 'zyxq' . random_int(100000, 999999);

        foreach ([1, 2] as $number) {
            $topic = $this->topic($I, $author);
            $topic->name = $word . ' ' . $number;
        }

        $I->em()->flush();

        $found = $I->grabService(SearchService::class)->topics($author, $word, 0, 1);

        $I->assertSame(2, $found['count']);
        $I->assertCount(1, $found['items']);
    }

    private function topic(MutationTester $I, UserEntity $author) : TopicEntity
    {
        $category = new CategoryEntity(new DateTimeImmutable());
        $category->name = 'Mutation category';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $I->em()->persist($category);

        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = 'Mutation forum';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $I->em()->persist($forum);

        $topic = new TopicEntity(new DateTimeImmutable());
        $topic->name = 'Mutation topic';
        $topic->category = $category;
        $topic->forum = $forum;
        $topic->user = $author;
        $I->em()->persist($topic);
        $I->em()->flush();

        return $topic;
    }

    private function post(MutationTester $I, TopicEntity $topic, UserEntity $author) : PostEntity
    {
        $post = new PostEntity(new DateTimeImmutable());
        $post->user = $author;
        $post->topic = $topic;
        $post->title = null;
        $post->text = 'Mutation post';
        $post->addIpAddress = '127.0.0.1';
        $post->editIpAddress = null;
        $I->em()->persist($post);
        $I->em()->flush();

        return $post;
    }
}
