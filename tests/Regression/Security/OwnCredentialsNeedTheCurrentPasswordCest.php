<?php declare(strict_types=1);

namespace Tests\Regression\Security;

use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * Symptom: a session of an administrator left open was enough to take the account over: the own password and e-mail could be
 * changed in the administration without knowing the current password.
 * Cause: only the pages of the account (Web:User) asked for it.
 * Fix: the edit of the own account asks for it, the quick edit in the list does not change the own e-mail at all.
 * Found: 2026-12-25 (web-project 75e1369)
 * Fails without the fix: the password and the e-mail are changed without the current password.
 */
class OwnCredentialsNeedTheCurrentPasswordCest
{
    public function theOwnPasswordIsNotChangedWithoutTheCurrentOne(RegressionTester $I) : void
    {
        $admin = $this->signedInAdministrator($I);
        $hash = $admin->password;
        $url = '/admin.user.edit/default/' . $admin->uuid;
        $values = [
            'password' => RegressionTester::PASSWORD . 'N',
            'password2' => RegressionTester::PASSWORD . 'N',
        ];
        $currents = ['', 'Wrong-password-1'];

        foreach ($currents as $current) {
            $I->amOnPage($url);
            $I->submitForm(Locator::find('form', ['id' => 'frm-editForm']), $values + ['currentPassword' => $current]);
            $I->assertSame($hash, $this->reload($I, $admin)->password);
        }

        $I->amOnPage($url);
        $I->submitForm(Locator::find('form', ['id' => 'frm-editForm']), $values + ['currentPassword' => RegressionTester::PASSWORD]);
        $I->assertNotSame($hash, $this->reload($I, $admin)->password);
    }

    public function theOwnEmailIsNotChangedWithoutTheCurrentPassword(RegressionTester $I) : void
    {
        $admin = $this->signedInAdministrator($I);
        $email = $admin->email;
        $new = 'new.' . $email;
        $url = '/admin.user.edit/default/' . $admin->uuid;
        $currents = ['', 'Wrong-password-1'];

        foreach ($currents as $current) {
            $I->amOnPage($url);
            $I->submitForm(
                Locator::find('form', ['id' => 'frm-editForm']),
                [
                    'email' => $new,
                    'currentPassword' => $current,
                ],
            );
            $I->assertSame($email, $this->reload($I, $admin)->email);
        }

        $I->amOnPage($url);
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-editForm']),
            [
                'email' => $new,
                'currentPassword' => RegressionTester::PASSWORD,
            ],
        );
        $I->assertSame($new, $this->reload($I, $admin)->email);
    }

    public function theQuickEditDoesNotChangeTheOwnEmail(RegressionTester $I) : void
    {
        $admin = $this->signedInAdministrator($I);
        $email = $admin->email;

        $I->amOnPage('/admin.user.list/?grid-id=' . $admin->uuid . '&do=grid-inlineEdit');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-grid-filter']),
            ['inline_edit' => ['email' => 'quick.' . $email]],
            'inline_edit[submit]',
        );

        $I->assertSame($email, $this->reload($I, $admin)->email);
    }

    public function theOwnNameNeedsNoPasswordAndAnotherAccountAsksForNone(RegressionTester $I) : void
    {
        $admin = $this->signedInAdministrator($I);
        $I->amOnPage('/admin.user.edit/default/' . $admin->uuid);
        $I->submitForm(Locator::find('form', ['id' => 'frm-editForm']), ['name' => 'Renamed']);
        $I->assertSame('Renamed', $this->reload($I, $admin)->name);

        $other = $I->createUser('ownpwother');
        $I->amOnPage('/admin.user.edit/default/' . $other->uuid);
        $I->dontSeeElement(Locator::find('input', ['name' => 'currentPassword']));
    }

    private function signedInAdministrator(RegressionTester $I) : UserEntity
    {
        $admin = $I->createUser('ownpwadmin', true, BuiltInRole::Admin->value);
        $I->login($admin->username, RegressionTester::PASSWORD);

        return $admin;
    }

    private function reload(RegressionTester $I, UserEntity $user) : UserEntity
    {
        $I->em()->clear();
        $stored = $I->em()->getRepository(UserEntity::class)->find($user->id);
        $I->assertNotNull($stored);

        return $stored;
    }
}
