<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\AttemptLock;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\GeoIpCacheEntity;
use App\Model\Entity\PollEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Rule\EmailChangeRule;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\FloodRule;
use App\Model\Rule\GeoIpRule;
use App\Model\Rule\IpAddressRule;
use App\Model\Rule\LoginAttemptRule;
use App\Model\Rule\LoginRule;
use App\Model\Rule\MessageTextRule;
use App\Model\Rule\NameRule;
use App\Model\Rule\PollInputRule;
use App\Model\Rule\PollRule;
use App\Model\Rule\PrivateMessageRule;
use App\Model\Security\ForumPermissionService;
use App\Model\Service\AttachmentService;
use App\Model\Service\BanService;
use App\Model\Service\BrowserNameService;
use App\Model\Service\EmailChangeException;
use App\Model\Service\ForumTreeService;
use App\Model\Service\GeoIpService;
use App\Model\Service\MailQueueService;
use App\Model\Service\PollService;
use App\Model\Service\PostWriteException;
use App\Model\Service\PostWriteService;
use App\Model\Service\PrivateMessageException;
use App\Model\Service\PrivateMessageNotificationService;
use App\Model\Service\PrivateMessageService;
use App\Model\Service\RecordIdService;
use App\Model\Service\TopicNotificationService;
use App\Model\Service\UserEmailChangeService;
use App\Model\Service\UserLoginAttemptCheckService;
use App\Settings\Email;
use App\Settings\PostSetting;
use Contributte\Guzzlette\ClientFactory;
use Contributte\Guzzlette\SnapshotStack;
use Contributte\Mailing\IMailBuilderFactory;
use DateTimeImmutable;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Nette\Http\IRequest;
use Nette\Localization\Translator;
use Nette\Mail\Mailer;
use Tests\Support\Clock\FixedClock;
use Tests\Support\IntegrationTester;

/**
 * The time windows of the services on a fixed PSR-20 clock: how long a poll is open, how long a looked up address is believed, which
 * sign in attempts still count, when an e-mail change link expires, how soon a user may write again and when a mail was sent.
 */
class ClockDrivenServicesCest
{
    public function _before(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->beginTransaction();
    }

    public function _after(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->rollBack();
        $I->em()->clear();
    }

    public function aPollIsOpenUntilItsEndOnTheClock(IntegrationTester $I) : void
    {
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 11:59:59'));
        $service = new PollService(
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(ForumPermissionService::class),
            new PollRule(),
            $clock,
            new PollInputRule(),
        );
        $poll = new PollEntity(new DateTimeImmutable());
        $poll->endsAt = new DateTimeImmutable('2030-01-01 12:00:00');

        $I->assertTrue($service->isOpen($poll));
        $clock->moveTo(new DateTimeImmutable('2030-01-01 12:00:01'));
        $I->assertFalse($service->isOpen($poll));
    }

    public function aLookedUpAddressIsBelievedSevenDaysOfTheClock(IntegrationTester $I) : void
    {
        $ip = '81.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254);
        $cache = new GeoIpCacheEntity(new DateTimeImmutable());
        $cache->ipAddress = $ip;
        $cache->countryCode = 'SK';
        $cache->city = 'Bratislava';
        $cache->updatedAt = new DateTimeImmutable('2030-01-01 12:00:00');
        $I->em()->persist($cache);
        $I->em()->flush();
        $mock = new MockHandler([new Response(200, [], '{"success":false}')]);
        $clientFactory = new ClientFactory(new SnapshotStack());
        $clientFactory->setHandlerStack(HandlerStack::create($mock));
        $clock = new FixedClock(new DateTimeImmutable('2030-01-08 11:59:59'));
        $service = new GeoIpService($clientFactory, $I->grabService(EntityManagerDecorator::class), $clock, new GeoIpRule());

        $I->assertSame('SK', $service->getInfo($ip)['country']);
        $I->assertSame(1, $mock->count(), 'A believed address was asked again.');

        $clock->moveTo(new DateTimeImmutable('2030-01-08 12:00:00'));
        $service->getInfo($ip);
        $I->assertSame(0, $mock->count(), 'An old address was not asked again.');
    }

    public function aSignInAttemptCountsFifteenMinutesOfTheClock(IntegrationTester $I) : void
    {
        $name = 'clockattempts' . random_int(100000, 999999);

        for ($i = 0; $i < 5; $i++) {
            $attempt = new UserLoginAttemptEntity(new DateTimeImmutable());
            $attempt->username = $name;
            $attempt->ipAddress = '127.0.0.1';
            $attempt->userAgent = null;
            $attempt->countryCode = 'Local';
            $attempt->createdAt = new DateTimeImmutable('2030-01-01 12:00:00');
            $I->em()->persist($attempt);
        }

        $I->em()->flush();
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 12:14:59'));
        $service = new UserLoginAttemptCheckService(
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(GeoIpService::class),
            $I->grabService(BrowserNameService::class),
            new LoginAttemptRule(),
            new IpAddressRule(),
            $clock,
            $I->grabService(AttemptLock::class),
            new LoginRule(),
        );

        $I->assertTrue($service->isUserNameBlocked($name));
        $clock->moveTo(new DateTimeImmutable('2030-01-01 12:15:01'));
        $I->assertFalse($service->isUserNameBlocked($name));
    }

    public function anEmailChangeLinkExpiresOnTheClock(IntegrationTester $I) : void
    {
        $user = $I->createUser('clockemail');
        $token = str_repeat('a', 64);
        $request = new UserEmailChangeRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->newEmail = 'new' . $user->email;
        $request->tokenHash = hash('sha256', $token);
        $request->validUntil = new DateTimeImmutable('2030-01-01 12:00:00');
        $I->em()->persist($request);
        $I->em()->flush();
        $service = new UserEmailChangeService(
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(IMailBuilderFactory::class),
            $I->grabService(Translator::class),
            new ExpiryRule(),
            $I->grabService(RecordIdService::class),
            $I->grabService(EmailChangeRule::class),
            new FixedClock(new DateTimeImmutable('2030-01-01 12:00:01')),
        );

        $I->expectThrowable(EmailChangeException::class, static fn () => $service->confirm((string) $user->id, $token));
    }

    public function aUserMayWriteAgainWhenTheClockSaysSo(IntegrationTester $I) : void
    {
        $user = $I->createUser('clockwriter', role: 'Normal');
        $forum = $this->createForum($I);
        $clock = new FixedClock(new DateTimeImmutable());
        $service = new PostWriteService(
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(ForumPermissionService::class),
            $I->grabService(PostSetting::class),
            $I->grabService(TopicNotificationService::class),
            $I->grabService(AttachmentService::class),
            $I->grabService(ForumTreeService::class),
            $clock,
            new MessageTextRule(),
            new FloodRule(),
            new NameRule(),
        );
        $topic = $service->createTopic($user, $forum, 'Clock topic', 'The first text', '127.0.0.1');

        $I->expectThrowable(
            PostWriteException::class,
            static fn () => $service->reply($user, $topic, 'Too soon', null, '127.0.0.1'),
        );

        $clock->moveTo(new DateTimeImmutable('+1 hour'));
        $reply = $service->reply($user, $topic, 'Later is fine', null, '127.0.0.1');
        $I->assertInstanceOf(PostEntity::class, $reply);
        $I->assertEquals($clock->now(), $reply->createdAt, 'The entity did not get the moment of the clock.');

        $service->edit($user, $reply, null, 'Edited later', '127.0.0.1');
        $I->assertEquals($clock->now(), $reply->updatedAt);
    }

    public function aPrivateMessageFloodEndsWhenTheClockSaysSo(IntegrationTester $I) : void
    {
        $author = $I->createUser('clockpm');
        $reader = $I->createUser('clockpmreader');
        $clock = new FixedClock(new DateTimeImmutable());
        $service = new PrivateMessageService(
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(PostSetting::class),
            $I->grabService(PrivateMessageNotificationService::class),
            $I->grabService(BanService::class),
            $I->grabService(IRequest::class),
            $clock,
            new MessageTextRule(),
            new FloodRule(),
            new PrivateMessageRule(),
        );
        $thread = $service->createThread($author, 'Clock', [$reader->username], 'The first message');

        $I->expectThrowable(
            PrivateMessageException::class,
            static fn () => $service->reply($author, $thread, 'Too soon'),
        );

        $clock->moveTo(new DateTimeImmutable('+1 hour'));
        $service->reply($author, $thread, 'Later is fine');
        $I->assertCount(2, $service->messagesOf($thread));
    }

    public function aSentMailIsDatedByTheClock(IntegrationTester $I) : void
    {
        $service = new MailQueueService(
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(Mailer::class),
            $I->grabService(Email::class),
            new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00')),
        );
        $mail = $service->enqueue('clock@example.com', 'Clock', '<p>Clock</p>');
        $I->em()->flush();

        $service->sendQueued(1000);

        $I->assertEquals(new DateTimeImmutable('2030-01-01 12:00:00'), $mail->sentAt);
    }

    /**
     * posts.minUserTimeInterval = 20 s, posts.minDoublePostTimeInterval = 300 s (config/common.neon): the interval counts to the second,
     * what is exactly that old does not stand in the way.
     */
    public function theIntervalsBetweenPostsEndExactly(IntegrationTester $I) : void
    {
        $user = $I->createUser('clockedge', role: 'Normal');
        $forum = $this->createForum($I);
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00'));
        $posts = new PostWriteService(
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(ForumPermissionService::class),
            $I->grabService(PostSetting::class),
            $I->grabService(TopicNotificationService::class),
            $I->grabService(AttachmentService::class),
            $I->grabService(ForumTreeService::class),
            $clock,
            new MessageTextRule(),
            new FloodRule(),
            new NameRule(),
        );
        $topic = $posts->createTopic($user, $forum, 'Edge', 'The first text', '127.0.0.1');
        $refused = static function (string $text, string $error, string $moment) use ($I, $posts, $user, $topic, $clock) : void {
            $clock->moveTo(new DateTimeImmutable($moment));

            try {
                $posts->reply($user, $topic, $text, null, '127.0.0.1');
                $I->fail('Not refused at ' . $moment);
            } catch (PostWriteException $exception) {
                $I->assertSame($error, $exception->getMessage(), $moment);
            }
        };

        $refused('Another text', PostWriteService::ERROR_FLOOD, '2030-01-01 12:00:19');
        $clock->moveTo(new DateTimeImmutable('2030-01-01 12:00:20'));
        $posts->reply($user, $topic, 'Another text', null, '127.0.0.1');

        $refused('The first text', PostWriteService::ERROR_DOUBLE_POST, '2030-01-01 12:04:59');
        $clock->moveTo(new DateTimeImmutable('2030-01-01 12:05:00'));
        $I->assertSame('The first text', $posts->reply($user, $topic, 'The first text', null, '127.0.0.1')->text);
    }

    public function thePrivateMessageIntervalEndsExactly(IntegrationTester $I) : void
    {
        $author = $I->createUser('clockpmedge');
        $reader = $I->createUser('clockpmedgereader');
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00'));
        $messages = new PrivateMessageService(
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(PostSetting::class),
            $I->grabService(PrivateMessageNotificationService::class),
            $I->grabService(BanService::class),
            $I->grabService(IRequest::class),
            $clock,
            new MessageTextRule(),
            new FloodRule(),
            new PrivateMessageRule(),
        );
        $thread = $messages->createThread($author, 'Edge', [$reader->username], 'The first message');
        $clock->moveTo(new DateTimeImmutable('2030-01-01 12:00:19'));
        $I->expectThrowable(PrivateMessageException::class, static fn () => $messages->reply($author, $thread, 'Too soon'));
        $clock->moveTo(new DateTimeImmutable('2030-01-01 12:00:20'));
        $messages->reply($author, $thread, 'In time');
        $I->assertCount(2, $messages->messagesOf($thread));
    }

    private function createForum(IntegrationTester $I) : ForumEntity
    {
        $category = new CategoryEntity(new DateTimeImmutable());
        $category->name = 'Clock category';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $I->em()->persist($category);

        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = 'Clock forum';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $I->em()->persist($forum);
        $I->em()->flush();

        return $forum;
    }
}
