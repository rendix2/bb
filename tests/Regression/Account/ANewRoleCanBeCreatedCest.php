<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\RoleEntity;
use App\Model\Enum\BuiltInRole;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * Symptom: no role could be created in the administration, the page said only that the operation failed.
 * Cause: the description of a role is NOT NULL and the form has no field for it, so nothing set it.
 * Fix: a new role has an empty description.
 * Found: 2026-12-25
 * Fails without the fix: the role is not saved.
 */
class ANewRoleCanBeCreatedCest
{
    public function theRoleOfTheFormIsSaved(RegressionTester $I) : void
    {
        $admin = $I->createUser('newroleadmin', true, BuiltInRole::Admin->value);
        $I->login($admin->username, RegressionTester::PASSWORD);
        $name = 'Created' . random_int(100000, 999999);

        $I->amOnPage('/admin.role.create/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-createForm']), ['name' => $name]);

        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => $name]);
        $I->assertNotNull($role);
        $I->trackCreatedEntity(RoleEntity::class, $role->id);
    }
}
