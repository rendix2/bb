<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Service\UserListService;
use DateTimeImmutable;
use Nette\Utils\Random;
use Tests\Support\MutationTester;

/**
 * The list of users is filtered by any part of the name and sorted by the name, the registration or the number of posts.
 *
 * Target: app/Model/Service/UserListService.php
 * Missed because: no test compared the order of the sorts
 * Found: 2026-12-24 by `make infection`
 */
class UserListServiceCest
{
    public function everySortHasItsOwnOrder(MutationTester $I) : void
    {
        $service = $I->grabService(UserListService::class);
        $marker = Random::generate(10, 'a-z');
        $users = [];

        foreach ([
            // created out of the order of the names: the order of the ids must not pass for it
            'b' => '-3 days',
            'a' => '-1 day',
            'c' => '-2 days',
        ] as $letter => $registered) {
            $user = $I->createUser('mutlist');
            $user->username = 'x' . $marker . '-' . $letter;
            $user->createdAt = new DateTimeImmutable($registered);
            $users[$letter] = $user;
        }

        $topic = $this->topic($I, $users['a']);
        $this->post($I, $topic, $users['a']);
        $this->post($I, $topic, $users['b']);
        $this->post($I, $topic, $users['b']);

        $orders = [
            UserListService::SortUsername => ['a', 'b', 'c'],
            UserListService::SortRegistered => ['b', 'c', 'a'],
            UserListService::SortPosts => ['c', 'a', 'b'],
        ];

        foreach ($orders as $sort => $order) {
            $page = $service->page(null, $marker . '-', $sort, false, 0, 10);
            $names = array_map(static fn (array $item) : string => $item['user']->username, $page['items']);

            $I->assertSame(array_map(static fn (string $letter) : string => 'x' . $marker . '-' . $letter, $order), $names, $sort);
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
