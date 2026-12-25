<?php declare(strict_types=1);

namespace Tests\Regression\Link;

use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: opening a link changed a state: a mail scanner or a prefetch activated an account or confirmed a new e-mail, a link
 * on another site signed the visitor out.
 * Cause: the presenters Activation, ConfirmEmail and Logout did their work in actionDefault(), a GET.
 * Fix: the address shows a button, the work is done by the POST of its form; the navigation posts the sign out.
 * Found: 2026-12-22, comparing with web-project
 * Fails without the fix: the account is active (and the visitor signed out) right after the GET.
 */
class OpeningALinkChangesNothingCest
{
    public function theActivationLinkActivatesOnlyByTheButton(RegressionTester $I) : void
    {
        $user = $I->createUser('openlink', false);

        $activation = new UserActivationEntity(new DateTimeImmutable());
        $activation->user = $user;
        $activationKey = 'open-link-key-' . $user->username;
        $activation->activationKeyHash = hash('sha256', $activationKey);
        $activation->validUntil = new DateTimeImmutable('+1 hour');
        $I->em()->persist($activation);
        $I->em()->flush();

        $I->amOnPage('/web.user.activation/?userId=' . $user->id . '&key=' . $activationKey);
        $opened = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($opened);
        assert($opened instanceof UserEntity);
        $I->assertFalse($opened->isActive, 'Opening the link activated the account.');

        $I->submitForm(Locator::find('form', ['id' => 'frm-activateForm']), ['password' => RegressionTester::PASSWORD], 'activate');
        $activated = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($activated);
        assert($activated instanceof UserEntity);
        $I->assertTrue($activated->isActive);
    }

    public function theAddressOfTheSignOutSignsNobodyOut(RegressionTester $I) : void
    {
        $user = $I->createUser('openlogout');
        $I->login($user->username, RegressionTester::PASSWORD);

        $I->amOnPage('/web.user.logout/');
        $I->amOnPage('/web.user.change-password/');
        $I->seeResponseCodeIs(200);
        $I->seeElement(Locator::find('form', ['id' => 'frm-changePasswordForm']));

        $I->logout();
        $I->seePageIsRefused('/web.user.change-password/', 403);
    }
}
