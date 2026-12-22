<?php declare(strict_types=1);

namespace Tests\Acceptance;

use Codeception\Util\Locator;
use Tests\Support\AcceptanceTester;

/**
 * Is the application alive in a real browser: the home page is rendered. The only Selenium test for now (decided by the user
 * 2026-12-22: the suite is set up, the tests come later).
 */
class SmokeCest
{
    public function theHomePageOpensInTheBrowser(AcceptanceTester $I) : void
    {
        $I->amOnPage('/');
        $I->seeElement(Locator::find('a', ['href' => '/web.user.login/']));
        $I->dontSeeElement(Locator::find('div', ['id' => 'tracy-bs']));
    }
}
