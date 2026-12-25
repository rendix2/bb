<?php declare(strict_types=1);

namespace App\Core;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AutoLoginStep;
use App\Model\Rule\AutoLoginRule;
use App\Model\Service\BrowserNameService;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\LockMode;
use Nette\Application\Application;
use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\UI\Presenter;
use Nette\Security\AuthenticationException;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * class AutoLoginService
 *
 * Wired in config/common.neon on Application::onPresenter (setup of `application.application`) - that runs for EVERY request, right after the presenter is
 * created and before its run(), so `$presenter->getUser()->isLoggedIn()` is already true inside the presenter when the cookie worked.
 *
 * 1) A visitor that is logged in is checked by SessionIdentityService (Nette\Security\IdentityHandler of the authenticators) at every
 *    request: current roles; a deactivated or deleted account, a changed password and a deleted "stay logged in" record end the
 *    session. tryLogin() then forgets it and the cookie of this device.
 * 2) A visitor that is not logged in and has the "stay logged in" cookie: login() - the cookie is checked (AutoLoginAuthenticator) and
 *    REPLACED by a new one. The public side is always silent: a missing or invalid cookie means "not logged in", the page goes on.
 *    The admin has to be logged in, AdminBasePresenter::startup() calls login() itself and answers 401.
 * 3) remember() (the login form with "stay logged in"), keepSignedIn() (the own change of the password) and forget() (the logout) -
 *    the only other places that touch the cookie.
 *
 * @package App\Core
 */
class AutoLoginService
{
    /** the session section that carries "you were signed out because the password changed" to the next presenter */
    public const string NOTICE_SECTION = 'signedOutNotice';

    public const string PASSWORD_CHANGED = 'passwordChanged';

    public function __construct(
        private readonly AutoLoginAuthenticator $autoLoginAuthenticator,
        private readonly AutoLoginTokenService  $tokens,
        private readonly BrowserNameService     $browserName,
        private readonly IdentityFactory        $identities,
        private readonly AutoLoginRule          $rule,
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    /**
     * "Stay logged in": a new token for the user, its cookie survives closing the browser (a session cookie would vanish with the
     * session and never log anybody in again). The cookie holds the token, the database only its hash.
     *
     * No token when the password is no longer the one of the session: it changed while this request ran, and the change has
     * already deleted the tokens. The row of the user is locked, a change of the password takes the same lock first.
     *
     * @throws DbalException the token could not be saved (the login itself is done)
     */
    public function remember(Presenter $presenter, UserEntity $user, string $ipAddress, ?string $countryCode) : void
    {
        $identity = $presenter->getUser()->getStorage()->getState()[1];
        $token = $this->em
            ->wrapInTransaction(
                function () use ($identity, $user, $ipAddress, $countryCode) : ?string {
                    $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);

                    if ($identity === null || !$this->identities->isCurrent($identity, $user)) {
                        return null;
                    }

                    return $this->tokens->issue($user, $ipAddress, $countryCode, $this->browserName->current());
                }
            );

        if ($token === null) {
            return;
        }

        $presenter->getHttpResponse()->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $token, $this->lifetime());
        $this->bindDevice($presenter, $this->tokens->find($token)?->id);
    }

    /**
     * The logout: the token of the cookie is deleted from the database and the cookie from the browser. A failed delete does not
     * stop the logout (the authenticator refuses the cookie once it is gone from the browser anyway), it is only logged.
     */
    public function forget(Presenter $presenter) : void
    {
        $cookie = $presenter->getHttpRequest()->getCookie(AutoLoginAuthenticator::COOKIE_NAME);
        // by the device of the session too: a request that restored the session by the cookie has replaced its token, the hash of
        // the cookie it came with finds nothing
        $deviceId = $this->currentDeviceId($presenter);

        try {
            if (is_string($cookie)) {
                $this->tokens->revoke($cookie);
            }

            if ($deviceId !== null) {
                $this->tokens->revokeRecord($deviceId);
            }
        } catch (DbalException $exception) {
            Debugger::log($exception, ILogger::EXCEPTION);
        }

        $presenter->getHttpResponse()->deleteCookie(AutoLoginAuthenticator::COOKIE_NAME);
    }

    /**
     * The "stay logged in" record of this session, null without one. Taken from the identity, not from the cookie.
     */
    public function currentDeviceId(Presenter $presenter) : ?int
    {
        $identity = $presenter->getUser()->getStorage()->getState()[1];
        $deviceId = $identity?->getData()[IdentityFactory::DEVICE] ?? null;

        return is_int($deviceId) ? $deviceId : null;
    }

    /**
     * The "stay logged in" token of this device; ask BEFORE a password change deletes the tokens.
     */
    public function remembered(Presenter $presenter) : ?UserAutoLoginEntity
    {
        $cookie = $presenter->getHttpRequest()->getCookie(AutoLoginAuthenticator::COOKIE_NAME);

        return is_string($cookie) ? $this->tokens->find($cookie) : null;
    }

    /**
     * Call after the password of a user was changed and saved. When it is the signed in user, this device stays signed in (with
     * a new session id) and stays remembered with a new token; every other session of the user ends at its next request.
     *
     * @throws DbalException the new token could not be saved
     */
    public function keepSignedIn(Presenter $presenter, UserEntity $user, ?UserAutoLoginEntity $remembered) : void
    {
        $signedIn = $presenter->getUser();
        // the identity the session keeps (getIdentity() is the fresh copy of SessionIdentityService)
        $identity = $signedIn->getStorage()->getState()[1];

        if ($identity === null || !$this->rule->staysSignedIn($signedIn->isLoggedIn(), $signedIn->getId(), $user->id)) {
            return;
        }

        $this->identities->refresh($identity, $user);
        // its record was deleted with the other ones, remember() below ties the new one
        $this->identities->bindDevice($identity, null);
        $presenter->getSession()->regenerateId();

        if ($remembered !== null && $remembered->user->id === $user->id) {
            $this->remember($presenter, $user, $remembered->ipAddress, $remembered->countryCode);
        }
    }

    /**
     * The sign out notice of the password change: true once (and forgotten), the login page says it.
     */
    public function pullPasswordChangedNotice(Presenter $presenter) : bool
    {
        $notice = $presenter->getSession()->getSection(self::NOTICE_SECTION);

        if ($notice->get(self::PASSWORD_CHANGED) !== true) {
            return false;
        }

        $notice->remove(self::PASSWORD_CHANGED);

        return true;
    }

    /**
     * bb: the hook is onPresenter (a presenter may handle its own login), web-project: onRequest.
     */
    public function tryLogin(Application $application, IPresenter $presenter) : void
    {
        if (!$presenter instanceof Presenter) {
            return;
        }

        $requests = $application->getRequests();
        $request = $requests === [] ? null : $requests[array_key_last($requests)];
        $user = $presenter->getUser();

        $step = $this->rule
            ->step(
                $request !== null && $request->isMethod(Request::Forward),
                function () use ($user) : bool {
                    // the identity is checked again (SessionIdentityService) for every request, also in a test process with one container
                    $user->refreshStorage();

                    return $user->isLoggedIn();
                },
                fn () : bool => $user->getStorage()->getState()[0],
            );

        if ($step === AutoLoginStep::ForgetSession) {
            // the session was refused by the identity handler: forget it and the cookie of this device
            $user->logout(true);
            $presenter->getHttpResponse()->deleteCookie(AutoLoginAuthenticator::COOKIE_NAME);
        }

        if ($step === AutoLoginStep::TryCookie) {
            $this->loginUnlessHandledByPresenter($presenter);
        }
    }

    /**
     * Logs the visitor in by the cookie. A cookie that does not work is deleted. Returns whether the visitor is logged in now.
     */
    public function login(Presenter $presenter) : bool
    {
        $user = $presenter->getUser();
        $cookie = $presenter->getHttpRequest()->getCookie(AutoLoginAuthenticator::COOKIE_NAME);

        if (!is_string($cookie)) {
            return false;
        }

        $user->setAuthenticator($this->autoLoginAuthenticator);

        try {
            $user->login($cookie, '');
        } catch (AuthenticationException) {
            $presenter->getHttpResponse()->deleteCookie(AutoLoginAuthenticator::COOKIE_NAME);

            return false;
        }

        $entity = $this->tokens->find($cookie);

        if ($entity !== null) {
            $rotated = $this->tokens->rotate($entity, $cookie);

            if ($rotated !== null) {
                $presenter->getHttpResponse()->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $rotated, $this->lifetime());
            }
        }

        return true;
    }

    private function loginUnlessHandledByPresenter(Presenter $presenter) : void
    {
        if ($presenter instanceof HandlesItsOwnLogin) {
            return;
        }

        $this->login($presenter);
    }

    private function bindDevice(Presenter $presenter, ?int $deviceId) : void
    {
        // the identity the session keeps
        $identity = $presenter->getUser()->getStorage()->getState()[1];

        if ($identity !== null) {
            $this->identities->bindDevice($identity, $deviceId);
        }
    }

    private function lifetime() : string
    {
        return UserAutoLoginEntity::LIFETIME_DAYS . ' days';
    }
}
