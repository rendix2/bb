<?php declare(strict_types=1);

namespace App\UI\Admin\Role\Create;

use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\RoleEntity;
use App\UI\Admin\AdminBasePresenter;
use Contributte\FormsBootstrap\BootstrapForm;
use Contributte\MenuControl\UI\MenuComponent;
use Contributte\MenuControl\UI\MenuComponentFactory;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nette\Application\UI\Form;
use Nette\Localization\Translator;
use Psr\Clock\ClockInterface;
use stdClass;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * class CreatePresenter
 *
 * @package App\UI\Admin\Role\Create
 */
class CreatePresenter extends AdminBasePresenter
{
    public function __construct(
        private readonly Translator                 $translator,
        private readonly EntityManagerDecorator     $em,
        private readonly MenuComponentFactory       $menuFactory,
        private readonly ClockInterface $clock,
    )
    {
        parent::__construct();
    }

    public function createComponentCreateForm() : BootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);
        $form->setAjax(true);

        $form->addText('name', 'admin-role-edit.form.name.label')
            ->setRequired('admin-role-edit.form.name.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-user-tag');

        $form->addSubmit('send', 'admin-role-create.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-plus');

        $form->onSuccess[] = $this->createFormSuccess(...);

        return $form;
    }

    public function createFormSuccess(Form $form) : void
    {
        $values = $form->getValues(CreateRoleValues::class);

        $roleEntity = new RoleEntity($this->clock->now());
        $roleEntity->name = $values->name;

        try {
            $this->em->persist($roleEntity);
            $this->em->flush();

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'success';
            $flash->message = $this->translator->translate('admin-role-create.form.submit.success', ['name' => $values->name]);

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
            //$this->redirect('this');
        } catch (UniqueConstraintViolationException) {
            $form->addError('admin-role-edit.form.name.exists');
            $this->redrawControl();
        } catch (DbalException $exception) {
            // the text of the exception goes to the log, the user gets a translated message
            Debugger::log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'danger';
            $flash->message = $this->translator->translate('messages.operationFailed');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
    }

    protected function createComponentMenu() : MenuComponent
    {
        return $this->menuFactory->create('admin');
    }
}
