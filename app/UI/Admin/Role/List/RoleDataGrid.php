<?php declare(strict_types=1);

namespace App\UI\Admin\Role\List;

use App\Database\EntityManagerDecorator;
use App\Forms\Mapper\RoleFormMapper;
use App\Model\Entity\RoleEntity;
use App\Model\Enum\AdminRoleResult;
use App\Model\Facade\AdminRoleDeleteFacade;
use App\Model\Facade\AdminRoleRenameFacade;
use App\Model\Rule\ProtectedRoleRule;
use App\UI\Grid\SecuredDatagrid;
use Contributte\Datagrid\Column\Action\Confirmation\CallbackConfirmation;
use Contributte\Datagrid\Datagrid;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\QueryBuilder;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Nette\Localization\Translator;
use stdClass;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * class RoleGrid
 *
 * @package App\UI\Admin\Role\List
 */
class RoleDataGrid
{
    private Datagrid $grid;

    public function __construct(
        private readonly EntityManagerDecorator     $em,
        private readonly Translator                 $translator,
        private readonly AdminRoleDeleteFacade      $deleteFacade,
        private readonly AdminRoleRenameFacade      $renameFacade,
        private readonly ProtectedRoleRule          $protectedRoles,
        private readonly RoleFormMapper             $mapper,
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
            ->getRepository(RoleEntity::class)
            ->createQueryBuilder('_role');
    }

    private function createColumns() : void
    {
        $this->grid->setPrimaryKey('id');
        $this->grid->setDefaultPerPage(10);
        $this->grid->setTranslator($this->translator);
        $this->grid->setColumnsHideable();
        $this->grid->setDataSource($this->createDataSource());

        $this->grid
            ->addColumnNumber('id', 'admin-role-list.id.name')
            ->setDefaultHide(true)
            ->setSortable(true)
            ->setFilterText()
            ->setPlaceholder('admin-role-list.id.search');

        $this->grid
            ->addColumnText('name', 'admin-role-list.name.name')
            ->setRenderer(
                function (RoleEntity $roleEntity) : string {
                    return $roleEntity->name;
                }
            )
            ->setSortable(true)
            ->setSortableCallback(
                function (QueryBuilder $queryBuilder, array $sort) : void {
                    $queryBuilder->orderBy('_role.name', $sort['name'])
                        ->addOrderBy('_role.id', 'ASC');
                }
            )
            ->setFilterText()
            ->setCondition(
                function (QueryBuilder $queryBuilder, string $name) : void {
                    $queryBuilder->andWhere('CONTAINS_TEXT(_role.name, :roleName) = true')
                        ->setParameter('roleName', $name);
                }
            )
            ->setPlaceholder('admin-role-list.name.search');
    }

    private function createActions() : void
    {
        $this->grid
            ->addAction('edit', 'admin-role-list.edit.name', ':Admin:Role:Edit:default')
            ->setTitle('admin-role-list.edit.title')
            ->setIcon('edit');

        $onClick = function (string $id) : void {
            /**
             * @var ?RoleEntity $roleEntity
             */
            $roleEntity = $this->em
                ->getRepository(RoleEntity::class)
                ->findOneBy(
                    [
                        'id' => $id,
                    ]
                );

            if ($roleEntity === null) {
                $this->grid->getPresenter()->error('Role not found');
            }

            try {
                $result = $this->deleteFacade->delete($roleEntity);

                if ($result === AdminRoleResult::Protected) {
                    $flash = new stdClass();
                    $flash->place = 'general';
                    $flash->type = 'danger';
                    $flash->message = $this->translator->translate('messages.operationFailed');

                    $this->grid->getPresenter()->flashMessage($flash);
                    $this->grid->getPresenter()->redrawControl('flashes');

                    return;
                }

                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = 'success';
                $flash->message = $this->translator->translate('admin-role-list.delete.success', ['name' => $roleEntity->name]);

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
            ->addActionCallback('delete', 'admin-role-list.delete.name')
            ->setConfirmation(
                new CallbackConfirmation(
                    function (RoleEntity $roleEntity) : string {
                        return 'Are you sure that you want to delete Role#' . $roleEntity->id . ' with name ' . $roleEntity->name . '?';
                    }
                )
            )
            ->setClass('btn btn-xs btn-default btn-danger btn-block ajax')
            ->setTitle('admin-role-list.delete.title')
            ->setIcon('trash')
            ->onClick[] = $onClick;

        // without the role Admin nobody is an administrator: it stays, under its name
        $this->grid->allowRowsAction('delete', fn (RoleEntity $roleEntity) : bool => !$this->protectedRoles->isProtected($roleEntity->name));
    }

    private function createInlineEdit() : void
    {
        $inlineEdit = $this->grid
            ->addInlineEdit()
            ->setText(
                (string) $this->translator
                    ->translate('admin-role-list.edit.inline.name'),
            )
            ->setTitle('admin-role-list.edit.inline.title');

        $setDefaultsCallback = function (Container $container, RoleEntity $roleEntity) : void {
            $this->mapper->fill($container, $roleEntity);
        };

        $onSubmitEdit = function (string $id, RoleInlineEditValues $values) : void {
            /**
             * @var ?RoleEntity $roleEntity
             */
            $roleEntity = $this->em
                ->getRepository(RoleEntity::class)
                ->findOneBy(
                    [
                        'id' => $id,
                    ]
                );

            if ($roleEntity === null) {
                $this->grid->getPresenter()->error('Role not found');
            }

            try {
                $result = $this->renameFacade->rename($roleEntity, $this->mapper->edit($values));

                if ($result === AdminRoleResult::Protected) {
                    $flash = new stdClass();
                    $flash->place = 'general';
                    $flash->type = 'danger';
                    $flash->message = $this->translator->translate('admin-role-edit.adminRole');

                    $this->grid->getPresenter()->flashMessage($flash);
                    $this->grid->getPresenter()->redrawControl('flashes');

                    return;
                }

                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = 'success';
                $flash->message = $this->translator->translate('admin-role-list.edit.success', ['name' => $roleEntity->name]);

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');
                //$this->grid->redrawItem($id);
                ///$this->grid->reload();
            } catch (UniqueConstraintViolationException) {
                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = 'danger';
                $flash->message = $this->translator->translate('admin-role-edit.form.name.exists');

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');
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
            $container->setMappedType(RoleInlineEditValues::class);

            $container->addText('name')
                ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
                ->setRequired();
        };

        $this->grid->allowRowsInlineEdit(fn (RoleEntity $roleEntity) : bool => !$this->protectedRoles->isProtected($roleEntity->name));

        $inlineEdit->onSetDefaults[] = $setDefaultsCallback;
        $inlineEdit->onSubmit[] = $onSubmitEdit;
    }
}
