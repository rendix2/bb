<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Entity\ForumEntity;
use Doctrine\ORM\EntityRepository;

/**
 * class ForumRepository
 *
 * @package App\Model\Repository
 * @extends EntityRepository<ForumEntity>
 */
class ForumRepository extends EntityRepository
{
    /**
     * @return list<ForumEntity>
     */
    public function findByCategoryId(int $id) : array
    {
        return $this->findBy(
            [
                'category' => $id,
            ]
        );
    }

    /**
     * @return list<ForumEntity>
     */
    public function findByParentId(int $id) : array
    {
        return $this->findBy(
            [
                'parent' => $id,
            ]
        );
    }

    /**
     * @return array<int, string>
     */
    public function findPairs() : array
    {
        return $this->createQueryBuilder('_f')
            ->select('_f.id')
            ->addSelect('_f.name')

            ->getQuery()
            ->getArrayResult();
    }
}
