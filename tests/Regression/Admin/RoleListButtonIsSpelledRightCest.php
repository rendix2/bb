<?php declare(strict_types=1);

namespace Tests\Regression\Admin;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Tests\Support\RegressionTester;

/**
 * Symptom: the English button of the list of roles said "ADd Role".
 * Cause: a typo in admin-role-list.en.json.
 * Fix: "Add Role".
 * Found: 2026-12-23, review of the commits
 * Fails without the fix: the text of add-role is "ADd Role".
 */
class RoleListButtonIsSpelledRightCest
{
    public function theEnglishTextOfTheButton(RegressionTester $I) : void
    {
        $file = dirname(__DIR__, 3) . '/app/UI/Admin/Role/List/Translations/admin-role-list.en.json';

        $I->assertSame('Add Role', Json::decode(FileSystem::read($file), forceArrays: true)['add-role'] ?? null);
    }
}
