<?php declare(strict_types=1);

namespace App\UI\Web\User\ConfirmEmail;

use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Service\EmailChangeException;
use App\Model\Service\UserEmailChangeService;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use SensitiveParameter;
use stdClass;

/**
 * The link of the confirmation mail sent to the NEW address of an account (see UserEmailChangeService). Opening it changes nothing
 * (a mail scanner opens every link, and a GET must not change a state): the e-mail is changed by the button, a POST of the form.
 */
class ConfirmEmailPresenter extends Presenter
{
    public function __construct(
        private readonly UserEmailChangeService $emailChangeService,
        private readonly Translator             $translator,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $userId, #[SensitiveParameter] string $key) : void
    {
        // the parameters are required, the form reads them
    }

    public function confirmFormSuccess() : void
    {
        $userId = $this->getParameter('userId');
        $key = $this->getParameter('key');
        $translationKey = 'web-user-confirmEmail.invalid';
        $type = 'danger';

        if (is_string($userId) && is_string($key)) {
            try {
                $this->emailChangeService->confirm($userId, $key);
                $translationKey = 'web-user-confirmEmail.success';
                $type = 'success';
            } catch (EmailChangeException $exception) {
                $translationKey = 'web-user-confirmEmail.' . $exception->reason;
            }
        }

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = $type;
        $flash->message = $this->translator->translate($translationKey);

        $this->flashMessage($flash);
        $this->redirect(':Web:User:Login:default');
    }

    protected function createComponentConfirmForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addSubmit('confirm', 'web-user-confirmEmail.form.submit')
            ->setBtnClass('btn-primary')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-envelope-circle-check');

        $form->onSuccess[] = $this->confirmFormSuccess(...);

        return $form;
    }
}
