<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Core\AutoLoginAuthenticator;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\UserFacade;
use App\UI\Admin\User\Edit\EditUserValues;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Tests\Support\FunctionalTester;

/**
 * The "stay logged in" cookie (autoLogin) and the session of a user that gets deactivated:
 * - the cookie holds a random token, the database only its SHA-256 hash (a leaked table logs nobody in) in a UNIQUE column,
 * - a token expires (`validUntil`) and is replaced by a new one every time it is used (a stolen one works once at most),
 * - an inactive user is not logged in by it and his tokens are deleted,
 * - deactivating a user ends his session at the very next request, and removes his tokens.
 */
class AutoLoginSecurityCest
{
    public function theDatabaseHoldsOnlyTheHashOfTheToken(FunctionalTester $I) : void
    {
        $user = $I->createUser('hash');
        $token = $this->loginAndStay($I, $user);

        $row = $this->onlyRow($I, $user);

        $I->assertNotSame($token, $row->tokenHash);
        [$series, $secret] = explode(':', $token);
        $I->assertSame(hash('sha256', $series), $row->seriesHash);
        $I->assertSame(hash('sha256', $secret), $row->tokenHash);
        $I->assertGreaterThan(new DateTimeImmutable('+29 days'), $row->validUntil);
        $I->assertLessThanOrEqual(new DateTimeImmutable('+31 days'), $row->validUntil);
    }

    public function theTokenIsReplacedWhenItIsUsedAndTheOldOneStopsWorking(FunctionalTester $I) : void
    {
        $user = $I->createUser('rotate');
        $oldToken = $this->loginAndStay($I, $user);

        // the browser was closed: only the autoLogin cookie is left
        $I->resetCookie('PHPSESSID');
        $I->amOnPage('/web.user.login/');
        $I->see('Již jste přihlášeni.');

        $newToken = $I->grabCookie(AutoLoginAuthenticator::COOKIE_NAME);

        if (!is_string($newToken)) {
            $I->fail('The stay-logged-in cookie is missing.');
        }

        $I->assertNotSame($oldToken, $newToken, 'The token was not rotated.');
        $I->assertSame(hash('sha256', explode(':', $newToken)[1]), $this->onlyRow($I, $user)->tokenHash);
        // later than the grace of a replaced token (30 seconds)
        $row = $this->onlyRow($I, $user);
        $row->rotatedAt = new DateTimeImmutable('-1 minute');
        $I->grabService(EntityManagerDecorator::class)->flush();

        // somebody who copied the OLD cookie
        $I->resetCookie('PHPSESSID');
        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $oldToken);
        $I->amOnPage('/web.user.login/');
        $I->dontSee('Již jste přihlášeni.');
        $I->dontSeeInSource('id="tracy-bs"');
    }

    public function anExpiredTokenDoesNotLogAnybodyIn(FunctionalTester $I) : void
    {
        $user = $I->createUser('expired');
        $this->loginAndStay($I, $user);

        $row = $this->onlyRow($I, $user);
        $row->validUntil = new DateTimeImmutable('-1 minute');
        $this->em($I)->flush();

        $I->resetCookie('PHPSESSID');
        $I->amOnPage('/web.user.login/');

        $I->dontSee('Již jste přihlášeni.');
        $I->dontSeeInSource('id="tracy-bs"');
        $I->assertSame(0, $this->rowCount($I, $user), 'An expired token stayed in the database.');
    }

    public function anInactiveUserIsNotLoggedInByTheTokenAndTheTokensAreDeleted(FunctionalTester $I) : void
    {
        $user = $I->createUser('inactive');
        $this->loginAndStay($I, $user);

        $this->deactivateInDatabase($I, $user);

        $I->resetCookie('PHPSESSID');
        $I->amOnPage('/web.user.login/');

        $I->dontSee('Již jste přihlášeni.');
        $I->dontSeeInSource('id="tracy-bs"');
        $I->assertSame(0, $this->rowCount($I, $user), 'The tokens of an inactive user stayed in the database.');
    }

    public function anInactiveUserCannotEnterTheAdminByTheToken(FunctionalTester $I) : void
    {
        $user = $I->createUser('admininactive');
        $this->loginAndStay($I, $user);
        $this->deactivateInDatabase($I, $user);

        $I->resetCookie('PHPSESSID');
        $I->amOnPage('/admin.user.list/');

        // bb: the admin has no navigation id; the refusal itself is checked
        $I->seeRefused(401);
    }

    public function deactivatingUserEndsHisSessionAtTheNextRequest(FunctionalTester $I) : void
    {
        $user = $I->createUser('session');

        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => FunctionalTester::PASSWORD,
            ],
        );
        $I->amOnPage('/web.user.login/');
        $I->see('Již jste přihlášeni.');

        $this->deactivateInDatabase($I, $user);

        // the same session, the same cookie
        $I->amOnPage('/web.user.login/');
        $I->dontSee('Již jste přihlášeni.');
        $I->dontSeeInSource('id="tracy-bs"');

        $I->amOnPage('/web.user.edit/');
        $I->dontSeeElement(Locator::find('form', ['id' => 'frm-editForm']));
    }

    public function deactivatingUserInTheAdminDeletesHisTokens(FunctionalTester $I) : void
    {
        $user = $I->createUser('facade');
        $this->loginAndStay($I, $user);
        $I->assertSame(1, $this->rowCount($I, $user));

        $values = new EditUserValues();
        $values->name = $user->name;
        $values->surname = $user->surname;
        $values->username = $user->username;
        $values->email = $user->email;
        $values->password = '';
        $values->isActive = false;

        /** @var UserFacade $facade */
        $facade = $I->grabService(UserFacade::class);
        $facade->update((string) $user->uuid, $values);

        $I->assertSame(0, $this->rowCount($I, $user), 'Deactivating the user did not delete his tokens.');
    }

    private function loginAndStay(FunctionalTester $I, UserEntity $user) : string
    {
        $I->amOnPage('/web.user.login/');
        $I->checkOption(Locator::firstElement(Locator::find('*', ['id' => 'frm-loginForm-stayLoggedIn'])));
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => FunctionalTester::PASSWORD,
            ],
        );
        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');

        $token = $I->grabCookie(AutoLoginAuthenticator::COOKIE_NAME);

        if (!is_string($token)) {
            $I->fail('The login did not set the stay-logged-in cookie.');
        }

        return $token;
    }

    private function onlyRow(FunctionalTester $I, UserEntity $user) : UserAutoLoginEntity
    {
        $em = $this->em($I);
        $em->clear();
        $rows = $em->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]);
        $I->assertCount(1, $rows);

        return $rows[0];
    }

    private function rowCount(FunctionalTester $I, UserEntity $user) : int
    {
        $em = $this->em($I);
        $em->clear();

        return $em->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]);
    }

    private function deactivateInDatabase(FunctionalTester $I, UserEntity $user) : void
    {
        $em = $this->em($I);
        $em->createQuery('UPDATE ' . UserEntity::class . ' u SET u.isActive = false WHERE u.id = :id')->setParameter('id', $user->id)->execute();
        $em->clear();
    }

    private function em(FunctionalTester $I) : EntityManagerDecorator
    {
        /** @var EntityManagerDecorator $em */
        $em = $I->grabService(EntityManagerDecorator::class);

        return $em;
    }
}
