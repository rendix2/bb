<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\AutoLoginTokenService;
use App\Core\IdentityFactory;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Rule\ExpiryRule;
use App\Settings\StartDay;
use DateTimeImmutable;
use Nette\Security\IIdentity;
use Tests\Support\Clock\FixedClock;
use Tests\Support\IntegrationTester;

/**
 * The times decided by the injected PSR-20 clock (Tests\Support\Clock\FixedClock): the "stay logged in" token, the time of the login
 * kept in the identity and the number of days the forum runs.
 */
class ClockDrivenTimesCest
{
    public function aTokenIsValidToTheSecondAndItsRotationUsesTheClock(IntegrationTester $I) : void
    {
        $user = $I->createUser('clocktoken');
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00'));
        $tokens = new AutoLoginTokenService($I->grabService(EntityManagerDecorator::class), new ExpiryRule(), $clock);
        $token = $tokens->issue($user, '127.0.0.1', null, null);
        // the entity still sets its first validity from the real time: the test puts it to the instant of the clock
        $record = $I->em()->getRepository(UserAutoLoginEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertNotNull($record);
        $record->validUntil = $clock->now();
        $I->em()->flush();
        $I->assertNotNull($tokens->find($token));

        $rotated = $tokens->rotate($record);

        $I->assertEquals(new DateTimeImmutable('2030-01-01 12:00:00'), $record->updatedAt);
        $I->assertEquals(new DateTimeImmutable('+' . UserAutoLoginEntity::LIFETIME_DAYS . ' days 2030-01-01 12:00:00'), $record->validUntil);

        // exactly at the expiry it is still valid, a second later it is deleted
        $clock->moveTo($record->validUntil);
        $I->assertNotNull($tokens->find($rotated));
        $clock->moveTo($record->validUntil->modify('+1 second'));
        $I->assertNull($tokens->find($rotated));
    }

    public function theIdentityRemembersTheTimeOfTheClock(IntegrationTester $I) : void
    {
        $user = $I->createUser('clockidentity');
        $factory = new IdentityFactory(new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00')));

        $data = $this->dataOf($factory->create($user));

        $I->assertEquals(new DateTimeImmutable('2030-01-01 12:00:00'), $data[IdentityFactory::LAST_LOGIN_TIME]);
    }

    public function theRunningDaysEndAtTheTimeOfTheClock(IntegrationTester $I) : void
    {
        $startDay = new StartDay('1.3.2018 00:00', new FixedClock(new DateTimeImmutable('2018-03-11 00:00:00')));

        $I->assertSame(10, $startDay->getRunningDays());
        $I->assertInstanceOf(StartDay::class, $I->grabService(StartDay::class));
    }

    /**
     * @return array<mixed>
     */
    private function dataOf(IIdentity $identity) : array
    {
        return $identity->getData();
    }
}
