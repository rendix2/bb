<?php declare(strict_types=1);

namespace Tests\Regression\Ordering;

use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: the administration marked an older e-mail (and password) of a user as the current one.
 * Cause: UserEntity::$emails and $passwords had no order, last() is then whatever row the database read last.
 * Fix: #[OrderBy(['id' => 'ASC'])] on both collections.
 * Found: 2026-12-22, by the audit of queries without an order
 * Fails without the fix: the older, updated row is the marked one.
 */
class TheNewestEmailAndPasswordAreMarkedCest
{
    public function _before(RegressionTester $I) : void
    {
        $I->em()->getConnection()->beginTransaction();
    }

    public function _after(RegressionTester $I) : void
    {
        $I->em()->getConnection()->rollBack();
        $I->em()->clear();
    }

    public function theLastEmailIsTheNewestOne(RegressionTester $I) : void
    {
        $user = $I->createUser('Marked');
        $older = $this->email($I, $user, 'older@example.com');
        $this->email($I, $user, 'newer@example.com');
        $older->updatedAt = new DateTimeImmutable();
        $I->em()->flush();
        $I->em()->clear();

        $reloaded = $I->em()->getRepository(UserEntity::class)->find($user->id);
        $I->assertNotNull($reloaded);
        $last = $reloaded->emails->last();
        $I->assertNotFalse($last);
        $I->assertSame('newer@example.com', $last->email);
    }

    public function theLastPasswordIsTheNewestOne(RegressionTester $I) : void
    {
        $user = $I->createUser('Marked');
        $older = $this->password($I, $user, 'older');
        $this->password($I, $user, 'newer');
        $older->updatedAt = new DateTimeImmutable();
        $I->em()->flush();
        $I->em()->clear();

        $reloaded = $I->em()->getRepository(UserEntity::class)->find($user->id);
        $I->assertNotNull($reloaded);
        $last = $reloaded->passwords->last();
        $I->assertNotFalse($last);
        $I->assertSame('newer', $last->password);
    }

    private function email(RegressionTester $I, UserEntity $user, string $address) : UserEmailEntity
    {
        $email = new UserEmailEntity(new DateTimeImmutable());
        $email->user = $I->em()->getReference(UserEntity::class, $user->id);
        $email->email = $address;
        $I->em()->persist($email);
        $I->em()->flush();

        return $email;
    }

    private function password(RegressionTester $I, UserEntity $user, string $hash) : UserPasswordEntity
    {
        $password = new UserPasswordEntity(new DateTimeImmutable());
        $password->user = $I->em()->getReference(UserEntity::class, $user->id);
        $password->password = $hash;
        $I->em()->persist($password);
        $I->em()->flush();

        return $password;
    }
}
