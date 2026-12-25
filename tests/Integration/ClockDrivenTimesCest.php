<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\AutoLoginTokenService;
use App\Core\DefaultLanguageService;
use App\Core\IdentityFactory;
use App\Database\EntityManagerDecorator;
use App\Forms\Mapper\UserFormMapper;
use App\Model\Entity\MailEntity;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\ActivationResult;
use App\Model\Facade\AdminUserRoleRemoveFacade;
use App\Model\Facade\PasswordResetFacade;
use App\Model\Facade\UserFacade;
use App\Model\Rule\AutoLoginTokenRule;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\LinkStateRule;
use App\Model\Rule\PasswordHashRule;
use App\Model\Rule\ResendActivationRule;
use App\Model\Service\AccountUseService;
use App\Model\Service\CurrentPasswordCheckService;
use App\Model\Service\LastAdministratorService;
use App\Model\Service\LinkTokenService;
use App\Model\Service\PasswordResetException;
use App\Model\Service\RecordIdService;
use App\Settings\StartDay;
use App\UI\Admin\User\Edit\EditUserValues;
use App\UI\Web\User\Registration\RegistrationValues;
use Contributte\Mailing\IMailBuilderFactory;
use DateTimeImmutable;
use Nette\Localization\Translator;
use Nette\Security\IIdentity;
use Nette\Security\Passwords;
use Nette\Utils\Random;
use Psr\Clock\ClockInterface;
use Tests\Support\Clock\FixedClock;
use Tests\Support\IntegrationTester;
use Tracy\ILogger;

/**
 * The times decided by the injected PSR-20 clock (Tests\Support\Clock\FixedClock): the "stay logged in" token, the time of the login
 * kept in the identity, the number of days the forum runs and what the facades write and let expire.
 */
class ClockDrivenTimesCest
{
    public function aTokenIsValidToTheSecondAndItsRotationUsesTheClock(IntegrationTester $I) : void
    {
        $user = $I->createUser('clocktoken');
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00'));
        $tokens = new AutoLoginTokenService(
            $I->grabService(EntityManagerDecorator::class),
            new ExpiryRule(),
            $clock,
            new AutoLoginTokenRule(),
            $I->grabService(ILogger::class),
        );
        $token = $tokens->issue($user, '127.0.0.1', null, null);
        $record = $I->em()->getRepository(UserAutoLoginEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertNotNull($record);
        $I->assertEquals(new DateTimeImmutable('+' . UserAutoLoginEntity::LIFETIME_DAYS . ' days 2030-01-01 12:00:00'), $record->validUntil);
        $record->validUntil = $clock->now();
        $I->em()->flush();
        $I->assertNotNull($tokens->find($token));

        $rotated = $tokens->rotate($record, $token);
        $I->assertNotNull($rotated);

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

    public function aResetLinkIsValidToTheSecondAndTheResetIsDatedByTheClock(IntegrationTester $I) : void
    {
        $user = $I->createUser('clockreset');
        $this->resetRequest($I, $user);
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00'));
        $facade = new PasswordResetFacade(
            $I->grabService(LinkTokenService::class),
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(Passwords::class),
            new ExpiryRule(),
            new LinkStateRule(),
            $I->grabService(PasswordHashRule::class),
            $I->grabService(RecordIdService::class),
            $clock,
        );

        $facade->reset((string) $user->id, 'clock-secret', 'New-Password-1234!');

        $I->assertEquals(new DateTimeImmutable('2030-01-01 12:00:00'), $user->updatedAt);

        $this->resetRequest($I, $user);
        $clock->moveTo(new DateTimeImmutable('2030-01-01 12:00:01'));
        $I->expectThrowable(
            PasswordResetException::class,
            static fn () => $facade->requestOfLink((string) $user->id, 'clock-secret'),
        );
    }

    public function theRegistrationTheActivationAndTheAdministratorAreDatedByTheClock(IntegrationTester $I) : void
    {
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00'));
        $facade = $this->userFacade($I, $clock);
        $values = new RegistrationValues();
        $values->name = 'Clock';
        $values->surname = 'Registered';
        $values->username = 'clockreg' . Random::generate(6, '0-9');
        $values->email = $values->username . '@example.com';
        $values->password = 'New-Password-1234!';
        $values->homepage = '';

        $facade->register($values);

        $user = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => $values->username]);
        $I->assertNotNull($user);
        $I->trackCreatedEntity(UserEntity::class, $user->id);
        $mail = $I->em()->getRepository(MailEntity::class)->findOneBy(['emailTo' => $values->email]);
        $I->assertNotNull($mail);
        $I->trackCreatedEntity(MailEntity::class, $mail->id);
        $I->assertEquals(new DateTimeImmutable('2030-01-01 12:00:00'), $mail->sentAt);

        $activation = $I->em()->getRepository(UserActivationEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertNotNull($activation);
        $activation->validUntil = new DateTimeImmutable('2030-01-02 12:00:00');
        $key = 'clock-activation-' . $user->username;
        $activation->activationKeyHash = hash('sha256', $key);
        $I->em()->flush();
        $clock->moveTo(new DateTimeImmutable('2030-01-02 12:00:01'));
        $I->assertSame(ActivationResult::InvalidLink, $facade->activate((string) $user->id, $key, 'New-Password-1234!'));

        $clock->moveTo(new DateTimeImmutable('2030-01-02 12:00:00'));
        $facade->activate((string) $user->id, $key, 'New-Password-1234!');
        $I->assertEquals(new DateTimeImmutable('2030-01-02 12:00:00'), $user->updatedAt);

        $edit = new EditUserValues();
        $edit->name = 'Clock';
        $edit->surname = 'Edited';
        $edit->username = $user->username;
        $edit->email = $user->email;
        $edit->password = '';
        $edit->isActive = true;
        $clock->moveTo(new DateTimeImmutable('2030-02-01 08:00:00'));
        $facade->update($user->uuid->toString(), $edit);
        $I->assertEquals(new DateTimeImmutable('2030-02-01 08:00:00'), $user->updatedAt);
    }

    public function aTakenRoleIsDatedByTheClock(IntegrationTester $I) : void
    {
        $user = $I->createUser('clockrole', true, 'Normal');
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => 'Normal']);
        $I->assertNotNull($role);
        $facade = new AdminUserRoleRemoveFacade(
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(LastAdministratorService::class),
            new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00')),
        );

        $facade->remove($user, $role);

        $I->assertEquals(new DateTimeImmutable('2030-01-01 12:00:00'), $user->updatedAt);
    }

    private function resetRequest(IntegrationTester $I, UserEntity $user) : void
    {
        $request = new UserPasswordRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', 'clock-secret');
        $request->validUntil = new DateTimeImmutable('2030-01-01 12:00:00');
        $I->em()->persist($request);
        $I->em()->flush();
    }

    private function userFacade(IntegrationTester $I, ClockInterface $clock) : UserFacade
    {
        return new UserFacade(
            $I->grabService(AutoLoginTokenService::class),
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(UserFormMapper::class),
            $I->grabService(Passwords::class),
            $I->grabService(IMailBuilderFactory::class),
            $I->grabService(Translator::class),
            $I->grabService(DefaultLanguageService::class),
            $I->grabService(LastAdministratorService::class),
            new ExpiryRule(),
            $I->grabService(RecordIdService::class),
            $clock,
            $I->grabService(ResendActivationRule::class),
            $I->grabService(AccountUseService::class),
            $I->grabService(LinkTokenService::class),
            $I->grabService(CurrentPasswordCheckService::class),
        );
    }

    /**
     * @return array<mixed>
     */
    private function dataOf(IIdentity $identity) : array
    {
        return $identity->getData();
    }
}
