<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Entity\ForumEntity;
use App\Model\Entity\TopicEntity;
use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;
use Nette\Utils\DateTime;

/**
 * class TopicRepository
 *
 * @package App\Model\Repository
 * @extends EntityRepository<TopicEntity>
 */
class TopicRepository extends EntityRepository
{
    /**
     * One page of the topics of a forum with their author, number of posts and time of the last post; the topic with the
     * newest post first (a topic without posts by its creation).
     *
     * @return list<array{topic: TopicEntity, postCount: int, lastPostAt: DateTimeImmutable}>
     */
    public function findPageOfForum(ForumEntity $forum, int $offset, int $limit) : array
    {
        $rows = $this->createQueryBuilder('_t')
            ->select('_t', '_u')
            ->addSelect('COUNT(_p.id) AS postCount')
            ->addSelect('COALESCE(MAX(_p.createdAt), _t.createdAt) AS lastPostAt')
            ->innerJoin('_t.user', '_u')
            ->leftJoin('_t.posts', '_p')
            ->where('_t.forum = :forum')
            ->setParameter('forum', $forum)
            ->groupBy('_t.id')
            ->addGroupBy('_u.id')
            ->orderBy('lastPostAt', 'DESC')
            ->addOrderBy('_t.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $page = [];

        foreach ($rows as $row) {
            $page[] = [
                'topic' => $row[0],
                'postCount' => $row['postCount'],
                'lastPostAt' => DateTimeImmutable::createFromInterface(DateTime::from($row['lastPostAt'])),
            ];
        }

        return $page;
    }

    /**
     * @return list<TopicEntity>
     */
    public function findNewerTopics(int $forum_id, \DateTimeImmutable $topic_time) : array
    {
        return $this->createQueryBuilder('_t')

            ->where('_t.forum = :forum')
            ->setParameter('forum', $forum_id)

            ->andWhere('_t.createdAt > :createdAt')
            ->setParameter('createdAt', $topic_time)

            ->getQuery()
            ->getResult();
    }
}
