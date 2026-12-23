<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * The filter of the role name in the grid of the roles of a user (Admin:User:Edit) filters.
 *
 * Symptom: writing anything into the filter of the column "role" failed with a DQL error.
 * Cause: the condition of the filter was `andWhere('_role.name')`, no comparison and no parameter in it.
 * Fix: `CONTAINS_TEXT(_role.name, :roleName) = true` as the other grids.
 * Found: 2026-12-23, by the review of the adviser.
 * Fails without the fix: the request of the filtered grid ends with a QueryException.
 */
class RoleNameFilterOfTheUserEditCest
{
    public function theRolesAreFilteredByName(RegressionTester $I) : void
    {
        $user = $I->createUser('rolefilter');
        $I->loginAsAdmin();
        $page = '/admin.user.edit/' . $user->uuid->toString();

        $I->amOnPage($page . '?do=rolesGrid-filter-submit');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-rolesGrid-filter']),
            ['filter' => ['name' => 'ADM']],
            'filter[submit]',
        );

        $I->seeResponseCodeIs(200);
        $grid = Locator::find('tbody', ['id' => 'snippet-rolesGrid-tbody']);
        $I->see('Admin', $grid);
        $I->dontSee('Normal', $grid);
    }
}
