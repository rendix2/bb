<?php declare(strict_types=1);

namespace Tests\Acceptance;

use Codeception\Util\Locator;
use PHPUnit\Framework\Assert;
use Tests\Support\AcceptanceTester;

/**
 * The burger of the folded menu of the administration: it opens the menu and it answers to the pointer.
 */
class BurgerCest
{
    private const string LOOK = <<<'JS'
        const style = getComputedStyle(document.querySelector('.navbar-toggler'));
        return [style.backgroundColor, style.borderTopColor].join(' ');
        JS;

    public function theBurgerOpensTheMenuAndAnswersToThePointer(AcceptanceTester $I) : void
    {
        $toggler = Locator::find('button', ['class' => 'navbar-toggler']);
        $menu = Locator::find('div', ['id' => 'navbarSupportedContent']);

        $I->resizeWindow(1500, 1200);
        $I->amOnPage('/web.user.login/');
        $I->fillField('username', 'TestUsername');
        $I->fillField('password', 'secret');
        $I->click(Locator::find('button', ['name' => 'login']));
        $I->wait(1);

        // a narrow window of a computer: the menu is folded and there is a pointer
        $I->resizeWindow(700, 800);
        $I->amOnPage('/admin.user.list/');
        $I->waitForElementVisible($toggler);
        $I->dontSeeElement($menu);
        $resting = $I->executeJS(self::LOOK);

        $I->moveMouseOver($toggler);
        // Bootstrap animates the change
        $I->wait(1);
        Assert::assertNotSame($resting, $I->executeJS(self::LOOK), 'The burger does not answer to the pointer.');

        $I->click($toggler);
        $I->waitForElementVisible($menu);
    }
}
