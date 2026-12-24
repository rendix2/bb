<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\BanEntity;
use App\Model\Enum\BanScope;
use App\Model\Rule\BanInputRule;
use App\Model\Rule\LastAdministratorRule;
use App\Model\Service\AdminException;
use App\Model\Service\BanAdminService;
use App\Model\Service\BanService;
use DateTimeImmutable;
use Tests\Support\Clock\FixedClock;
use Tests\Support\IntegrationTester;

/**
 * The administration of bans on a fixed PSR-20 clock: when a ban stops counting, which expiry is in the past and when a ban was changed.
 */
class ClockDrivenAdminCest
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

    public function aBanCountsUntilItsExpiryOnTheClock(IntegrationTester $I) : void
    {
        $admin = $I->createUser('clockbanadmin', role: 'Admin');
        $user = $I->createUser('clockbanned', role: 'Normal');
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00'));
        $em = $I->grabService(EntityManagerDecorator::class);
        $bans = new BanAdminService($em, new BanService($em, $clock, new LastAdministratorRule()), new BanInputRule(), $clock, new LastAdministratorRule());

        $I->expectThrowable(
            AdminException::class,
            static fn () => $bans->saveBan(null, $user->username, null, null, BanScope::Web, 'clock', new DateTimeImmutable('2030-01-01 11:59:59'), $admin),
        );

        $ban = $bans->saveBan(null, $user->username, null, null, BanScope::Web, 'clock', new DateTimeImmutable('2030-01-02 12:00:00'), $admin);
        $clock->moveTo(new DateTimeImmutable('2030-01-02 11:59:59'));
        $I->assertInstanceOf(BanEntity::class, new BanService($em, $clock, new LastAdministratorRule())->find($user, null, null, BanScope::Web));

        $bans->saveBan($ban, $user->username, null, null, BanScope::Web, 'clock', new DateTimeImmutable('2030-01-02 12:00:00'), $admin);
        $I->assertEquals(new DateTimeImmutable('2030-01-02 11:59:59'), $ban->updatedAt);

        $clock->moveTo(new DateTimeImmutable('2030-01-02 12:00:00'));
        $I->assertNull(new BanService($em, $clock, new LastAdministratorRule())->find($user, null, null, BanScope::Web));
    }
}
