<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\MailEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\FormAttemptType;
use App\Model\Facade\UserFacade;
use App\UI\Admin\User\Edit\EditUserValues;
use Codeception\Util\Locator;
use Contributte\Mail\Mailer\FileMailer;
use DateTimeImmutable;
use Nette\Mail\Mailer;
use Nette\Mail\Message;
use Nette\Utils\Strings;
use Tests\Support\IntegrationTester;

/**
 * Web:User:ResendActivation - a new link for a registration that waits for its activation, and for nobody else.
 */
class ResendActivationCest
{
    private const string SENT = 'poslali jsme na ni nový odkaz';

    public function _after(IntegrationTester $I) : void
    {
        // the address of the client is the same in every test
        foreach ($I->em()->getRepository(FormAttemptEntity::class)->findBy(['type' => FormAttemptType::ActivationResend]) as $row) {
            $I->em()->remove($row);
        }

        $I->em()->flush();
    }

    public function theWaitingAccountGetsNewWorkingLink(IntegrationTester $I) : void
    {
        $mailer = $this->recordMails($I);
        $user = $this->waitingUser($I, new DateTimeImmutable('-1 hour'));

        $this->request($I, strtoupper($user->email));
        $I->see(self::SENT);

        $activation = $this->activation($I, $user->id);
        $I->assertNotNull($activation);
        $I->assertNotSame(hash('sha256', 'oldkey' . $user->id), $activation->activationKeyHash);
        $I->assertGreaterThan(new DateTimeImmutable('+23 hours'), $activation->validUntil);

        $mails = $I->em()->getRepository(MailEntity::class)->findBy(['emailTo' => $user->email]);
        $I->assertCount(1, $mails);
        // the log of the mails keeps no working key
        $I->assertCount(1, $mailer->sent);
        $match = Strings::match($mailer->sent[0]->getHtmlBody(), '~[?&](?:amp;)?key=([0-9a-f]{64})~');
        $I->assertNotNull($match, 'The mail has no link with a key.');
        $key = $match[1];
        $I->assertStringNotContainsString($key, $mails[0]->body);
        $I->assertSame(hash('sha256', $key), $activation->activationKeyHash);

        $I->amOnPage('/web.user.activation/?userId=' . $user->id . '&key=' . $key);
        $I->submitForm(Locator::find('form', ['id' => 'frm-activateForm']), ['password' => IntegrationTester::PASSWORD]);
        $I->em()->clear();
        $activated = $I->em()->find(UserEntity::class, $user->id);
        $I->assertNotNull($activated);
        $I->assertTrue($activated->isActive);
    }

    public function nothingIsSentToAnActiveAccountAndTheAnswerIsTheSame(IntegrationTester $I) : void
    {
        $user = $I->createUser('inresendactive');

        $this->request($I, $user->email);
        $I->see(self::SENT);
        $this->request($I, 'nobody' . random_int(100000, 999999) . '@example.com');
        $I->see(self::SENT);

        $I->assertSame(0, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $user->email]));
    }

    public function anActiveAccountWithWaitingActivationKeepsItAsItWas(IntegrationTester $I) : void
    {
        $user = $this->waitingUser($I, new DateTimeImmutable('+1 hour'));
        $user->isActive = true;
        $I->em()->flush();

        $this->request($I, $user->email);
        $I->see(self::SENT);

        $activation = $this->activation($I, $user->id);
        $I->assertNotNull($activation);
        $I->assertSame(hash('sha256', 'oldkey' . $user->id), $activation->activationKeyHash);
        $I->assertLessThan(new DateTimeImmutable('+2 hours'), $activation->validUntil);
        $I->assertSame(0, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $user->email]));
    }

    public function theAccountWithoutWaitingActivationStaysDeactivated(IntegrationTester $I) : void
    {
        $user = $I->createUser('inresendoff', false);

        $this->request($I, $user->email);

        $I->assertNull($this->activation($I, $user->id));
        $I->assertSame(0, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $user->email]));
    }

    public function anAccountTheAdminActivatedAndDeactivatedCannotActivateItself(IntegrationTester $I) : void
    {
        $user = $this->waitingUser($I, new DateTimeImmutable('+1 day'));
        $facade = $I->grabService(UserFacade::class);

        $isActives = [true, false];

        foreach ($isActives as $isActive) {
            $values = new EditUserValues();
            $values->name = $user->name;
            $values->surname = $user->surname;
            $values->username = $user->username;
            $values->email = $user->email;
            $values->password = '';
            $values->isActive = $isActive;
            $facade->update($user->uuid->toString(), $values);
        }

        $I->assertNull($this->activation($I, $user->id));
    }

    public function theNumberOfRequestsIsLimited(IntegrationTester $I) : void
    {
        $user = $this->waitingUser($I, new DateTimeImmutable('+1 day'));

        for ($i = 0; $i < 5; $i++) {
            $this->request($I, $user->email);
            $I->see(self::SENT);
        }

        $I->assertSame(3, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $user->email]));
    }

    /**
     * Keeps the mails instead of sending them: the database has only the hash of a key, the key itself is in the mail.
     *
     * @return FileMailer&object{sent: list<Message>}
     */
    private function recordMails(IntegrationTester $I) : FileMailer
    {
        // the service of the tests is declared as a FileMailer
        $mailer = new class (codecept_output_dir() . 'mails') extends FileMailer {
            /** @var list<Message> */
            public array $sent;

            public function __construct(string $path)
            {
                parent::__construct($path);

                $this->sent = [];
            }

            public function send(Message $mail) : void
            {
                $this->sent[] = $mail;
            }
        };

        $container = $I->getContainer();

        foreach ($container->findByType(Mailer::class) as $name) {
            $container->removeService($name);
            $container->addService($name, $mailer);
        }

        return $mailer;
    }

    private function waitingUser(IntegrationTester $I, DateTimeImmutable $validUntil) : UserEntity
    {
        $user = $I->createUser('inresend', false);

        $activation = new UserActivationEntity(new DateTimeImmutable());
        $activation->user = $user;
        $activation->activationKeyHash = hash('sha256', 'oldkey' . $user->id);
        $activation->validUntil = $validUntil;
        $user->addUserActivationEntity($activation);

        $I->em()->persist($activation);
        $I->em()->flush();

        return $user;
    }

    private function request(IntegrationTester $I, string $email) : void
    {
        $I->amOnPage('/web.user.resend-activation/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-resendForm']), ['email' => $email]);
        $I->seeResponseCodeIs(200);
    }

    private function activation(IntegrationTester $I, int $userId) : ?UserActivationEntity
    {
        $I->em()->clear();

        return $I->em()->getRepository(UserActivationEntity::class)->findOneBy(['user' => $userId]);
    }
}
