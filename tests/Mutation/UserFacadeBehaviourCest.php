<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserEntity;
use App\Model\Enum\ActivationResult;
use App\Model\Facade\AccountDeletionFacade;
use App\Model\Facade\UserFacade;
use App\UI\Web\User\Registration\RegistrationValues;
use Contributte\Mail\Mailer\FileMailer;
use Contributte\Translation\Translator;
use Nette\Mail\Mailer;
use Nette\Mail\Message;
use Nette\Utils\Strings;
use Tests\Support\MutationTester;

/**
 * The registration (its mail and its activation key), the activation and the deletion of a user.
 *
 * Target: app/Model/Facade/UserFacade.php
 * Missed because: the mail was read from the log, which has no name of the recipient; the deletion was not asserted at all
 * Found: 2026-12-23 by `make infection`
 */
class UserFacadeBehaviourCest
{
    public function theRegistrationMailIsAddressedToTheUserByName(MutationTester $I) : void
    {
        $mailer = $this->recordMails($I);
        $user = $this->register($I);

        $I->assertCount(1, $mailer->sent);
        $I->assertSame([$user->email => 'Jana Mutation'], $mailer->sent[0]->getHeader('To'));
        // the <title> of the template is the fallback of the same text
        $subject = $I->grabService(Translator::class)->translate('web-user-registration.mail.subject');
        $I->assertSame($subject, $mailer->sent[0]->getSubject());
    }

    public function onlyTheKeyOfTheUserActivatesTheAccount(MutationTester $I) : void
    {
        $mailer = $this->recordMails($I);
        $user = $this->register($I);
        $other = $this->register($I);
        // only the hash is stored: the key is in the link of the mail
        $match = Strings::match($mailer->sent[0]->getHtmlBody(), '~[?&](?:amp;)?key=([0-9a-f]{64})~');
        $I->assertNotNull($match);
        $key = $match[1];
        $facade = $I->grabService(UserFacade::class);

        $password = MutationTester::PASSWORD;
        $I->assertSame(ActivationResult::InvalidLink, $facade->activate((string) $user->id, 'wrong', $password));
        $I->assertSame(ActivationResult::InvalidLink, $facade->activate((string) $other->id, $key, $password));
        $I->assertSame(ActivationResult::WrongPassword, $facade->activate((string) $user->id, $key, 'Wrong-password-1'));

        $I->assertSame(ActivationResult::Activated, $facade->activate((string) $user->id, $key, $password));
        $saved = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($saved);
        assert($saved instanceof UserEntity);
        $I->assertTrue($saved->isActive);
    }

    public function aDeletedUserIsGone(MutationTester $I) : void
    {
        $user = $I->createUser('mutdelete');
        $id = $user->id;

        $I->grabService(AccountDeletionFacade::class)->delete($user);

        $I->assertNull($I->reload(UserEntity::class, $id));
    }

    private function register(MutationTester $I) : UserEntity
    {
        $tag = 'mutregister' . random_int(100000, 999999);

        $values = new RegistrationValues();
        $values->name = 'Jana';
        $values->surname = 'Mutation';
        $values->username = $tag;
        $values->email = $tag . '@example.com';
        $values->password = MutationTester::PASSWORD;
        $I->grabService(UserFacade::class)->register($values);

        $user = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => $tag]);
        $I->assertNotNull($user);

        return $user;
    }

    /**
     * The mailer of the container of the test is replaced by one that keeps the messages (before the facade is made).
     *
     * @return FileMailer&object{sent: list<Message>}
     */
    private function recordMails(MutationTester $I) : FileMailer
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
}
