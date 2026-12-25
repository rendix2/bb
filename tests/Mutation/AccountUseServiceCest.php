<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Service\AccountUseService;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * Every single sign of use keeps an account from the cleanup, and the one password and e-mail of the registration are none.
 *
 * Target: app/Model/Service/AccountUseService.php
 * Missed because: only whole stories were tested, never one trait alone
 * Found: 2026-12-25 by `make infection`
 */
class AccountUseServiceCest
{
    public function eachSignAloneMakesTheAccountUsed(MutationTester $I) : void
    {
        $service = $I->grabService(AccountUseService::class);
        // somebody else with two passwords and e-mails: the counts are of the asked account only
        $other = $I->createUser('mutused');
        $this->history($I, $other, 2);

        $fresh = $I->createUser('mutused');
        $this->history($I, $fresh, 1);
        $I->assertFalse($service->isUsed($fresh));

        $traits = [
            'avatar' => static function (UserEntity $user) : void {
                $user->avatar = 'avatar/x.webp';
            },
            'signature' => static function (UserEntity $user) : void {
                $user->signature = 'x';
            },
        ];

        foreach ($traits as $name => $set) {
            $user = $I->createUser('mutused');
            $set($user);
            $I->assertTrue($service->isUsed($user), $name);
        }

        $I->assertTrue($service->isUsed($other), 'two passwords and e-mails');

        $emails = $I->createUser('mutused');
        $this->history($I, $emails, 2, false);
        $I->assertTrue($service->isUsed($emails), 'two e-mails');

        $passwords = $I->createUser('mutused');
        $this->history($I, $passwords, 2, true, false);
        $I->assertTrue($service->isUsed($passwords), 'two passwords');
    }

    private function history(MutationTester $I, UserEntity $user, int $count, bool $passwords = true, bool $emails = true) : void
    {
        for ($i = 0; $i < $count; $i++) {
            if ($passwords) {
                $password = new UserPasswordEntity(new DateTimeImmutable());
                $password->user = $user;
                $password->password = $user->password;
                $I->em()->persist($password);
            }

            if ($emails) {
                $email = new UserEmailEntity(new DateTimeImmutable());
                $email->user = $user;
                $email->email = $i . $user->email;
                $I->em()->persist($email);
            }
        }

        $I->em()->flush();
    }
}
