<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Service\PostWriteException;
use App\Model\Service\ThankService;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * Nobody thanks himself, the thanks of one user do not use up those of another, and every post and topic counts its own.
 *
 * Target: app/Model/Service/ThankService.php
 * Missed because: one user thanked for one post of one topic in the tests
 * Found: 2026-12-24 by `make infection`
 */
class ThankServiceCest
{
    public function everyUserAndEveryPostHasThanksOfItsOwn(MutationTester $I) : void
    {
        $service = $I->grabService(ThankService::class);
        $author = $I->createUser('mutthank', role: 'Normal');
        $one = $I->createUser('mutthank', role: 'Normal');
        $two = $I->createUser('mutthank', role: 'Normal');
        $topic = $this->topic($I, $author);
        $thanked = $this->post($I, $topic, $author);
        $other = $this->post($I, $topic, $author);
        $elsewhere = $this->topic($I, $author);

        try {
            $service->thankTopic($author, $topic, '127.0.0.1');
            $I->fail('The author thanked himself.');
        } catch (PostWriteException $exception) {
            $I->assertSame(ThankService::ERROR_OWN, $exception->getMessage());
        }

        $service->thankTopic($one, $topic, '127.0.0.1');
        $service->thankPost($one, $thanked, '127.0.0.1');
        $service->thankPost($two, $thanked, '127.0.0.1');

        $I->assertFalse($service->hasThankedTopic($two, $topic));
        $I->assertSame(1, $service->topicThankCount($topic));
        $I->assertSame(0, $service->topicThankCount($elsewhere));
        $I->assertSame(
            [
                'counts' => [
                    $thanked->id => 2,
                    $other->id => 0,
                ],
                'thankedByUser' => [$thanked->id => true],
            ],
            $service->postThanks([$thanked, $other], $one),
        );
        $I->assertSame(
            [
                'counts' => [],
                'thankedByUser' => [],
            ],
            $service->postThanks([], $one),
        );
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
