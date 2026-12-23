<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * A text longer than its column, sent by the inline edit of a data grid, is not saved.
 *
 * Symptom: the name of the inline edit of the roles and of the users had no limit on the server, a long one went to the database
 * ("value too long for type character varying(512)", the EntityManager closed).
 * Cause: the control of the inline edit had no rule of the maximum length.
 * Fix: `addRule(Form::MaxLength, 'forms.error.maxLength', 512)` in `onControlAdd`. The grid does not show the message: it calls no
 * `onSubmit` for an invalid form and draws the row again, as after Cancel.
 * Found: 2026-12-22, by the PHPStan rule TextControlNeedsMaxLengthRule.
 * Fails without the fix: the database refuses the text, the EntityManager of the test is closed (asserted by isOpen()).
 */
class LongTextIsNotSavedByTheInlineEditCest
{
    public function nameOfRoleIsNotSaved(RegressionTester $I) : void
    {
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => 'Normal']);
        $I->assertNotNull($role);

        $I->loginAsAdmin();
        $this->submit($I, '/admin.role.list/?grid-id=' . $role->id . '&do=grid-inlineEdit', ['name' => str_repeat('A', 513)]);

        $I->assertTrue($I->em()->isOpen(), 'The database refused the text: the grid did not.');
        $I->seeResponseCodeIs(200);
        $I->em()->refresh($role);
        $I->assertSame('Normal', $role->name);
    }

    public function nameOfUserIsNotSaved(RegressionTester $I) : void
    {
        $user = $I->createUser('inlinelong');
        $name = $user->name;

        $I->loginAsAdmin();
        $page = '/admin.user.list/?grid-id=' . $user->uuid->toString() . '&do=grid-inlineEdit';
        $this->submit($I, $page, ['name' => str_repeat('A', 513)]);

        $I->assertTrue($I->em()->isOpen(), 'The database refused the text: the grid did not.');
        $I->seeResponseCodeIs(200);

        $saved = $I->em()->getRepository(UserEntity::class)->find($user->id);
        $I->assertNotNull($saved);
        $I->em()->refresh($saved);
        $I->assertSame($name, $saved->name);
    }

    public function surnameOfUserIsNotSaved(RegressionTester $I) : void
    {
        $user = $I->createUser('inlinelongsurname');
        $surname = $user->surname;

        $I->loginAsAdmin();
        $page = '/admin.user.list/?grid-id=' . $user->uuid->toString() . '&do=grid-inlineEdit';
        $this->submit($I, $page, ['surname' => str_repeat('A', 513)]);

        $I->assertTrue($I->em()->isOpen(), 'The database refused the text: the grid did not.');
        $I->seeResponseCodeIs(200);

        $saved = $I->em()->getRepository(UserEntity::class)->find($user->id);
        $I->assertNotNull($saved);
        $I->em()->refresh($saved);
        $I->assertSame($surname, $saved->surname);
    }

    /**
     * @param array<string, string> $values
     */
    private function submit(RegressionTester $I, string $page, array $values) : void
    {
        $I->amOnPage($page);
        $I->submitForm(Locator::find('form', ['id' => 'frm-grid-filter']), ['inline_edit' => $values], 'inline_edit[submit]');
    }
}
