<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Service\TopicPaginationService;
use App\Settings\TopicsSetting;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * The page of a post: posts oldest first, never less than one per page.
 *
 * Target: app/Model/Service/TopicPaginationService.php
 * Missed because: no test had a topic longer than one page
 * Found: 2026-12-25 by `make infection`
 */
class TopicPaginationServiceCest
{
    public function everyPageHoldsTheSetCountOfPostsAndAtLeastOne(MutationTester $I) : void
    {
        $author = $I->createUser('mutpage', role: 'Normal');
        $topic = $this->topic($I, $author);
        $posts = [$this->post($I, $topic, $author), $this->post($I, $topic, $author), $this->post($I, $topic, $author)];

        // items per page => [posts on a page, the page of each of the three posts]
        $cases = [
            0 => [1, [1, 2, 3]],
            1 => [1, [1, 2, 3]],
            2 => [2, [1, 1, 2]],
        ];

        foreach ($cases as $itemsPerPage => [$perPage, $pages]) {
            $setting = new TopicsSetting(['pagination' => ['itemsPerPage' => $itemsPerPage]]);
            $service = new TopicPaginationService($I->grabService(EntityManagerDecorator::class), $setting);

            $I->assertSame($perPage, $service->postsPerPage());
            $I->assertSame($pages, [$service->pageOf($posts[0]), $service->pageOf($posts[1]), $service->pageOf($posts[2])]);
        }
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
