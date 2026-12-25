<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Core\AutoLoginService;
use App\Database\EntityManagerDecorator;
use App\Forms\EmailFormControlFactory;
use App\Forms\IconBootstrapForm;
use App\Forms\Mapper\UserFormMapper;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Forms\UsernameFormControlFactory;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AdminUserUpdateResult;
use App\Model\Facade\UserFacade;
use App\UI\Admin\AdminBasePresenter;
use Contributte\Datagrid\Datagrid;
use Contributte\MenuControl\UI\MenuComponent;
use Contributte\MenuControl\UI\MenuComponentFactory;
use Nette\Application\UI\Form;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use stdClass;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;

class EditPresenter extends AdminBasePresenter
{
    private UserEntity $userEntity;

    public function __construct(
        private readonly Translator                 $translator,
        private readonly EntityManagerDecorator     $em,
        private readonly RoleDataGrid               $roleDataGrid,
        private readonly EmailDataGrid              $emailDataGrid,
        private readonly PasswordHistoryGrid        $passwordHistoryGrid,
        private readonly UsernameFormControlFactory $usernameFormControlFactory,
        private readonly EmailFormControlFactory    $emailFormControlFactory,
        private readonly PasswordFormControlFactory $passwordFormControlFactory,
        private readonly UserFacade                 $userFacade,
        private readonly UserFormMapper             $userFormMapper,
        private readonly MenuComponentFactory       $menuFactory,
        private readonly AutoLoginService           $ownSession,
        private readonly OwnPasswordConfirmation    $confirmation,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $uuid) : void
    {
        $userEntity = $this->em
            ->getRepository(UserEntity::class)
            ->findOneBy(
                [
                    'uuid' => $uuid,
                ]
            );

        if ($userEntity === null) {
            $this->error('User not found', IResponse::S404_NotFound);
        }

        $this->userEntity = $userEntity;

        $this->userFormMapper->fill($this['editForm'], $userEntity);
    }

    public function renderDefault(string $uuid) : void
    {
        $this->getTemplate()->userEntity = $this->userEntity;
    }

    public function createComponentEditForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);
        $form->setAjax(true);

        $form->addText('name', 'admin-user-edit.form.name.label')
            ->setRequired('admin-user-edit.form.name.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $form->addText('surname', 'admin-user-edit.form.surname.label')
            ->setRequired('admin-user-edit.form.surname.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $usernameControl = $this->usernameFormControlFactory->create((string) $this->translator->translate('admin-user-edit.form.username.label'));
        $usernameControl->setExcludeUserId($this->userEntity->id);

        $form->addComponent($usernameControl, 'username');

        $emailControl = $this->emailFormControlFactory->create((string) $this->translator->translate('admin-user-edit.form.email.label'));
        $emailControl->setExcludeUserId($this->userEntity->id);

        $form->addComponent($emailControl, 'email');

        $form->addGroup('web-user-changePassword.form.header');

        $passwordControl = $this->passwordFormControlFactory->create((string) $this->translator->translate('admin-user-edit.form.password.label'));
        $passwordControl->setRequired(false);
        $passwordControl->setHistoryUser($this->userEntity);

        $form->addComponent($passwordControl, 'password');

        $form->addPassword('password2', 'admin-user-edit.form.password2.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOmitted()
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock')
            ->addConditionOn($passwordControl, Form::Filled, true)
            ->setRequired('admin-user-edit.form.password2.required')
            ->addRule(
                Form::MinLength,
                (string) $this->translator
                    ->translate('admin-user-edit.form.password2.ruleMinLength', ['minChars' => 8]),
                8,
            )
            ->addRule(Form::Equal, 'admin-user-edit.form.password2.ruleEqual', $passwordControl)
            ->endCondition();

        $form->addCheckbox('isActive', 'admin-user-edit.form.isActive.label');

        $this->confirmation->addTo($form, $this->userEntity);

        $form->addSubmit('send', 'admin-user-edit.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onSuccess[] = $this->editFormSuccess(...);

        return $form;
    }

    public function editFormSuccess(Form $form) : void
    {
        $values = $form->getValues(EditUserValues::class);
        $uuid = $this->getParameter('uuid');

        if (!is_string($uuid)) {
            $this->error('User not found');
        }

        $credentialsChange = $values->password !== '' || $values->email !== $this->userEntity->email;

        if ($credentialsChange && !$this->confirmation->confirms($form, $this->userEntity)) {
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');

            return;
        }

        try {
            // before a new password deletes the "stay logged in" tokens
            $remembered = $this->ownSession->remembered($this);
            $result = $this->userFacade->update($uuid, $values);

            if ($result === AdminUserUpdateResult::LastAdministrator) {
                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = 'danger';
                $flash->message = $this->translator->translate('admin-user-edit.lastAdministrator');

                $this->flashMessage($flash);
                $this->redrawControl('flashes');

                return;
            }

            // the administrator's own password: this device stays signed in
            if ($values->password !== '') {
                $this->ownSession->keepSignedIn($this, $this->userEntity, $remembered);
            }

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'success';
            $flash->message = $this->translator->translate('admin-user-edit.form.submit.success', ['username' => $values->username]);

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
            $this['emailsGrid']->reload();
            $this['passwordHistoryGrid']->reload();
            $this['rolesGrid']->reload();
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

    protected function createComponentRolesGrid() : Datagrid
    {
        return $this->roleDataGrid
            ->setUserEntity($this->userEntity)
            ->create();
    }

    protected function createComponentEmailsGrid() : Datagrid
    {
        return $this->emailDataGrid
            ->setUserEntity($this->userEntity)
            ->create();
    }

    protected function createComponentPasswordHistoryGrid() : Datagrid
    {
        return $this->passwordHistoryGrid
            ->setUserEntity($this->userEntity)
            ->create();
    }

    // bb: the admin layout renders the menu of contributte/menu-control
    protected function createComponentMenu() : MenuComponent
    {
        return $this->menuFactory->create('admin');
    }
}
