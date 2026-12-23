<?php declare(strict_types=1);

namespace Tests\Regression\Admin;

use App\Model\Entity\LanguageEntity;
use App\Model\Entity\UserEntity;
use App\Model\Service\AdminException;
use App\Model\Service\LanguageAdminService;
use Tests\Support\RegressionTester;

/**
 * The refusal to delete a used language says how many users use it.
 *
 * Symptom: the message of a used language said 0 users, whatever their number.
 * Cause: the count moved into a closure of `LanguageRemovalRule` and `phpcbf` removed the assignment to the variable captured by reference.
 * Fix: the message asks for the count itself (`LanguageAdminService::usersOf()`).
 * Found: 2026-12-23, by the review of the adviser.
 * Fails without the fix: the parameter `users` of the exception is 0.
 */
class UsedLanguageSaysHowManyUsersCest
{
    public function theNumberOfUsersIsInTheRefusal(RegressionTester $I) : void
    {
        $english = $I->em()->getRepository(LanguageEntity::class)->findOneBy(['locale' => 'en']) ?? $I->fail('No English.');

        foreach (['usedfirst', 'usedsecond'] as $label) {
            $I->createUser($label)->language = $english;
        }

        $I->em()->flush();
        $service = $I->grabService(LanguageAdminService::class);

        try {
            $service->delete($english);
            $I->fail('A used language was deleted.');
        } catch (AdminException $exception) {
            $users = $I->em()->getRepository(UserEntity::class)->count(['language' => $english]);
            $I->assertGreaterThanOrEqual(2, $users);
            $I->assertSame(['users' => $users], $exception->parameters);
        }
    }
}
