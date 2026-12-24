<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Service\EmailChangeException;
use App\Model\Service\UserEmailChangeService;
use DateTimeImmutable;
use Nette\DI\Container;
use Nette\Localization\Translator;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Strings;
use Tests\Support\MutationTester;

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
