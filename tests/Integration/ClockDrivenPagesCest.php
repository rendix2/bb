<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\BanEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Enum\BanScope;
use App\Model\Enum\FormAttemptType;
use App\Model\Rule\IpAddressRule;
use App\Model\Rule\PasswordRequestAttemptRule;
use App\UI\Web\User\ForgetPassword\Request\UserPasswordRequestAttemptCheckService;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Tests\Support\Clock\FixedClock;
use Tests\Support\IntegrationTester;

/**
 * The pages on a fixed PSR-20 clock: the service behind ClockInterface is swapped in the container of the test.
 */
class ClockDrivenPagesCest
{
    public function thePageOfTheBanIsThereUntilItsExpiryOnTheClock(IntegrationTester $I) : void
    {
        $user = $I->createUser('clockpage');
        $ban = new BanEntity(new DateTimeImmutable());
        $ban->user = $user;
        $ban->email = null;
        $ban->ipAddress = null;
        $ban->scope = BanScope::Login;
        $ban->reason = 'clock';
        $ban->expiresAt = new DateTimeImmutable('2030-01-01 12:00:00');
        $ban->createdBy = null;
        $I->em()->persist($ban);
        $I->em()->flush();
        $I->trackCreatedEntity(BanEntity::class, $ban->id);
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 11:59:59'));
        $this->useClock($I, $clock);

        $I->amOnPage('/web.banned/' . $ban->uuid->toString());
        $I->see('clock', Locator::find('*', ['class' => 'ban-reason']));

        $clock->moveTo(new DateTimeImmutable('2030-01-01 12:00:00'));
        $I->seePageIsRefused('/web.banned/' . $ban->uuid->toString(), 404);
    }

    public function theRequestsForNewPasswordCountFifteenMinutesOfTheClock(IntegrationTester $I) : void
    {
        $email = 'clockrequest' . random_int(100000, 999999) . '@example.com';
        $rule = new PasswordRequestAttemptRule();
        $loggedAt = new DateTimeImmutable('2030-01-01 12:00:00');

        for ($i = 0; $i < 5; $i++) {
            $attempt = new UserPasswordRequestAttemptEntity(FormAttemptType::PasswordRequest, new DateTimeImmutable());
            $attempt->email = $email;
            $attempt->ipAddress = '127.0.0.1';
            $attempt->createdAt = $loggedAt;
            $I->em()->persist($attempt);
        }

        $I->em()->flush();
        $clock = new FixedClock($loggedAt);
        $service = new UserPasswordRequestAttemptCheckService(
            $I->grabService(EntityManagerDecorator::class),
            new IpAddressRule(),
            $rule,
            $clock,
        );

        $I->assertTrue($service->isEmailBlocked(FormAttemptType::PasswordRequest, $email));
        $clock->moveTo($loggedAt->modify('+1 day'));
        $I->assertFalse($service->isEmailBlocked(FormAttemptType::PasswordRequest, $email));

        foreach ($I->em()->getRepository(UserPasswordRequestAttemptEntity::class)->findBy(['email' => $email]) as $attempt) {
            $I->trackCreatedEntity(UserPasswordRequestAttemptEntity::class, $attempt->id);
        }
    }

    private function useClock(IntegrationTester $I, ClockInterface $clock) : void
    {
        $container = $I->getContainer();

        foreach ($container->findByType(ClockInterface::class) as $name) {
            $container->removeService($name);
            $container->addService($name, $clock);
        }
    }
}
