<?php declare(strict_types=1);

namespace App\UI\Admin\Role\Edit;

use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\RoleEntity;
use App\Model\Enum\AdminRoleResult;
use App\Model\Facade\AdminRoleRenameFacade;
use App\UI\Admin\AdminBasePresenter;
use Contributte\FormsBootstrap\BootstrapForm;
use Contributte\MenuControl\UI\MenuComponent;
use Contributte\MenuControl\UI\MenuComponentFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nette\Application\UI\Form;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use stdClass;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * class EditPresenter
 *
 * @package App\UI\Admin\Role\Edit
 */
class EditPresenter extends AdminBasePresenter
{
    private RoleEntity $roleEntity;

    public function __construct(
        private readonly Translator                 $translator,
        private readonly EntityManagerDecorator     $em,
        private readonly MenuComponentFactory       $menuFactory,
        private readonly AdminRoleRenameFacade      $renameFacade,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $id) : void
    {
        $roleEntity = $this->em
            ->getRepository(RoleEntity::class)
            ->findOneBy(
                [
                    'id' => $id,
                ]
            );

        if ($roleEntity === null) {
            $this->error('Role not found', IResponse::S404_NotFound);
        }

        $this->roleEntity = $roleEntity;

        $this['editForm']->setDefaults(
            [
                'name' => $roleEntity->name,
            ]
        );
    }

    public function renderDefault(string $id) : void
    {
        $this->template->roleEntity = $this->roleEntity;
    }

    public function createComponentEditForm() : BootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);
        $form->setAjax(true);

        $form->addText('name', 'admin-role-edit.form.name.label')
            ->setRequired('admin-role-edit.form.name.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-user-tag');

        $form->addSubmit('send', 'admin-role-edit.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onSuccess[] = $this->editFormSuccess(...);

        return $form;
    }

    public function editFormSuccess(Form $form) : void
    {
        $values = $form->getValues(EditRoleValues::class);

        $roleEntity = $this->em
            ->getRepository(RoleEntity::class)
            ->findOneBy(
                [
                    'id' => $this->getParameter('id'),
                ]
            );

        if ($roleEntity === null) {
            $this->error('Role not found');
        }

        try {
            $result = $this->renameFacade->rename($roleEntity, $values);

            // without the role Admin nobody is an administrator: it keeps its name
            if ($result === AdminRoleResult::Protected) {
                $form->addError('admin-role-edit.adminRole');
                $this->redrawControl('editFormWrapper');
                $this->redrawControl('editForm');

                return;
            }

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'success';
            $flash->message = $this->translator->translate('admin-role-edit.form.submit.success', ['name' => $values->name]);

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
        } catch (UniqueConstraintViolationException) {
            $form->addError('admin-role-edit.form.name.exists');
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
        } catch (Throwable $exception) {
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
