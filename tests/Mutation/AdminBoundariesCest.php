<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RankEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\AdministratorCreateFacade;
use App\Model\Service\AdminException;
use App\Model\Service\RankAdminService;
use App\Model\Service\RecordIdService;
use App\Model\Service\UserForumAdminService;
use App\Settings\Users;
use DateTimeImmutable;
use Nette\Utils\Random;
use Psr\Clock\ClockInterface;
use Tests\Support\MutationTester;

/**
 * The limits of what an administrator enters, each on both sides of the edge.
 *
 * Target: app/Model (AdministratorCreateFacade, RankAdminService, UserForumAdminService, RecordIdService)
 * Missed because: only values far from the edges were tried
 * Found: 2026-12-25 by `make infection`
 */
class AdminBoundariesCest
{
    public function theAdministratorNeedsEveryTextAndTheFreeNameAndEmail(MutationTester $I) : void
    {
        $facade = $I->grabService(AdministratorCreateFacade::class);
        $taken = $I->createUser('mutadmintaken');
        $free = 'mutadminfree' . random_int(100000, 999999);
        $email = $free . '@example.com';
        $password = 'Abcdefgh1234!x';

        $refused = [
            'no user name' => ['', $email, 'First', 'Admin'],
            'name too long' => [$free, $email, str_repeat('a', 513), 'Admin'],
            'taken user name only' => [$taken->username, $email, 'First', 'Admin'],
            'taken e-mail only' => [$free, $taken->email, 'First', 'Admin'],
        ];

        foreach ($refused as $why => [$username, $address, $name, $surname]) {
            $I->assertNotSame([], $facade->create($username, $address, $name, $surname, $password), $why);
        }

        // every reason is told, not only the first one
        $I->assertGreaterThan(1, count($facade->create($taken->username, 'not-an-address', 'First', 'Admin', 'abc')));

        $I->assertSame([], $facade->create($free, $email, str_repeat('a', 512), 'Admin', $password));
        $created = $I->em()->getRepository(UserEntity::class)->findOneByUsername($free) ?? $I->fail('Not created.');
        $I->trackCreatedEntity(UserEntity::class, $created->id);
        $I->em()->clear();
        $stored = $I->em()->find(UserEntity::class, $created->id) ?? $I->fail('Not stored.');
        $I->assertCount(1, $stored->passwords);
        $I->assertCount(1, $stored->emails);
    }

    public function anAddressAnotherAccountHadBeforeIsTakenAsInTheForms(MutationTester $I) : void
    {
        $other = $I->createUser('mutadminhistory');
        $old = new UserEmailEntity(new DateTimeImmutable());
        $old->user = $other;
        $old->email = 'old-' . $other->email;
        $other->addUserEmailEntity($old);
        $I->em()->persist($old);
        $I->em()->flush();

        $errors = $I->grabService(AdministratorCreateFacade::class)
            ->create('mutadminfreename', 'old-' . $other->email, 'First', 'Admin', MutationTester::PASSWORD);

        $I->assertSame(['The user name or the e-mail is taken.'], $errors);
    }

    public function theSignatureMayBeExactlyAsLongAsSet(MutationTester $I) : void
    {
        $user = $I->createUser('mutsignature');

        // set => the longest signature that is saved
        foreach ([
            0 => 1,
            1 => 1,
            5 => 5,
        ] as $set => $longest) {
            $service = new UserForumAdminService(
                $I->grabService(EntityManagerDecorator::class),
                new Users(['signatureMaxLength' => $set]),
                $I->grabService(ClockInterface::class),
            );
            $I->assertSame($longest, $service->signatureMaxLength());
            $service->save($user, $user->language, str_repeat('a', $longest), null);
            $I->assertSame(str_repeat('a', $longest), $user->signature);

            try {
                $service->save($user, $user->language, str_repeat('a', $longest + 1), null);
                $I->fail('A longer signature was saved.');
            } catch (AdminException $exception) {
                $I->assertSame(['maxChars' => $longest], $exception->parameters);
            }
        }
    }

    public function rankMayStartAtZeroPostsAndKeepsItsOwnMinimum(MutationTester $I) : void
    {
        $service = $I->grabService(RankAdminService::class);
        $taken = $I->em()->getRepository(RankEntity::class)->findOneBy(['minPosts' => 0]);
        $minPosts = 700000 + random_int(1, 99999);

        if ($taken === null) {
            $zero = $service->save(null, 'Zero ' . Random::generate(8), 0, null, false);
            $I->trackCreatedEntity(RankEntity::class, $zero->id);
        }

        $rank = $service->save(null, 'Mutation ' . Random::generate(8), $minPosts, null, false);
        $I->trackCreatedEntity(RankEntity::class, $rank->id);
        $I->assertSame($rank, $service->save($rank, $rank->name, $minPosts, null, false));

        $I->expectThrowable(AdminException::class, static fn () => $service->save(null, 'Second', $minPosts, null, false));
    }

    public function onlyPositiveNumberIsAnId(MutationTester $I) : void
    {
        $ids = $I->grabService(RecordIdService::class);

        $I->assertNull($ids->parse('0'));
        $I->assertSame(1, $ids->parse('1'));
    }
}
