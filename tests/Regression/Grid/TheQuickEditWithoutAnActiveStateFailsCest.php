<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use App\Model\Entity\UserEntity;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\RegressionTester;

/**
 * The quick edit of the list of the users without a state "active" says the field is required and saves nothing.
 *
 * Symptom: an error 500 when the empty prompt of "active" stayed chosen (or the value was forged).
 * Cause: the select was not required: `null` was assigned to the int of the values object.
 * Fix: `setRequired()` on the select of `UserDataGrid` (as web-project).
 * Found: 2026-12-24, by a test of forged select values.
 * Fails without the fix: TypeError instead of the message.
 */
class TheQuickEditWithoutAnActiveStateFailsCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('states')]
    public function theRowIsRefused(RegressionTester $I, Example $example) : void
    {
        $state = $example[0];
        assert(is_string($state));
        $user = $I->createUser('nostate');
        $I->loginAsAdmin();
        $I->amOnPage('/admin.user.list/');
        $I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
        $I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');

        $I->sendAjaxPostRequest(
            '/admin.user.list/?do=grid-filter-submit',
            [
                'inline_edit' => [
                    '_id' => (string) $user->uuid,
                    '_primary_where_column' => 'uuid',
                    'name' => 'Changed',
                    'surname' => 'Process',
                    'username' => $user->username,
                    'email' => $user->email,
                    'isActive' => $state,
                    'submit' => 'x',
                ],
                'perPage' => '20',
            ],
        );

        $I->see('Toto pole je povinné.');
        $saved = $I->reload(UserEntity::class, $user->id);
        assert($saved instanceof UserEntity);
        $I->assertSame('In', $saved->name);
    }

    /**
     * @return array<string, array{0: string}>
     */
    protected function states() : array
    {
        return [
            'the empty prompt' => [''],
            'a forged value' => ['7'],
        ];
    }
}
