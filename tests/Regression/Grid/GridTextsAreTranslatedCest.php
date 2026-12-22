<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * Symptom: the grids of the administration showed bare keys (contributte_datagrid.action, contributte_datagrid.reset_filter ...).
 * Cause: the application had no translation files of the domain contributte_datagrid.
 * Fix: app/Core/Translations/contributte_datagrid.{cs,en,sk}.json, the files of web-project.
 * Found: 2026-12-22, on a screenshot of Admin:User:List
 * Fails without the fix: without the files every page of this test shows the keys.
 */
class GridTextsAreTranslatedCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('gridPages')]
    public function noKeyOfTheGridIsShown(RegressionTester $I, Example $example) : void
    {
        $page = $example[0];
        assert(is_string($page));
        $I->loginAsAdmin();

        $I->amOnPage($page);

        $I->seeElement(Locator::firstElement('.datagrid'));
        $I->dontSeeInSource('contributte_datagrid.');
    }

    /**
     * @return array<string, array{0: string}>
     */
    protected function gridPages() : array
    {
        return [
            'users' => ['/admin.user.list/'],
            'roles' => ['/admin.role.list/'],
            'ranks' => ['/admin.rank.list/'],
            'bans' => ['/admin.ban.list/'],
            'categories' => ['/admin.category.list/'],
            'forums' => ['/admin.forum.list/'],
            'groups' => ['/admin.group.list/'],
        ];
    }
}
