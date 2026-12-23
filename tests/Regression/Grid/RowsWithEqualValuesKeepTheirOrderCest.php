<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use App\Model\Entity\UserEntity;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\RegressionTester;

/**
 * Rows of a grid with the same value in the sorted column keep one order: the one of the primary key, whatever was updated last.
 *
 * Symptom: after a sort by a column that is not unique (the name of the account) rows with the same value changed places, so a row could
 * be on two pages of the grid or on none, and an updated row moved after the others.
 * Cause: nothing decided between equal values; PostgreSQL returns them in the order it finds them, and an UPDATE moves a row.
 * Fix: `TieBreakingDoctrineDataSource::sort()` ends every sort with the primary key, one place for every grid (`SecuredDatagrid`).
 * Found: 2026-12-23 (fix from web-project; bb had hand written tie-breakers in some sort callbacks only).
 * Fails without the fix: the row that was listed first is listed last after its UPDATE.
 */
class RowsWithEqualValuesKeepTheirOrderCest
{
    /**
     * @param Example<int, int|string> $example
     */
    #[DataProvider('perPages')]
    public function anUpdatedRowKeepsItsPlaceAmongTheEqualOnes(RegressionTester $I, Example $example) : void
    {
        $users = [$I->createUser('ordera'), $I->createUser('orderb'), $I->createUser('orderc')];
        $I->loginAsAdmin();
        $url = '/admin.user.list/?' . http_build_query(
            [
                // bb: the sort by "active" has its own tie-breaker here, the names have none
                'grid-sort' => ['name' => 'ASC'],
                'grid-perPage' => $example[0],
            ],
        );

        $I->amOnPage($url);
        $before = $this->order($I, $users);

        // an UPDATE moves a row in the heap of PostgreSQL: without a tie-breaker the row that was listed first is listed last
        foreach ($users as $user) {
            if ($user->username === $before[0]) {
                $user->surname = 'Moved';
            }
        }

        $I->em()->flush();
        $I->amOnPage($url);

        $I->assertSame($before, $this->order($I, $users));
    }

    /**
     * With "all" the datagrid does not paginate, and sorts on another path than a page does.
     *
     * @return array<string, array{0: int|string}>
     */
    protected function perPages() : array
    {
        return [
            'a page of 100' => [100],
            'all' => ['all'],
        ];
    }

    /**
     * @param list<UserEntity> $users
     * @return list<string> the user names in the order of the page
     */
    private function order(RegressionTester $I, array $users) : array
    {
        $source = $I->grabPageSource();
        $positions = [];

        foreach ($users as $user) {
            $position = strpos($source, $user->username);
            $I->assertIsInt($position);
            $positions[$user->username] = $position;
        }

        asort($positions);

        return array_keys($positions);
    }
}
