<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\IdentityFactory;
use App\Core\SessionIdentityService;
use App\Core\UsernameAndPasswordAuthenticator;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Rule\LoginRule;
use App\Model\Rule\PasswordHashRule;
use App\Model\Service\UserLoginAttemptCheckService;
use Nette\Http\IRequest;
use Nette\Security\AuthenticationException;
use Nette\Security\IIdentity;
use Nette\Security\Passwords;
use Tests\Support\MutationTester;

/**
 * An unknown username costs one password hash, so it does not answer faster than a wrong password.
 *
 * Target: app/Core/UsernameAndPasswordAuthenticator.php
 * Missed because: the hash is thrown away, only its time counts
 * Found: 2026-12-23 by `make infection`
 */
class UnknownUsernameCostsHashCest
{
    private const string USERNAME = 'mutation-nobody';

    public function _after(MutationTester $I) : void
    {
        $I->em()
            ->createQueryBuilder()
            ->delete(UserLoginAttemptEntity::class, '_attempt')
            ->where('_attempt.username = :username')
            ->setParameter('username', self::USERNAME)
            ->getQuery()
            ->execute();
    }

    public function thePasswordOfUnknownUsernameIsHashed(MutationTester $I) : void
    {
        $passwords = new class extends Passwords {
            public int $hashed;

            public function __construct()
            {
                parent::__construct();

                $this->hashed = 0;
            }

            public function hash(#[\SensitiveParameter] string $password) : string
            {
                $this->hashed++;

                return parent::hash($password);
            }
        };

        $authenticator = new UsernameAndPasswordAuthenticator(
            $I->grabService(EntityManagerDecorator::class),
            $passwords,
            $I->grabService(UserLoginAttemptCheckService::class),
            $I->grabService(IRequest::class),
            $I->grabService(LoginRule::class),
            $I->grabService(PasswordHashRule::class),
            $I->grabService(IdentityFactory::class),
            $I->grabService(SessionIdentityService::class),
        );

        $I->expectThrowable(
            AuthenticationException::class,
            static fn () : IIdentity => $authenticator->authenticate(self::USERNAME, 'whatever'),
        );
        $I->assertSame(1, $passwords->hashed);
    }
}
