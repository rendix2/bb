<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\IntegrationTester;

/**
 * Registration against robots: the honeypot field.
 */
class RegistrationSpamCest
{
    public function theHoneypotIsHiddenFromPeople(IntegrationTester $I) : void
    {
        $I->amOnPage('/web.user.registration/');

        $I->seeElement(Locator::firstElement('div.d-none input#frm-registrationForm-homepage'));
    }

    public function filledHoneypotCreatesNothingAndLooksLikeSuccess(IntegrationTester $I) : void
    {
        $tag = 'inbot' . random_int(100000, 999999);

        $I->amOnPage('/web.user.registration/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-registrationForm']),
            [
                'name' => 'Reg',
                'surname' => 'Spam',
                'username' => $tag,
                'email' => $tag . '@example.com',
                'password' => IntegrationTester::PASSWORD,
                'password2' => IntegrationTester::PASSWORD,
                'homepage' => 'http://spam.example.com',
            ],
        );

        $I->seeResponseCodeIs(200);
        $I->see('byl vytvořen');
        $I->assertNull($I->em()->getRepository(UserEntity::class)->findOneBy(['username' => $tag]));
    }
}
