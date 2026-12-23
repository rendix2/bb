<?php declare(strict_types=1);

namespace App\UI\Web\User\Registration;

use App\Forms\EmailFormControlFactory;
use App\Forms\IconBootstrapForm;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Forms\UsernameFormControlFactory;
use App\Model\Enum\BanScope;
use App\Model\Facade\UserFacade;
use App\Model\Service\BanService;
use Contributte\Translation\Translator;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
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

        $form->addComponent(
            $this->usernameFormControlFactory->create($this->translator->translate('admin-user-edit.form.username.label')),
            'username'
        );

        $form->addComponent(
            $this->emailFormControlFactory->create($this->translator->translate('admin-user-edit.form.email.label')),
            'email'
        );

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

        return $form;
    }

    public function registrationFormSuccess(Form $form) : void
    {
        $values = $form->getValues(RegistrationValues::class);

        if ($this->banService->find(null, $values->email, $this->getHttpRequest()->getRemoteAddress(), BanScope::Registration) !== null) {
            $form->addError($this->translator->translate('web-user-registration.form.banned'), false);

            return;
        }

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
}
