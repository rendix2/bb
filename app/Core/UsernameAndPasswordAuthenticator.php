<?php declare(strict_types=1);

namespace App\Core;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Enum\LoginVerdict;
use App\Model\Rule\LoginRule;
use App\Model\Rule\PasswordHashRule;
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
 * a wrong password get the same message (LoginVerdict::errorKey()), and an unknown username costs a password hash too, so it does
 * not answer faster. "The account is not active" is said only after the right password of that account.
 */
class UsernameAndPasswordAuthenticator implements Authenticator
{
    public function __construct(
        private readonly EntityManagerDecorator       $em,
        private readonly Passwords                    $passwords,
        private readonly UserLoginAttemptCheckService $userLoginAttemptCheckService,
        private readonly IRequest                     $request,
        private readonly LoginRule $loginRule,
        private readonly PasswordHashRule $passwordHashRule,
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
            throw new AuthenticationException((string) $blocked->errorKey());
        }

        $userEntity = $this->em->getRepository(UserEntity::class)->findOneByUsername($username);
        $isActive = false;
        $storedHash = null;

        if ($userEntity !== null) {
            $isActive = $userEntity->isActive;
            $storedHash = $userEntity->password;
        } else {
            // the same work as the check of a real password: an unknown username must not answer faster
            $this->passwords->hash($password);
        }

        $verdict = $this->loginRule
            ->verdict(
                $storedHash,
                $isActive,
                fn (string $hash) : bool => $this->passwords->verify($password, $hash),
            );

        if ($verdict->isFailedAttempt()) {
            $this->userLoginAttemptCheckService->logAttempt($username, $ip);
        }

        if ($verdict !== LoginVerdict::Allowed || $userEntity === null) {
            // the visitor knows the password of an inactive account: telling him why he cannot log in reveals nothing
            throw new AuthenticationException((string) $verdict->errorKey());
        }

        $roles = [];

        foreach ($userEntity->roles as $role) {
            $roles[] = $role->name;
        }

        $this->userLoginAttemptCheckService->clearAttempts($username);

        // a hash made with weaker settings than today's is made again; not a change of the password, so no history and no time of change
        $rehashed = $this->passwordHashRule->rehashed($password, $userEntity->password);

        if ($rehashed !== null) {
            $userEntity->password = $rehashed;
            $this->em->flush();
        }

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
