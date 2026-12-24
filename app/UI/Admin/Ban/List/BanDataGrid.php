<?php declare(strict_types=1);

namespace App\UI\Admin\Ban\List;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\BanEntity;
use App\UI\Grid\SecuredDatagrid;
use Contributte\Datagrid\Datagrid;
use Doctrine\ORM\QueryBuilder;
use Nette\Localization\Translator;
use Psr\Clock\ClockInterface;

/**
 * The bans of the administration, the newest first: edit and lift are pages, the grid changes nothing.
 */
class BanDataGrid
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly Translator $translator,
        private readonly ClockInterface $clock,
    )
    {
    }

    public function create() : Datagrid
    {
        $now = $this->clock->now();
        $grid = new SecuredDatagrid();
        $grid->setPrimaryKey('id');
        $grid->setDefaultPerPage(20);
        $grid->setTranslator($this->translator);
        $grid->setDataSource(
            $this->em
                ->getRepository(BanEntity::class)
                ->createQueryBuilder('_b')
                ->select('_b', '_u')
                ->leftJoin('_b.user', '_u'),
        );
        $grid->setDefaultSort(['createdAt' => 'DESC']);

        $grid->addColumnText('target', 'admin-ban-list.target')
            ->setRenderer(
                function (BanEntity $ban) : string {
                    return implode(
                        ', ',
                        array_filter([$ban->user?->username, $ban->email, $ban->ipAddress], static fn (?string $part) : bool => $part !== null)
                    );
                }
            );
        $grid->addColumnText('scope', 'admin-ban-list.scope')
            ->setRenderer(
                function (BanEntity $ban) : string {
                    return $this->translator
                        ->translate(
                            $ban->scope
                                ->translationKey(),
                        );
                },
            );
        $grid->addColumnText('reason', 'admin-ban-list.reason');
        $grid->addColumnDateTime('expiresAt', 'admin-ban-list.expiresAt')
            ->setFormat('j. n. Y H:i')
            ->setReplacement(
                [
                    '' => $this->translator
                        ->translate('admin-ban-list.forever')],
            );
        $grid->addColumnText('state', 'admin-ban-list.state')
            ->setRenderer(
                fn (BanEntity $ban) : string => $this->translator->translate($ban->isActive($now) ? 'admin-ban-list.active' : 'admin-ban-list.expired')
            );
        $grid->addColumnDateTime('createdAt', 'admin-ban-list.createdAt')
            ->setFormat('j. n. Y H:i')
            ->setSortable()
            ->setSortableCallback(
                static function (QueryBuilder $queryBuilder, array $sort) : void {
                    // the id decides between rows with the same value, otherwise the pages of the grid are not stable
                    $queryBuilder->orderBy('_b.createdAt', $sort['createdAt'] === 'DESC' ? 'DESC' : 'ASC')
                        ->addOrderBy('_b.id', 'ASC');
                }
            );

        $grid->addAction('edit', 'admin-ban-list.edit', ':Admin:Ban:Edit:default')
            ->setIcon('edit')
            ->setClass('btn btn-xs btn-outline-primary ban-edit-link');
        $grid->addAction('delete', 'admin-ban-list.delete', ':Admin:Ban:Delete:default')
            ->setIcon('trash')
            ->setClass('btn btn-xs btn-outline-danger ban-delete-link');

        return $grid;
    }
}
