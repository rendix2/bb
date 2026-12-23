<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RankEntity;
use App\Model\Entity\UserEntity;
use App\Model\Rule\UserRankRule;

/**
 * The rank shown at a user: his special rank (given by the admin), else the rank of his post count.
 */
class UserRankService
{
    /**
     * Ranks by the post count, the highest minimum first (loaded once per request).
     *
     * @var list<RankEntity>|null
     */
    private ?array $ranksByPosts;

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly UserRankRule $userRankRule,
    )
    {
        $this->ranksByPosts = null;
    }

    public function rankOf(UserEntity $user, int $postCount) : ?RankEntity
    {
        return $this->userRankRule->rankOf($user->rank, $postCount, fn () : array => $this->ranksByPosts());
    }

    /**
     * @return list<RankEntity>
     */
    private function ranksByPosts() : array
    {
        if ($this->ranksByPosts === null) {
            $this->ranksByPosts = $this->em
                ->getRepository(RankEntity::class)
                ->createQueryBuilder('_r')
                ->where('_r.minPosts IS NOT NULL')
                ->orderBy('_r.minPosts', 'DESC')
                ->addOrderBy('_r.id', 'ASC')
                ->getQuery()
                ->getResult();
        }

        return $this->ranksByPosts;
    }
}
