<?php declare(strict_types=1);

namespace App\UI\Web\User\ChangeEmail;

use App\Database\EntityManagerDecorator;
use App\Forms\EmailFormControlFactory;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEntity;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Enum\FormAttemptType;
use App\Model\Rule\EmailChangeRule;
use App\Model\Service\CurrentPasswordCheckService;
use App\Model\Service\UserEmailChangeService;
use App\Model\Service\UserPasswordRequestAttemptCheckService;
use Nette\Application\AbortException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use stdClass;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * class ChangeEmailPresenter
 *
 * @package App\UI\Web\User\ChangeEmail
 */
class ChangeEmailPresenter extends Presenter
{
    public function __construct(
        private readonly CurrentPasswordCheckService $currentPasswords,
        private readonly EntityManagerDecorator     $em,
        private readonly Translator                 $translator,
        private readonly UserEmailChangeService     $emailChangeService,
        private readonly EmailFormControlFactory    $emailFormControlFactory,
        private readonly EmailChangeRule            $emailRule,
        private readonly UserPasswordRequestAttemptCheckService $attemptCheckService,
    )
    {
        parent::__construct();
    }

    public function actionDefault() : void
    {
        if (!$this->getUser()->isLoggedIn()) {
            $this->error('Pro změnu e-mailu musíte být přihlášeni.', IResponse::S403_Forbidden);
        }
    }

    public function createComponentChangeEmailForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        // the current password is only compared: the rules of a NEW password (length, characters, breaches) do not apply to it
        $form->addPassword('currentPassword', 'web-user-changePassword.form.currentPassword.label')
            ->setRequired('admin-user-edit.form.password.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock');

        $emailControl = $this->emailFormControlFactory->create((string) $this->translator->translate('admin-user-edit.form.email.label'));
        $emailControl->setExcludeUserId($this->getUser()->getId());

        // "it exists" is an answer about an account: a visitor who asked too often is not given it (onSuccess says why)
        // (asked only of a submission: the page itself answers nothing)
        $isSubmission = $this->getHttpRequest()->isMethod(IRequest::Post);

        if ($isSubmission && $this->isLimited($this->currentUser())) {
            $emailControl->withoutExistenceCheck();
        }

        $form->addComponent($emailControl, 'email');

        $form->addSubmit('send', 'web-user-changeEmail.form.submit.name')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onValidate[] = $this->changeEmailFormOnValidate(...);
        $form->onSuccess[] = $this->changeEmailFormSuccess(...);
        // a submission refused for a taken address never gets to onSuccess, it counts here
        $form->onError[] = function () use ($emailControl) : void {
            if ($emailControl->isTaken()) {
                $this->attemptCheckService->logAttempt(FormAttemptType::EmailChange, $this->currentUser()->email, $this->clientIp());
            }
        };

        return $form;
    }

    public function changeEmailFormOnValidate(Form $form) : void
    {
        $values = $form->getUntrustedValues(ChangeEmailValues::class);

        $userRepository = $this->em->getRepository(UserEntity::class);

        /**
         * @var ?UserEntity $userEntity
         */
        $userEntity = $userRepository->find($this->getUser()->getId());

        if ($userEntity === null) {
            $this->error('user not found');
        }

        $current = $this->currentPasswords->check($userEntity, $values->currentPassword);

        if ($current !== CurrentPasswordResult::Correct) {
            $form->addError(
                $this->translator
                    ->translate(
                        $current === CurrentPasswordResult::Blocked
                        ? 'web-user-changePassword.form.currentPassword.blocked'
                        : 'web-user-changePassword.form.currentPassword.notMatch'
                    ),
            );
        }
    }

    public function changeEmailFormSuccess(Form $form) : void
    {
        $values = $form->getValues(ChangeEmailValues::class);

        $userEntity = $this->em
            ->getRepository(UserEntity::class)
            ->findOneBy(
                [
                    'id' => $this->getUser()->getId(),
                ]
            );

        if ($userEntity === null) {
            $this->error('user not found');
        }

        if ($this->emailRule->isSameAddress($values->email, $userEntity->email)) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'info';
            $flash->message = $this->translator->translate('web-user-changeEmail.form.same');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');

            return;
        }

        // the mail goes to an address the user types: without a limit this form sends mails to anybody without end
        if ($this->isLimited($userEntity)) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'danger';
            $flash->message = $this->translator->translate('web-user-changeEmail.form.submit.tooMany');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');

            return;
        }

        $this->attemptCheckService->logAttempt(FormAttemptType::EmailChange, $userEntity->email, $this->clientIp());

        try {
            // nothing is changed here: the new address gets a confirmation link, the current one a warning
            $this->emailChangeService->request($userEntity, $values->email);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'success';
            $flash->message = $this->translator->translate('web-user-changeEmail.form.submit.success');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
            $this->redirect('this');
        } catch (AbortException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Debugger::log($exception, ILogger::EXCEPTION);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'danger';
            $flash->message = $this->translator->translate('web-user-changeEmail.form.submit.error');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
    }

    private function isLimited(UserEntity $user) : bool
    {
        $type = FormAttemptType::EmailChange;
        $ipBlocked = $this->attemptCheckService->isIpBlocked($type, $this->clientIp());
        $accountBlocked = $this->attemptCheckService->isEmailBlocked($type, $user->email);

        return $ipBlocked || $accountBlocked;
    }

    private function currentUser() : UserEntity
    {
        return $this->em->getRepository(UserEntity::class)->find($this->getUser()->getId()) ?? $this->error('user not found');
    }

    private function clientIp() : string
    {
        return $this->getHttpRequest()->getRemoteAddress() ?? '0.0.0.0';
    }
}
