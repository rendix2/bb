<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\PrivateMessageEntity;
use App\Model\Entity\PrivateMessageThreadEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BanScope;
use App\Model\Rule\PrivateMessageRule;
use App\Model\Service\BanAdminService;
use App\Model\Service\BanService;
use App\Model\Service\PrivateMessageException;
use App\Model\Service\PrivateMessageService;
use Tests\Support\MutationTester;

/**
 * A ban of writing stops every write of a thread, an automatic message is unread for its recipient only, who comes back to a thread is
 * mailed about it again, and a refusal says who or how many.
 *
 * Target: app/Model/Service/PrivateMessageService.php
 * Missed because: the ban was tried on a new thread only, and the numbers and names of the refusals were not looked at
 * Found: 2026-12-24 by `make infection`
 */
class PrivateMessageServiceCest
{
    public function bannedUserNeitherRepliesNorAddsParticipants(MutationTester $I) : void
    {
        $service = $I->grabService(PrivateMessageService::class);
        $author = $I->createUser('mutpm');
        $anna = $I->createUser('mutpm');
        $bob = $I->createUser('mutpm');
        $thread = $service->createThread($author, 'Ban', [$anna->username], 'The first message');
        $this->age($I, $thread);
        $admin = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername') ?? $I->fail('No admin.');
        $I->grabService(BanAdminService::class)->saveBan(null, $author->username, null, null, BanScope::Writing, 'Mutation', null, $admin);
        $I->grabService(BanService::class)->forget();

        $banned = PrivateMessageService::ERROR_BANNED;
        $this->seeRefused($I, $banned, [], static fn () => $service->reply($author, $thread, 'Still here'));
        $this->seeRefused($I, $banned, [], static fn () => $service->addParticipants($author, $thread, [$bob->username]));
    }

    public function aNewThreadHoldsItsParticipantsAndMessage(MutationTester $I) : void
    {
        $service = $I->grabService(PrivateMessageService::class);
        $author = $I->createUser('mutpm');
        $anna = $I->createUser('mutpm');

        $written = $service->createThread($author, 'Written', [$anna->username], 'The first message');
        $automatic = $service->createAutomaticThread($author, $anna, 'Automatic', 'Handled');
        $I->assertNotNull($automatic);

        foreach ([$written, $automatic] as $thread) {
            $I->assertCount(2, $thread->participants, $thread->subject);
            $I->assertCount(1, $thread->messages, $thread->subject);
        }

        $I->assertSame(0, $service->unreadCount($author));
        $I->assertSame(2, $service->unreadCount($anna));
    }

    public function whoComesBackIsMailedAboutTheThreadAgain(MutationTester $I) : void
    {
        $service = $I->grabService(PrivateMessageService::class);
        $author = $I->createUser('mutpm');
        $anna = $I->createUser('mutpm');
        $thread = $service->createThread($author, 'Back', [$anna->username], 'The first message');
        $participant = $service->participantOf($anna, $thread);
        $I->assertNotNull($participant);
        $participant->isNotified = true;
        $I->em()->flush();
        $service->leave($anna, $thread);

        $service->addParticipants($author, $thread, [$anna->username]);

        $I->assertFalse($service->participantOf($anna, $thread)?->isNotified);
    }

    public function refusalSaysWhoOrHowMany(MutationTester $I) : void
    {
        $service = $I->grabService(PrivateMessageService::class);
        $author = $I->createUser('mutpm');
        $names = [];

        for ($i = 0; $i < PrivateMessageRule::MAX_PARTICIPANTS; $i++) {
            $names[] = $I->createUser('mutpm')->username;
        }

        $max = ['max' => PrivateMessageRule::MAX_PARTICIPANTS];
        $tooMany = PrivateMessageService::ERROR_TOO_MANY;
        $this->seeRefused($I, $tooMany, $max, static fn () => $service->createThread($author, 'Many', $names, 'Hello there'));

        $thread = $service->createThread($author, 'Full', [$names[0]], 'Hello there');
        $this->seeRefused($I, $tooMany, $max, static fn () => $service->addParticipants($author, $thread, array_slice($names, 1)));
        $this->seeRefused(
            $I,
            PrivateMessageService::ERROR_ALREADY_PARTICIPANT,
            ['username' => $names[0]],
            static fn () => $service->addParticipants($author, $thread, [$names[0]]),
        );
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function seeRefused(MutationTester $I, string $message, array $parameters, callable $write) : void
    {
        try {
            $write();
            $I->fail('Not refused: ' . $message);
        } catch (PrivateMessageException $exception) {
            $I->assertSame([$message, $parameters], [$exception->getMessage(), $exception->parameters]);
        }
    }

    /**
     * Older than the flood interval (posts.minUserTimeInterval).
     */
    private function age(MutationTester $I, PrivateMessageThreadEntity $thread) : void
    {
        $messages = $I->em()
            ->getRepository(PrivateMessageEntity::class)
            ->createQueryBuilder('_m')
            ->where('_m.thread = :thread')
            ->setParameter('thread', $thread)
            ->getQuery()
            ->getResult();

        foreach ($messages as $message) {
            $message->createdAt = $message->createdAt->modify('-1 hour');
        }

        $I->em()->flush();
    }
}
