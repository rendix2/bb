<?php declare(strict_types=1);

namespace App\UI\Admin\User\List;

use App\Database\EntityManagerDecorator;
use App\Forms\EmailFormControl;
use App\Forms\EmailFormControlFactory;
use App\Forms\UsernameFormControl;
use App\Forms\UsernameFormControlFactory;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AccountDeletionResult;
use App\Model\Facade\AccountDeletionFacade;
use App\Model\Facade\UserFacade;
use App\Model\Rule\FullNameRule;
use App\Model\Service\UserAvatarService;
use Contributte\Datagrid\Column\Action\Confirmation\CallbackConfirmation;
use Contributte\Datagrid\Datagrid;
use DateTimeImmutable;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\QueryBuilder;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Nette\Localization\Translator;
use stdClass;
use Tracy\Debugger;
use Tracy\ILogger;

class UserDataGrid
{
    private Datagrid $grid;

    public function __construct(
        private readonly EntityManagerDecorator     $em,
        private readonly Translator                 $translator,
        private readonly UsernameFormControlFactory $usernameFormControlFactory,
        private readonly EmailFormControlFactory    $emailFormControlFactory,
        private readonly UserFacade                 $userFacade,
        private readonly AccountDeletionFacade      $accountDeletion,
        private readonly UserAvatarService          $userAvatarService,
        private readonly FullNameRule $fullNameRule,
    )
    {
    }

    public function create() : Datagrid
    {
        // a new grid for every call: this class is a service, a second render must not add the columns again
        $this->grid = new Datagrid();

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
            ->addColumnText('fullName', 'admin-user-list.fullName.name')
            ->setRenderer(
                function (UserEntity $userEntity) : string {
                    return $userEntity->name . ' ' . $userEntity->surname;
                }
            )
            ->setSortable(true)
            ->setSortableCallback(
                function (QueryBuilder $queryBuilder, array $sort) : void {
                    $queryBuilder->orderBy('_user.surname', $sort['fullName'])
                        ->addOrderBy('_user.name', $sort['fullName'])
                        ->addOrderBy('_user.id', 'ASC');
                }
            )
            ->setFilterText()
            ->setCondition(
                function (QueryBuilder $queryBuilder, string $fullName) : void {
                    $queryBuilder->andWhere(
                        $queryBuilder->expr()
                            ->orX(
                                $queryBuilder->expr()->eq('CONTAINS_TEXT(_user.name, :fullName)', 'true'),
                                $queryBuilder->expr()->eq('CONTAINS_TEXT(_user.surname, :fullName)', 'true'),
                                $queryBuilder->expr()->eq('CONTAINS_TEXT(CONCAT(_user.name, \' \', _user.surname), :fullName)', 'true'),
                                $queryBuilder->expr()->eq('CONTAINS_TEXT(CONCAT(_user.surname, \' \', _user.name), :fullName)', 'true'),
                            )
                    )
                        ->setParameter('fullName', $fullName);
                }
            )
            ->setPlaceholder('admin-user-list.fullName.search');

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
            return $userEntity->id !== (string) $this->grid->getPresenter()->getUser()->id;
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

            $container->setDefaults(
                [
                    'fullName' => $userEntity->name . ' ' . $userEntity->surname,
                    'username' => $userEntity->username,
                    'email' => $userEntity->email,
                    'isActive' => (int) $userEntity->isActive,
                ]
            );
        };

        $onSubmitEdit = function (string $uuid, UserInlineEditValues $values) : void {
            $fullName = $this->fullNameRule->split($values->fullName);

            if ($fullName === null) {
                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = 'danger';
                $flash->message = $this->translator->translate('admin-user-list.form.fullName.noSpace');

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');

                return;
            }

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

            if ($userEntity->email !== $values->email) {
                $userEmailEntity = new UserEmailEntity();
                $userEmailEntity->email = $values->email;
                $userEmailEntity->user = $userEntity;

                $userEntity->addUserEmailEntity($userEmailEntity);
            }

            $userEntity->name = $fullName['name'];
            $userEntity->surname = $fullName['surname'];
            $userEntity->username = $values->username;
            $userEntity->email = $values->email;
            $userEntity->isActive = $values->isActive;
            $userEntity->updatedAt = new DateTimeImmutable();

            try {
                $this->em->persist($userEntity);
                $this->em->flush();

                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = 'success';
                $flash->message = $this->translator->translate('admin-user-list.edit.success', ['username' => $userEntity->username]);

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

        $inlineEdit->onControlAdd[] = function (Container $container) : void {
            $uuid = $this->grid->getPresenter()->getHttpRequest()->getPost('inline_edit')['_id'] ?? null;
            $userId = null;

            if ($uuid !== null) {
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

            $container->addText('fullName')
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
                ->setPrompt('select');
        };

        $inlineEdit->onSetDefaults[] = $setDefaultsCallback;
        $inlineEdit->onSubmit[] = $onSubmitEdit;
    }
}
