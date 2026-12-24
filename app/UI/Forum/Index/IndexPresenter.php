<?php declare(strict_types=1);

namespace App\UI\Forum\Index;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Repository\PostRepository;
use App\Model\Repository\TopicRepository;
use App\Model\Repository\UserRepository;
use App\Model\Security\ForumVisibilityService;
use Doctrine\ORM\QueryBuilder;
use Nette\Application\UI\Presenter;
use Psr\Clock\ClockInterface;

/**
 * Description of IndexPresenter
 *
 * @author rendix2
 */
class IndexPresenter extends Presenter
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly TopicRepository    $topicRepository,
        private readonly PostRepository     $postRepository,
        private readonly UserRepository $userRepository,
        private readonly ForumVisibilityService $visibility,
        private readonly ClockInterface $clock,
    )
    {
        parent::__construct();
    }

    /**
     * renders index page
     */
    public function renderDefault() : void
    {
        $rootCategories = $this->em
            ->getRepository(CategoryEntity::class)
            ->createQueryBuilder('_category')
            ->where('_category.active = :active')
            ->setParameter('active', true)
            ->andWhere('_category.parent IS NULL')
            ->orderBy('_category.sortOrder', 'ASC')
            ->addOrderBy('_category.id', 'ASC')
            ->getQuery()
            ->getResult();

        // a guest: we do not show any new posts
        $last_login_time = $this->getUser()->getIdentity() !== null
            ? $this->getUser()->getIdentity()->getData()['user_last_login_time']
            : $this->clock->now();

        // only the forums the viewer may read (active, of an active category), as the search and the profiles take them
        $viewer = $this->getUser()->isLoggedIn() ? $this->userRepository->find($this->getUser()->getId()) : null;
        $forumIds = $this->visibility->visibleForumIds($viewer);
        $forums = $this->em
            ->getRepository(ForumEntity::class)
            ->createQueryBuilder('_forum')
            ->where('_forum.id IN (:id)')
            ->setParameter('id', $forumIds)
            ->orderBy('_forum.sortOrder', 'ASC')
            ->addOrderBy('_forum.id', 'ASC')
            ->getQuery()
            ->getResult();
        $forumsByCategory = [];

        foreach ($forums as $forum) {
            if ($forum->category === null) {
                continue;
            }

            $forum->hasNewPosts  = count(
                $this->postRepository->findNewerPosts($forum->id, $last_login_time)
            );

            $forum->hasNewTopics = count(
                $this->topicRepository->findNewerTopics($forum->id, $last_login_time)
            );

            $forumsByCategory[$forum->category->id][] = $forum;
        }

        $lastTopic = $this->lastTopic($forumIds);
        $lastPost = $this->lastPost($forumIds);

        $lastUser = $this->userRepository
            ->createQueryBuilder('_user')
            ->orderBy('_user.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        $totalUserCount = $this->userRepository
            ->count();

        $totalTopicCount = $this->totalTopics($forumIds);
        $totalPostCount = $this->totalPosts($forumIds);

        $mostPostUser = $this->postRepository
            ->createQueryBuilder('_p')

            ->select('COUNT(_p.id) AS post_count')
            ->addSelect('_u.id')
            ->addSelect('_u.username')
            ->addSelect('_u.uuid')

            ->innerJoin('_p.user', '_u')

            ->groupBy('_u.id')
            ->orderBy('COUNT(_p.id)', 'DESC')
            ->addOrderBy('_u.id', 'ASC')

            ->setMaxResults(1)

            ->getQuery()
            ->getOneOrNullResult();

        $mostTopicUser = $this->topicRepository
            ->createQueryBuilder('_t')

            ->select('COUNT(_t.id) AS topic_count')
            ->addSelect('_u.id')
            ->addSelect('_u.username')
            ->addSelect('_u.uuid')

            ->innerJoin('_t.user', '_u')

            ->groupBy('_u.id')
            ->orderBy('COUNT(_t.id)', 'DESC')
            ->addOrderBy('_u.id', 'ASC')

            ->setMaxResults(1)

            ->getQuery()
            ->getOneOrNullResult();

        $this->template->mostPostsUser  = $mostPostUser;
        $this->template->mostTopicsUser = $mostTopicUser;
        $this->template->lastTopic      = $lastTopic;
        $this->template->lastUser       = $lastUser;
        $this->template->lastPost       = $lastPost;
        $this->template->totalUsers     = $totalUserCount;
        $this->template->totalPosts     = $totalPostCount;
        $this->template->totalTopics    = $totalTopicCount;

        $this->template->categories = $rootCategories;
        $this->template->forumsByCategory = $forumsByCategory;
    }

    /**
     * @param list<int> $forumIds
     */
    private function lastTopic(array $forumIds) : ?TopicEntity
    {
        if ($forumIds === []) {
            return null;
        }

        return $this->topicsOf($forumIds)
            ->orderBy('_t.id', 'DESC')
            ->setMaxResults(1)

            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param list<int> $forumIds
     */
    private function lastPost(array $forumIds) : ?PostEntity
    {
        if ($forumIds === []) {
            return null;
        }

        return $this->postsOf($forumIds)
            ->orderBy('_p.id', 'DESC')
            ->setMaxResults(1)

            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param list<int> $forumIds
     */
    private function totalTopics(array $forumIds) : int
    {
        if ($forumIds === []) {
            return 0;
        }

        return (int) $this->topicsOf($forumIds)
            ->select('COUNT(_t.id)')

            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @param list<int> $forumIds
     */
    private function totalPosts(array $forumIds) : int
    {
        if ($forumIds === []) {
            return 0;
        }

        return (int) $this->postsOf($forumIds)
            ->select('COUNT(_p.id)')

            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * The topics of the forums, of an active category (as Forum:Topic:View requires).
     *
     * @param non-empty-list<int> $forumIds
     */
    private function topicsOf(array $forumIds) : QueryBuilder
    {
        return $this->topicRepository
            ->createQueryBuilder('_t')

            ->addSelect('_c')
            ->innerJoin('_t.category', '_c')

            ->where('_t.forum IN (:forums)')
            ->setParameter('forums', $forumIds)

            ->andWhere('_c.active = true');
    }

    /**
     * @param non-empty-list<int> $forumIds
     */
    private function postsOf(array $forumIds) : QueryBuilder
    {
        return $this->postRepository
            ->createQueryBuilder('_p')

            ->addSelect('_t')
            ->innerJoin('_p.topic', '_t')

            ->addSelect('_c')
            ->innerJoin('_t.category', '_c')

            ->where('_t.forum IN (:forums)')
            ->setParameter('forums', $forumIds)

            ->andWhere('_c.active = true');
    }
}
