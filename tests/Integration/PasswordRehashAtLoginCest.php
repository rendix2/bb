<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\UsernameAndPasswordAuthenticator;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use Nette\Security\Passwords;
use Tests\Support\IntegrationTester;

/**
 * A successful sign in makes a hash with weaker settings than today's again; an up to date one is left as it is (as web-project).
 */
class PasswordRehashAtLoginCest
{
    public function theWeakHashIsMadeAgainAndTheStrongOneIsKept(IntegrationTester $I) : void
    {
        $passwords = $I->grabService(Passwords::class);
        assert($passwords instanceof Passwords);
        $em = $I->grabService(EntityManagerDecorator::class);
        assert($em instanceof EntityManagerDecorator);
        $authenticator = $I->grabService(UsernameAndPasswordAuthenticator::class);
        assert($authenticator instanceof UsernameAndPasswordAuthenticator);

        $user = $I->createUser('rehash');
        $weak = new Passwords(PASSWORD_BCRYPT, ['cost' => 4])->hash(IntegrationTester::PASSWORD);
        $user->password = $weak;
        $em->flush();

        $authenticator->authenticate($user->username, IntegrationTester::PASSWORD);
        $rehashed = $this->storedHash($em, $user->id);

        $I->assertNotSame($weak, $rehashed);
        $I->assertFalse($passwords->needsRehash($rehashed));
        $I->assertTrue($passwords->verify(IntegrationTester::PASSWORD, $rehashed));

        $authenticator->authenticate($user->username, IntegrationTester::PASSWORD);
        $I->assertSame($rehashed, $this->storedHash($em, $user->id));
    }

    private function storedHash(EntityManagerDecorator $em, int $id) : string
    {
        $em->clear();
        $user = $em->getRepository(UserEntity::class)->find($id);
        assert($user instanceof UserEntity);

        return $user->password;
    }
}
