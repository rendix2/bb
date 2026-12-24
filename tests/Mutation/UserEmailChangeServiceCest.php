<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Rule\EmailChangeRule;
use App\Model\Rule\ExpiryRule;
use App\Model\Service\EmailChangeException;
use App\Model\Service\RecordIdService;
use App\Model\Service\SystemClock;
use App\Model\Service\UserEmailChangeService;
use ArrayObject;
use Closure;
use Contributte\Mailing\IMailBuilderFactory;
use Contributte\Mailing\MailBuilder;
use DateTimeImmutable;
use Nette\DI\Container;
use Nette\Localization\Translator;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Strings;
use RuntimeException;
use Tests\Support\MutationTester;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * One request waits per account, the link of the mail confirms it, the mails say who they are about, and an address that somebody
 * else ever used cannot be taken.
 *
 * Target: app/Model/Service/UserEmailChangeService.php
 * Missed because: the tests asked once, set the secret of the link by hand and looked at the subject of the mail only
 * Found: 2026-12-24 by `make infection`
 */
class UserEmailChangeServiceCest
{
    public function theLinkOfTheLastRequestConfirmsIt(MutationTester $I) : void
    {
        $service = $I->grabService(UserEmailChangeService::class);
        $user = $I->createUser('mutmail');
        $first = 'first-' . $user->email;
        $second = 'second-' . $user->email;

        $service->request($user, $first);
        $service->request($user, $second);

        $I->assertSame(1, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]));
        $mail = $this->sentTo($I, $second);
        $I->assertStringContainsString('To: In Process <' . $second . '>', $mail);
        $subject = $I->grabService(Translator::class)->translate('web-user-changeEmail.mail.confirm.subject');
        // the header may be folded and encoded
        $I->assertStringContainsString('Subject: ' . $subject, mb_decode_mimeheader($mail));
        $I->assertStringContainsString($user->username, $mail);
        $link = Strings::match($mail, '~userId=' . $user->id . '&(?:amp;)?[a-zA-Z]+=([0-9a-f]{64})"~');
        $I->assertNotNull($link, 'The mail holds no link with a token of 64 characters.');

        $service->confirm((string) $user->id, $link[1]);

        $I->assertSame($second, $user->email);
    }

    public function theMailsSayWhoseAccountItIs(MutationTester $I) : void
    {
        $service = $I->grabService(UserEmailChangeService::class);
        $user = $I->createUser('mutmail');
        $old = $user->email;
        $new = 'who-' . $old;
        $service->request($user, $new);
        $this->waiting($I, $user, str_repeat('c', 64));
        $service->confirm((string) $user->id, str_repeat('c', 64));

        $mails = $I->em()
            ->getRepository(MailEntity::class)
            ->createQueryBuilder('_m')
            ->where('_m.emailTo IN (:to)')
            ->setParameter('to', [$old, $new])
            ->getQuery()
            ->getResult();

        $I->assertCount(3, $mails);

        foreach ($mails as $mail) {
            // in bold: the new address holds the name too
            $I->assertStringContainsString('<strong>' . $user->username . '</strong>', $mail->body, $mail->subject);
        }
    }

    public function theRequestIsStoredBeforeItsMailLeavesAndRemovedWhenItDoesNot(MutationTester $I) : void
    {
        $user = $I->createUser('mutmail');
        $requests = $I->em()->getRepository(UserEmailChangeRequestEntity::class);
        $seen = new ArrayObject();
        $service = $this->serviceWithoutMail(
            $I,
            static function () use ($requests, $user, $seen) : void {
                $seen->append($requests->count(['user' => $user->id]));
            },
        );

        $I->expectThrowable(RuntimeException::class, static fn () => $service->request($user, 'fails-' . $user->email));

        $I->assertSame([1], $seen->getArrayCopy());
        $I->assertSame(0, $requests->count(['user' => $user->id]));
    }

    public function theAddressIsChangedAlthoughTheNoticeCannotBeSent(MutationTester $I) : void
    {
        $user = $I->createUser('mutmail');
        $new = 'silent-' . $user->email;
        $request = new UserEmailChangeRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->newEmail = $new;
        $request->tokenHash = hash('sha256', str_repeat('d', 64));
        $I->em()->persist($request);
        $I->em()->flush();

        $service = $this->serviceWithoutMail(
            $I,
            static function () : void {
            },
        );
        $logger = new class implements ILogger {
            /** @var list<mixed> */
            public array $logged;

            public function __construct()
            {
                $this->logged = [];
            }

            public function log(mixed $value, string $level = self::INFO) : void
            {
                $this->logged[] = $value;
            }
        };
        $previous = Debugger::getLogger();
        Debugger::setLogger($logger);

        try {
            $service->confirm((string) $user->id, str_repeat('d', 64));
        } finally {
            Debugger::setLogger($previous);
        }

        $I->assertCount(1, $logger->logged, 'The notice that was not sent leaves no trace.');
        $I->em()->clear();

        $I->assertSame($new, $I->em()->find(UserEntity::class, $user->id)?->email);
    }

    public function anEmptyTokenIsNoLink(MutationTester $I) : void
    {
        $user = $I->createUser('mutmail');
        $request = new UserEmailChangeRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->newEmail = 'empty-' . $user->email;
        $request->tokenHash = hash('sha256', '');
        $I->em()->persist($request);
        $I->em()->flush();

        $this->seeRefused($I, $user, '');
    }

    public function anAddressSomebodyElseUsedCannotBeTaken(MutationTester $I) : void
    {
        $owner = $I->createUser('mutmail');
        $user = $I->createUser('mutmail');
        $used = 'used-' . $owner->email;
        $history = new UserEmailEntity(new DateTimeImmutable());
        $history->user = $owner;
        $history->email = $used;
        $I->em()->persist($history);
        $token = str_repeat('b', 64);
        $request = new UserEmailChangeRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->newEmail = $used;
        $request->tokenHash = hash('sha256', $token);
        $I->em()->persist($request);
        $I->em()->flush();
        $old = $user->email;

        $this->seeRefused($I, $user, $token);

        $I->assertSame($old, $user->email);
        // the link is used up
        $I->assertSame(0, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]));
    }

    /**
     * @param Closure() : void $before what is looked at when the mail is about to be made
     */
    private function serviceWithoutMail(MutationTester $I, Closure $before) : UserEmailChangeService
    {
        $factory = new class ($before) implements IMailBuilderFactory {
            public function __construct(private readonly Closure $before)
            {
            }

            public function create() : MailBuilder
            {
                ($this->before)();

                throw new RuntimeException('No mail server.');
            }
        };

        return new UserEmailChangeService(
            $I->grabService(EntityManagerDecorator::class),
            $factory,
            $I->grabService(Translator::class),
            new ExpiryRule(),
            $I->grabService(RecordIdService::class),
            $I->grabService(EmailChangeRule::class),
            new SystemClock(),
        );
    }

    private function waiting(MutationTester $I, UserEntity $user, string $token) : void
    {
        $request = $I->em()->getRepository(UserEmailChangeRequestEntity::class)->findOneBy(['user' => $user]);
        $I->assertNotNull($request);
        $request->tokenHash = hash('sha256', $token);
        $I->em()->flush();
    }

    private function seeRefused(MutationTester $I, UserEntity $user, string $token) : void
    {
        $I->expectThrowable(
            EmailChangeException::class,
            static fn () => $I->grabService(UserEmailChangeService::class)->confirm((string) $user->id, $token),
        );
    }

    /**
     * The mail as it left (the development mailer writes it to a file).
     */
    private function sentTo(MutationTester $I, string $address) : string
    {
        $directory = $I->grabService(Container::class)->getParameters()['tempDir'] . '/mails';

        foreach (Finder::findFiles('*.eml')->in($directory) as $file) {
            $mail = FileSystem::read($file->getPathname());

            if (str_contains($mail, '<' . $address . '>')) {
                return $mail;
            }
        }

        $I->fail('No mail to ' . $address);
    }
}
