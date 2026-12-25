<?php declare(strict_types=1);

namespace App\UI\Admin\User\List;

use App\Database\EntityManagerDecorator;
use App\Forms\EmailFormControl;
use App\Forms\EmailFormControlFactory;
use App\Forms\Mapper\UserInlineFormMapper;
use App\Forms\UsernameFormControl;
use App\Forms\UsernameFormControlFactory;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AccountDeletionResult;
use App\Model\Enum\AdminUserUpdateResult;
use App\Model\Facade\AccountDeletionFacade;
use App\Model\Facade\UserFacade;
use App\Model\Rule\OwnAccountRule;
use App\Model\Service\UserAvatarService;
use App\UI\Admin\User\Edit\OwnPasswordConfirmation;
use App\UI\Grid\SecuredDatagrid;
use Contributte\Datagrid\Column\Action\Confirmation\CallbackConfirmation;
use Contributte\Datagrid\Datagrid;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\QueryBuilder;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Nette\Localization\Translator;
use Ramsey\Uuid\Uuid;
use stdClass;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;

class UserDataGrid
{
    private Datagrid $grid;

    public function __construct(
        private readonly OwnPasswordConfirmation $confirmation,
        private readonly EntityManagerDecorator     $em,
        private readonly Translator                 $translator,
        private readonly UsernameFormControlFactory $usernameFormControlFactory,
        private readonly EmailFormControlFactory    $emailFormControlFactory,
        private readonly UserFacade                 $userFacade,
        private readonly AccountDeletionFacade      $accountDeletion,
        private readonly UserAvatarService          $userAvatarService,
        private readonly UserInlineFormMapper $mapper,
        private readonly OwnAccountRule             $ownAccountRule,
    )
    {
    }

    public function create() : Datagrid
    {
        // a new grid for every call: this class is a service, a second render must not add the columns again
        $this->grid = new SecuredDatagrid();

        $this->createColumns();
        $this->createActions();
        $this->createInlineEdit();

        return $this->grid;
    }

    private function createDataSource() : QueryBuilder
    {
        return $this->em
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_user');
    }

    private function createColumns() : void
    {
        $this->grid->setPrimaryKey('uuid');
        $this->grid->setDefaultPerPage(10);
        $this->grid->setTranslator($this->translator);
        $this->grid->setColumnsHideable();
        $this->grid->setDataSource($this->createDataSource());
        // as web-project: without it the rows go by the primary key of the grid, a random uuid
        $this->grid->setDefaultSort(['id' => 'ASC']);

        $this->grid
            ->addColumnNumber('id', 'admin-user-list.id.name')
            ->setDefaultHide(true)
            ->setSortable(true)
            ->setFilterText()
            ->setPlaceholder('admin-user-list.id.search');

        $this->grid
            ->addColumnText('name', 'admin-user-list.name.name')
            ->setSortable(true)
            ->setFilterText()
            ->setCondition(
                function (QueryBuilder $queryBuilder, mixed $name) : void {
                    $queryBuilder->andWhere('CONTAINS_TEXT(_user.name, :name) = true')
                        ->setParameter('name', $name);
                }
            )
            ->setPlaceholder('admin-user-list.name.search');

        $this->grid
            ->addColumnText('surname', 'admin-user-list.surname.name')
            ->setSortable(true)
            ->setFilterText()
            ->setCondition(
                function (QueryBuilder $queryBuilder, mixed $surname) : void {
                    $queryBuilder->andWhere('CONTAINS_TEXT(_user.surname, :surname) = true')
                        ->setParameter('surname', $surname);
                }
            )
            ->setPlaceholder('admin-user-list.surname.search');

        $this->grid
            ->addColumnText('username', 'admin-user-list.userName.name')
            ->setSortable(true)
            ->setFilterText()
            ->setPlaceholder('admin-user-list.userName.search');

        $this->grid
            ->addColumnText('email', 'admin-user-list.email.name')
            ->setSortable(true)
            ->setFilterText()
            ->setPlaceholder('admin-user-list.email.search');

        $this->grid
            ->addColumnText('isActive', 'admin-user-list.isActive.name')
            ->setSortable()
            ->setSortableCallback(
                static function (QueryBuilder $queryBuilder, array $sort) : void {
                    // the id decides between rows with the same value, otherwise the pages of the grid are not stable
                    $queryBuilder->orderBy('_user.isActive', $sort['isActive'] === 'DESC' ? 'DESC' : 'ASC')
                        ->addOrderBy('_user.id', 'ASC');
                }
            )
            ->setReplacement(
                [
                    0 => $this->translator->translate('messages.no'),
                    1 => $this->translator->translate('messages.yes'),
                ]
            )
            ->setFilterSelect(
                [
                    0 => $this->translator->translate('messages.no'),
                    1 => $this->translator->translate('messages.yes'),
                ]
            )
            ->setPrompt(
                (string) $this->translator
                    ->translate('messages.select'),
            );
    }

    private function createActions() : void
    {
        $this->grid
            ->addAction('edit', 'admin-user-list.edit.name', ':Admin:User:Edit:default')
            ->setTitle('admin-user-list.edit.title')
            ->setIcon('edit');

        $onClick = function (string $uuid) : void {
            /**
             * @var ?UserEntity $userEntity
             */
            $userEntity = $this->em
                ->getRepository(UserEntity::class)
                ->findOneBy(
                    [
                        'uuid' => $uuid,
                    ]
                );

            if ($userEntity === null) {
                $this->grid->getPresenter()->error('user not found');
            }

            try {
                // the same facade as the deleting of the own account in the template: it also removes what only names the account by e-mail or user name
                // bb: the avatar is read BEFORE the account is gone, its files go from the disk only when it was deleted
                $avatar = $userEntity->avatar;
                $result = $this->accountDeletion->delete($userEntity);

                if ($result === AccountDeletionResult::LastAdministrator) {
                    $flash = new stdClass();
                    $flash->place = 'general';
                    $flash->type = 'danger';
                    $flash->message = $this->translator->translate('admin-user-edit.lastAdministrator');

                    $this->grid->getPresenter()->flashMessage($flash);
                    $this->grid->getPresenter()->redrawControl('flashes');

                    return;
                }

                $this->userAvatarService->removeFiles($avatar);

                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = 'success';
                $flash->message = $this->translator->translate('admin-user-list.delete.success', ['username' => $userEntity->username]);

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');

                $this->grid->reload();
            } catch (DbalException $exception) {
                // the text of the exception goes to the log, the user gets a translated message
                Debugger::log($exception, ILogger::EXCEPTION);
                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = 'danger';
                $flash->message = $this->translator->translate('messages.operationFailed');

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');
            }
        };

        $this->grid
            ->addActionCallback('delete', 'admin-user-list.delete.name')
            ->setConfirmation(
                new CallbackConfirmation(
                    function (UserEntity $userEntity) : string {
                        return 'Are you sure that you want to delete User#' . $userEntity->id . ' with username ' . $userEntity->username . '?';
                    }
                )
            )
            ->setClass('btn btn-xs btn-default btn-danger btn-block ajax')
            ->setTitle('admin-user-list.delete.title')
            ->setIcon('trash')
            ->onClick[] = $onClick;

        $allowDelete = function (UserEntity $userEntity) : bool {
            // bb: the id of the identity, there is no SignedInUser service
            $signedInUserId = $this->grid->getPresenter()->getUser()->getId();

            return !$this->ownAccountRule->isOwnAccount($userEntity->id, $signedInUserId === null ? null : (int) $signedInUserId);
        };

        $this->grid->allowRowsAction('delete', $allowDelete);
    }

    private function createInlineEdit() : void
    {
        $inlineEdit = $this->grid
            ->addInlineEdit()
            ->setText(
                (string) $this->translator
                    ->translate('admin-user-list.edit.inline.name'),
            )
            ->setTitle('admin-user-list.edit.inline.title');

        $setDefaultsCallback = function (Container $container, UserEntity $userEntity) : void {
            $username = $container->getComponent('username');
            assert($username instanceof UsernameFormControl);
            $username->setExcludeUserId($userEntity->id);

            $email = $container->getComponent('email');
            assert($email instanceof EmailFormControl);
            $email->setExcludeUserId($userEntity->id);

            $this->mapper->fill($container, $userEntity);
        };

        $onSubmitEdit = function (string $uuid, UserInlineEditValues $values) : void {
            $edit = $this->mapper->edit($values);

            // bb: the quick edit cannot ask for the current password, so it leaves the own e-mail alone
            $edited = $this->em->getRepository(UserEntity::class)->findOneByUuid($uuid);

            if ($edited !== null && $edit->email !== $edited->email && $this->confirmation->isOwn($edited)) {
                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = 'danger';
                $flash->message = $this->translator->translate('admin-user-list.edit.ownEmail');

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');

                return;
            }

            try {
                $result = $this->userFacade->update($uuid, $edit);
            } catch (Throwable $exception) {
                // the text of the exception goes to the log, the user gets a translated message
                Debugger::log($exception, ILogger::EXCEPTION);
                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = 'danger';
                $flash->message = $this->translator->translate('messages.operationFailed');

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');

                return;
            }

            if ($result === AdminUserUpdateResult::LastAdministrator) {
                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = 'danger';
                $flash->message = $this->translator->translate('admin-user-edit.lastAdministrator');

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');

                return;
            }

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'success';
            $flash->message = $this->translator->translate('admin-user-list.edit.success', ['username' => $edit->username]);

            $this->grid->getPresenter()->flashMessage($flash);
            $this->grid->getPresenter()->redrawControl('flashes');
            $this->grid->reload();
        };

        $inlineEdit->onControlAdd[] = function (Container $container) : void {
            $inlineEditPost = $this->grid->getPresenter()->getHttpRequest()->getPost('inline_edit');
            $uuid = is_array($inlineEditPost) ? ($inlineEditPost['_id'] ?? null) : null;
            $userId = null;

            // straight from the request: a malformed uuid never reaches Doctrine (ValueNotConvertible, a 500); SecuredDatagrid
            // answers the submit with a 404 right after the form is built
            if (is_string($uuid) && Uuid::isValid($uuid)) {
                $user = $this->em
                    ->getRepository(UserEntity::class)
                    ->findOneBy(
                        [
                            'uuid' => $uuid,
                        ]
                    );

                if ($user !== null) {
                    $userId = $user->id;
                }
            }

            $username = $this->usernameFormControlFactory->create('Username');
            $email = $this->emailFormControlFactory->create('Email');

            if ($userId !== null) {
                $username->setExcludeUserId($userId);
            }

            if ($userId !== null) {
                $email->setExcludeUserId($userId);
            }

            $container->setMappedType(UserInlineEditValues::class);

            $container->addText('name')
                ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
                ->setRequired();

            $container->addText('surname')
                ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
                ->setRequired();

            $container->addComponent($username, 'username');
            $container->addComponent($email, 'email');

            $container->addSelect(
                'isActive',
                items: [
                    0 => 'no',
                    1 => 'yes',
                ],
            )
                ->setPrompt('select')
                // the empty prompt is no answer: it is `null`, which the values object refuses (a 500)
                ->setRequired();
        };

        $inlineEdit->onSetDefaults[] = $setDefaultsCallback;
        $inlineEdit->onSubmit[] = $onSubmitEdit;
    }
}
