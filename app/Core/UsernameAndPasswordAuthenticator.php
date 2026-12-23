<?php declare(strict_types=1);

namespace App\Core;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Enum\LoginVerdict;
use App\Model\Rule\LoginRule;
use App\Model\Service\UserLoginAttemptCheckService;
use DateTimeImmutable;
use Nette\Http\IRequest;
use Nette\Security\AuthenticationException;
use Nette\Security\Authenticator;
use Nette\Security\IIdentity;
use Nette\Security\Passwords;
use Nette\Security\SimpleIdentity;
use SensitiveParameter;

/**
 * The login by username and password. It does not reveal which accounts exist (account enumeration): an unknown username and
 * a wrong password get the same message (INVALID_CREDENTIALS), and an unknown username costs a password hash too, so it does
 * not answer faster. "The account is not active" is said only after the right password of that account.
 */
class UsernameAndPasswordAuthenticator implements Authenticator
{
    public const string INVALID_CREDENTIALS = 'web-user-login.error.invalidCredentials';

    public const string NOT_ACTIVE = 'web-user-login.error.userNotActive';

    public function __construct(
        private readonly EntityManagerDecorator       $em,
        private readonly Passwords                    $passwords,
        private readonly UserLoginAttemptCheckService $userLoginAttemptCheckService,
        private readonly IRequest                     $request,
        private readonly LoginRule $loginRule,
    )
    {
    }

    public function authenticate(string $username, #[SensitiveParameter] string $password) : IIdentity
    {
        $ip = $this->request->getRemoteAddress() ?? '0.0.0.0';

        $blocked = $this->loginRule
            ->blockedBy(
                $this->userLoginAttemptCheckService->isIpBlocked($ip),
                fn () : bool => $this->userLoginAttemptCheckService->isUserNameBlocked($username),
            );

        if ($blocked !== null) {
            throw new AuthenticationException(
                $blocked === LoginVerdict::IpBlocked ? 'web-user-login.error.ipBlocked' : 'web-user-login.error.userBlocked'
            );
        }

        $userEntity = $this->em->getRepository(UserEntity::class)->findOneByUsername($username);
        $verdict = $this->loginRule
            ->verdict(
                $userEntity?->password,
                $userEntity?->isActive ?? false,
                fn (string $hash) : bool => $this->passwords->verify($password, $hash),
            );

        if ($userEntity === null || $verdict === LoginVerdict::UnknownUser) {
            // the same work as the check of a real password: an unknown username must not answer faster
            $this->passwords->hash($password);
            $this->userLoginAttemptCheckService->logAttempt($username, $ip);

            throw new AuthenticationException(self::INVALID_CREDENTIALS);
        }

        if ($verdict === LoginVerdict::WrongPassword) {
            $this->userLoginAttemptCheckService->logAttempt($username, $ip);

            throw new AuthenticationException(self::INVALID_CREDENTIALS);
        }

        if ($verdict === LoginVerdict::NotActive) {
            // the visitor knows the password: telling him why he cannot log in reveals nothing
            throw new AuthenticationException(self::NOT_ACTIVE);
        }

        $roles = [];

        foreach ($userEntity->roles as $role) {
            $roles[] = $role->name;
        }

        $this->userLoginAttemptCheckService->clearAttempts($username);

        return new SimpleIdentity(
            $userEntity->id,
            $roles,
            [
                'username' => $userEntity->username,
                // bb: the forum index shows what is new since the login
                'user_last_login_time' => new DateTimeImmutable(),
            ],
        );
    }
}
