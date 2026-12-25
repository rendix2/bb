<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Facade\PasswordResetFacade;
use App\Model\Service\PasswordResetException;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * A reset link belongs to one user; using it remembers the password and ends the "stay logged in" of that user only.
 *
 * Target: app/Model/Facade/PasswordResetFacade.php
 * Missed because: one user only was in the tests, only the new password was asserted and no stored secret was empty
 * Found: 2026-12-23 by `make infection`
 */
class PasswordResetFacadeCest
{
    private const string KEY = 'mutation-secret';

    public function theLinkOfOneUserIsNotTheLinkOfAnother(MutationTester $I) : void
    {
        $owner = $I->createUser('mutreset');
        $other = $I->createUser('mutreset');
        $this->request($I, $owner);

        $I->expectThrowable(
            PasswordResetException::class,
            static fn () => $I->grabService(PasswordResetFacade::class)->requestOfLink((string) $other->id, self::KEY),
        );
    }

    public function anEmptySecretIsNoLink(MutationTester $I) : void
    {
        $user = $I->createUser('mutreset');
        $this->request($I, $user, '');

        $I->expectThrowable(
            PasswordResetException::class,
            static fn () => $I->grabService(PasswordResetFacade::class)->requestOfLink((string) $user->id, ''),
        );
    }

    public function theResetRemembersThePasswordAndEndsTheAutoLoginsOfTheUserOnly(MutationTester $I) : void
    {
        $user = $I->createUser('mutreset');
        $other = $I->createUser('mutreset');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $tokens->issue($user, '127.0.0.1', null, null);
        $tokens->issue($other, '127.0.0.1', null, null);
        $this->request($I, $user);

        $I->grabService(PasswordResetFacade::class)->reset((string) $user->id, self::KEY, 'New-Password-1234!');

        $I->em()->clear();
        $autoLogins = $I->em()->getRepository(UserAutoLoginEntity::class);
        $I->assertSame(0, $autoLogins->count(['user' => $user->id]));
        $I->assertSame(1, $autoLogins->count(['user' => $other->id]), 'The "stay logged in" of another user ended.');
        $I->assertSame(1, $I->em()->getRepository(UserPasswordEntity::class)->count(['user' => $user->id]));
    }

    private function request(MutationTester $I, UserEntity $user, string $key = self::KEY) : void
    {
        $request = new UserPasswordRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', $key);
        $request->validUntil = new DateTimeImmutable('+1 day');
        $I->em()->persist($request);
        $I->em()->flush();
    }
}
