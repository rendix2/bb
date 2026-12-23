<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * The quick edit of the list of the users saves the change.
 *
 * Symptom: every submit of the quick edit ended with an error 500, nothing was saved.
 * Cause: the callback of `onSubmit` asked for `UserInlineEditValues`, the container of the grid was not mapped to it and gave an `ArrayHash`
 * (TypeError).
 * Fix: `setMappedType(UserInlineEditValues::class)` in `onControlAdd` of `UserDataGrid`, "active" is an int there (as in web-project).
 * Found: 2026-12-23, by the HTTP test of the quick edit.
 * Fails without the fix: TypeError.
 */
class TheQuickEditOfTheUsersFailsCest
{
    public function theChangedNameIsSaved(RegressionTester $I) : void
    {
        $user = $I->createUser('quickedit');
        $id = $user->id;

        $I->loginAsAdmin();
        $I->amOnPage('/admin.user.list/?grid-id=' . $user->uuid->toString() . '&do=grid-inlineEdit');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-grid-filter']),
            [
                'inline_edit' => [
                    'name' => 'Changed',
                    'surname' => 'Person',
                ]],
            'inline_edit[submit]'
        );

        $I->em()->clear();
        $saved = $I->em()->find(UserEntity::class, $id);
        $I->assertNotNull($saved);
        $I->assertSame('Changed', $saved->name);
        $I->assertSame('Person', $saved->surname);
    }
}
