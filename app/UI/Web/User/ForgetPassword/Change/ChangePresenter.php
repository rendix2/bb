<?php declare(strict_types=1);

namespace App\UI\Web\User\ForgetPassword\Change;

use App\Forms\IconBootstrapForm;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Facade\PasswordResetFacade;
use App\Model\Service\PasswordResetException;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Application\Attributes\Requires;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use SensitiveParameter;
use stdClass;
use Tracy\Debugger;
use Tracy\ILogger;

class ChangePresenter extends Presenter
{
    public function __construct(
        private readonly Translator                 $translator,
        private readonly PasswordFormControlFactory $passwordFactory,
        private readonly PasswordResetFacade        $passwordResetFacade,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $userId, #[SensitiveParameter] string $forgetKey) : void
    {
        try {
            $this->passwordResetFacade->requestOfLink($userId, $forgetKey);
        } catch (PasswordResetException $exception) {
            $this->refuse($exception);
        }
    }

    /**
     * Only on the page that checked the link; the handlers check it again themselves.
     */
    #[Requires(actions: 'default')]
    public function createComponentChangePasswordForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $passwordControl = $this->passwordFactory->create((string) $this->translator->translate('web-user-changePassword.form.newPassword.label'));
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

        $form->addSubmit('send', 'web-user-forgetPassword-request.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onValidate[] = $this->changePasswordFormOnValidate(...);
        $form->onSuccess[] = $this->changePasswordFormSuccess(...);

        return $form;
    }

    public function changePasswordFormOnValidate(Form $form) : void
    {
        $values = $form->getUntrustedValues(ChangePasswordValues::class);

        try {
            $used = $this->passwordResetFacade
                ->wasUsedBefore(
                    $this->linkParameter('userId'),
                    $this->linkParameter('forgetKey'),
                    $values->password,
                );
        } catch (PasswordResetException $exception) {
            $this->refuse($exception);
        } catch (DbalException $exception) {
            Debugger::log($exception, ILogger::EXCEPTION);
            $form->addError('web-user-forgetPassword-set.form.submit.error');
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
            $this->redrawControl('flashes');

            return;
        }

        if ($used) {
            $form->addError(
                $this->translator->translate('admin-user-edit.form.password.alreadyUsed')
            );
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
            $this->redrawControl('flashes');
        }
    }

    public function changePasswordFormSuccess(Form $form) : void
    {
        $values = $form->getValues(ChangePasswordValues::class);

        try {
            $this->passwordResetFacade
                ->reset(
                    $this->linkParameter('userId'),
                    $this->linkParameter('forgetKey'),
                    $values->password,
                );

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'success';
            $flash->message = $this->translator->translate('web-user-changePassword.form.submit.success');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');

            $this->redirect(':Web:User:Login:default');
        } catch (PasswordResetException $exception) {
            $this->refuse($exception);
        } catch (DbalException $exception) {
            Debugger::log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'danger';
            $flash->message = $this->translator->translate('web-user-forgetPassword-set.form.submit.error');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
    }

    /**
     * A parameter of the link, '' when it is missing (a request without it is refused by the facade).
     */
    private function linkParameter(string $name) : string
    {
        $value = $this->getParameter($name);

        return is_string($value) ? $value : '';
    }

    private function refuse(PasswordResetException $exception) : never
    {
        if ($exception->reason === PasswordResetException::Expired) {
            $this->error('Tento odkaz pro obnovu hesla je expirovaný.', IResponse::S403_Forbidden);
        }

        $this->error('Tento odkaz pro obnovu hesla je neplatný.', IResponse::S404_NotFound);
    }
}
