<?php declare(strict_types=1);

namespace App\UI\Web\User\Activation;

use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Facade\UserFacade;
use App\Model\Service\ActivationException;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use SensitiveParameter;
use stdClass;

/**
 * The link of the registration mail. Opening it changes nothing (a mail scanner opens every link, and a GET must not change a
 * state): the account is activated by the button, a POST of the form.
 */
class ActivationPresenter extends Presenter
{
    public function __construct(
        private readonly UserFacade $userFacade,
        private readonly Translator $translator,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $userId, #[SensitiveParameter] string $key) : void
    {
        // the parameters are required, the form reads them
    }

    public function activateFormSuccess() : void
    {
        $userId = $this->getParameter('userId');
        $key = $this->getParameter('key');
        $translationKey = 'web-user-activation.invalid';
        $type = 'danger';

        if (is_string($userId) && is_string($key)) {
            try {
                $this->userFacade->activate($userId, $key);
                $translationKey = 'web-user-activation.success';
                $type = 'success';
            } catch (ActivationException) {
                // the message of the invalid link
            }
        }

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = $type;
        $flash->message = $this->translator->translate($translationKey);

        $this->flashMessage($flash);
        $this->redirect(':Web:User:Login:default');
    }

    protected function createComponentActivateForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addSubmit('activate', 'web-user-activation.form.submit')
            ->setBtnClass('btn-success')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-user-check');

        $form->onSuccess[] = $this->activateFormSuccess(...);

        return $form;
    }
}
