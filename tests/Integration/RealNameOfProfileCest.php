<?php declare(strict_types=1);

namespace Tests\Integration;

use Codeception\Util\Locator;
use Tests\Support\IntegrationTester;

/**
 * The real name on a profile is private: its owner and the administrator see it.
 */
class RealNameOfProfileCest
{
    public function _before(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->beginTransaction();
    }

    public function _after(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->rollBack();
        $I->em()->clear();
    }

    public function anotherUserDoesNotSeeItAndTheAdministratorDoes(IntegrationTester $I) : void
    {
        $owner = $I->createUser('Owner', role: 'Normal');
        $owner->name = 'Secretname';
        $viewer = $I->createUser('Viewer', role: 'Normal');
        $I->em()->flush();
        $url = '/web.user.view/' . $owner->uuid->toString();

        $I->login($viewer->username, IntegrationTester::PASSWORD);
        $I->amOnPage($url);
        $I->dontSeeElement(Locator::find('p', ['class' => 'mb-1 profile-real-name']));

        $I->loginAsAdmin();
        $I->amOnPage($url);
        $I->see('Secretname', Locator::find('p', ['class' => 'mb-1 profile-real-name']));
    }
}
