<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Service\PrivateMessageService;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Utils\Random;
use Tests\Support\MutationTester;

/**
 * What the pages protect and write: the effect of a submitted form and the record a page is asked for.
 *
 * Target: app/UI (Pm/Thread, Admin/User/Edit, User/ChangeEmail, User/Registration)
 * Missed because: the calls could be removed, or the record taken without its id, and every test passed
 * Found: 2026-12-25 by `make infection`
 */
class PagesProtectionCest
{
    private const string NEW_PASSWORD = 'Long-enough-pass-91x';

    public function theAskedThreadIsShown(MutationTester $I) : void
    {
        $author = $I->createUser('mutpages');
        $anna = $I->createUser('mutpages');
        $service = $I->grabService(PrivateMessageService::class);
        $first = 'First ' . Random::generate(10);
        $second = 'Second ' . Random::generate(10);
        $service->createThread($anna, $first, [$author->username], 'The text of the message');
        $thread = $service->createThread($author, $second, [$anna->username], 'The text of the message');
        $I->login($author->username, MutationTester::PASSWORD);

        $I->amOnPage('/forum.pm.thread/default/' . $thread->uuid->toString());

        $I->see($second);
        $I->dontSee($first);
    }

    public function theAdministratorWhoChangesOwnPasswordStaysSignedIn(MutationTester $I) : void
    {
        $admin = $I->createUser('mutownpassword', role: 'Admin');
        $I->login($admin->username, MutationTester::PASSWORD);

        $I->amOnPage('/admin.user.edit/default/' . $admin->uuid->toString());
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-editForm']),
            [
                'currentPassword' => MutationTester::PASSWORD,
                'password' => self::NEW_PASSWORD,
                'password2' => self::NEW_PASSWORD,
            ],
            'send',
        );
        $I->amOnPage('/admin.user.edit/default/' . $admin->uuid->toString());

        $I->seeElement(Locator::find('form', ['id' => 'frm-editForm']));
        $I->em()->clear();
        $I->assertCount(1, $I->em()->find(UserEntity::class, $admin->id)?->passwords ?? []);
    }

    public function ownEarlierEmailMayBeTakenAgain(MutationTester $I) : void
    {
        $user = $I->createUser('mutearlier');
        $earlier = new UserEmailEntity(new DateTimeImmutable('-1 day'));
        $earlier->user = $user;
        $earlier->email = 'earlier-' . $user->email;
        $I->em()->persist($earlier);
        $I->em()->flush();
        $I->login($user->username, MutationTester::PASSWORD);

        $I->amOnPage('/web.user.change-email/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changeEmailForm']),
            [
                'currentPassword' => MutationTester::PASSWORD,
                'email' => $earlier->email,
            ],
        );

        $I->assertSame(1, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $earlier->email]));
        $this->forgetAttempts($I, $user->email);
    }

    public function takenNamesAreNotToldAfterTooManyQuestionsAndTheQuestionsCountForTheAddress(MutationTester $I) : void
    {
        $user = $I->createUser('mutenumeration');
        $emails = [];

        for ($number = 1; $number <= 5; $number++) {
            $emails[] = $email = 'free' . $number . $user->email;
            $this->register($I, $user->username, $email);
        }

        $I->assertSame(1, $I->em()->getRepository(FormAttemptEntity::class)->count(['email' => $emails[0]]));

        $this->register($I, $user->username, 'free6' . $user->email);

        $I->dontSee('už existuje');

        foreach ($emails as $email) {
            $this->forgetAttempts($I, $email);
        }

        $this->forgetAttempts($I, 'free6' . $user->email);
    }

    private function register(MutationTester $I, string $username, string $email) : void
    {
        $I->amOnPage('/web.user.registration/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-registrationForm']),
            [
                'name' => 'Some',
                'surname' => 'Body',
                'username' => $username,
                'email' => $email,
                'password' => self::NEW_PASSWORD,
                'password2' => self::NEW_PASSWORD,
            ],
        );
    }

    /**
     * The attempts have no foreign key to the user, the address of the client is the same in every test.
     */
    private function forgetAttempts(MutationTester $I, string $email) : void
    {
        foreach ($I->em()->getRepository(FormAttemptEntity::class)->findBy(['email' => $email]) as $attempt) {
            $I->em()->remove($attempt);
        }

        $I->em()->flush();
    }
}
