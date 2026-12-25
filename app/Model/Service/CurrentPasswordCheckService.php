<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\UserEntity;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Enum\FormAttemptType;
use App\Model\Rule\CurrentPasswordRule;
use Nette\Http\IRequest;
use Nette\Security\Passwords;

/**
 * The current password of a signed in user, with a limit of the wrong ones per account: a stolen session must not guess it. As in web-project.
 */
class CurrentPasswordCheckService
{
    public function __construct(
        private readonly Passwords $passwords,
        private readonly UserPasswordRequestAttemptCheckService $attempts,
        private readonly IRequest $request,
        private readonly CurrentPasswordRule $rule,
    )
    {
    }

    public function check(UserEntity $user, #[\SensitiveParameter] string $plain) : CurrentPasswordResult
    {
        $type = FormAttemptType::CurrentPassword;

        $result = $this->rule
            ->decide(
                $this->attempts->isEmailBlocked($type, $user->email),
                fn () : bool => $this->passwords->verify($plain, $user->password),
            );

        if ($result === CurrentPasswordResult::Correct) {
            $this->attempts->clear($type, $user->email);
        }

        if ($result === CurrentPasswordResult::Wrong) {
            $this->attempts->logAttempt($type, $user->email, $this->request->getRemoteAddress() ?? '0.0.0.0');
        }

        return $result;
    }
}
