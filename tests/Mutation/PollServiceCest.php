<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Service\PollService;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * A vote of one user does not use up the vote of another, the results count every answer, a guest adds no poll.
 *
 * Target: app/Model/Service/PollService.php
 * Missed because: one user voted in the tests and the numbers of the results were not looked at
 * Found: 2026-12-24 by `make infection`
 */
class PollServiceCest
{
    public function everyUserHasHisOwnVoteAndTheResultsCountThem(MutationTester $I) : void
    {
        $service = $I->grabService(PollService::class);
        $author = $I->createUser('mutpoll', role: 'Normal');
        $topic = $this->topic($I, $author);
        $poll = $service->addPoll($author, $topic, 'Which one?', ['Yes', 'No', 'Never'], null);

        $I->assertCount(3, $poll->answers);
        [$yes, $no] = array_column($service->results($poll), 'answer');

        $service->vote($author, $poll, $yes->id);
        $second = $I->createUser('mutpoll', role: 'Normal');
        $I->assertTrue($service->mayVote($second, $poll));
        $service->vote($second, $poll, $yes->id);
        $service->vote($I->createUser('mutpoll', role: 'Normal'), $poll, $no->id);

        $I->assertFalse($service->mayVote($second, $poll));
        $I->assertSame([2, 1, 0], array_column($service->results($poll), 'votes'));
    }

    public function guestAddsNoPoll(MutationTester $I) : void
    {
        $topic = $this->topic($I, $I->createUser('mutpoll', role: 'Normal'));

        $I->assertFalse($I->grabService(PollService::class)->mayAddPoll(null, $topic));
    }

    private function topic(MutationTester $I, UserEntity $author) : TopicEntity
    {
        $category = new CategoryEntity(new DateTimeImmutable());
        $category->name = 'Mutation poll category';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $I->em()->persist($category);

        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = 'Mutation poll forum';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $I->em()->persist($forum);

        $topic = new TopicEntity(new DateTimeImmutable());
        $topic->name = 'Mutation poll topic';
        $topic->category = $category;
        $topic->forum = $forum;
        $topic->user = $author;
        $I->em()->persist($topic);
        $I->em()->flush();

        return $topic;
    }
}
