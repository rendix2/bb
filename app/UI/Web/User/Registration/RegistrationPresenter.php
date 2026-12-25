<?php declare(strict_types=1);

namespace App\UI\Web\User\Registration;

use App\Forms\EmailFormControlFactory;
use App\Forms\IconBootstrapForm;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Forms\UsernameFormControlFactory;
use App\Model\Enum\BanScope;
use App\Model\Enum\FormAttemptType;
use App\Model\Facade\UserFacade;
use App\Model\Service\BanService;
use App\Model\Service\UserPasswordRequestAttemptCheckService;
use Contributte\Translation\Translator;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\IRequest;
use stdClass;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;

class RegistrationPresenter extends Presenter
{
    public function __construct(
        private readonly Translator                 $translator,
        private readonly PasswordFormControlFactory $passwordFormControlFactory,
        private readonly EmailFormControlFactory    $emailFormControlFactory,
        private readonly UsernameFormControlFactory $usernameFormControlFactory,
        private readonly UserFacade                 $userFacade,
        // bb: a ban of the registration (or of the whole web) by the e-mail or the IP address (slice 7c1)
        private readonly BanService                 $banService,
        private readonly UserPasswordRequestAttemptCheckService $attemptCheckService,
    )
    {
        parent::__construct();
    }

    public function createComponentRegistrationForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addText('name', 'admin-user-edit.form.name.label')
            ->setRequired('admin-user-edit.form.name.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $form->addText('surname', 'admin-user-edit.form.surname.label')
            ->setRequired('admin-user-edit.form.surname.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $usernameControl = $this->usernameFormControlFactory->create($this->translator->translate('admin-user-edit.form.username.label'));
        $emailControl = $this->emailFormControlFactory->create($this->translator->translate('admin-user-edit.form.email.label'));

        // "it exists" is an answer about an account: an address that asked too often is not given it (onSuccess says why)
        // (asked only of a submission: the page itself answers nothing)
        $isSubmission = $this->getHttpRequest()->isMethod(IRequest::Post);

        if ($isSubmission && $this->attemptCheckService->isIpBlocked(FormAttemptType::Registration, $this->clientIp())) {
            $usernameControl->withoutExistenceCheck();
            $emailControl->withoutExistenceCheck();
        }

        $form->addComponent($usernameControl, 'username');
        $form->addComponent($emailControl, 'email');

        $passwordControl = $this->passwordFormControlFactory->create($this->translator->translate('web-user-login.form.password.label'));
        $form->addComponent($passwordControl, 'password');

        $form->addPassword('password2', 'admin-user-edit.form.password2.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOmitted()
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock')
            ->setRequired('admin-user-edit.form.password2.required')
            ->addRule(
                Form::MinLength,
                $this->translator
                    ->translate('admin-user-edit.form.password2.ruleMinLength', ['minChars' => 8]),
                8,
            )

            ->addConditionOn($passwordControl, Form::Filled, true)
            ->addRule(Form::Equal, 'admin-user-edit.form.password2.ruleEqual', $passwordControl)
            ->endCondition();

        // honeypot: hidden from a person (d-none), a robot that fills every field gives itself away
        $form->addText('homepage', 'web-user-registration.form.homepage.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::HONEYPOT, true)
            ->setHtmlAttribute('tabindex', '-1')
            ->setHtmlAttribute('autocomplete', 'off');

        $form->addSubmit('send', 'web-user-registration.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-user-plus');

        $form->onSuccess[] = $this->registrationFormSuccess(...);
        // a submission refused for a taken value never gets to onSuccess, it counts here
        $form->onError[] = function () use ($usernameControl, $emailControl) : void {
            if (!$usernameControl->isTaken() && !$emailControl->isTaken()) {
                return;
            }

            $email = $emailControl->getValue();
            $this->attemptCheckService->logAttempt(FormAttemptType::Registration, is_string($email) ? $email : '', $this->clientIp());
        };

        return $form;
    }

    public function registrationFormSuccess(Form $form) : void
    {
        $values = $form->getValues(RegistrationValues::class);

        if ($this->banService->find(null, $values->email, $this->getHttpRequest()->getRemoteAddress(), BanScope::Registration) !== null) {
            $form->addError($this->translator->translate('web-user-registration.form.banned'), false);

            return;
        }

        $ip = $this->clientIp();

        if ($this->attemptCheckService->isIpBlocked(FormAttemptType::Registration, $ip)) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'danger';
            $flash->message = $this->translator->translate('web-user-registration.form.submit.tooMany');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');

            return;
        }

        $this->attemptCheckService->logAttempt(FormAttemptType::Registration, $values->email, $ip);

        try {
            // a filled honeypot: nothing is created, the robot is told the same as a person
            if ($values->homepage === '') {
                $this->userFacade->register($values);
            }

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'success';
            $flash->message = $this->translator->translate('web-user-registration.form.submit.success', ['username' => $values->username]);

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        } catch (Throwable $exception) {
            Debugger::log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'danger';
            $flash->message = $this->translator->translate('messages.operationFailed');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
    }

    private function clientIp() : string
    {
        return $this->getHttpRequest()->getRemoteAddress() ?? '0.0.0.0';
    }
}
