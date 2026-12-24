<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\PostEntity;
use App\Model\Entity\ReportEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\ForumPrivilege;
use App\Model\Enum\MessageTextProblem;
use App\Model\Enum\ReportHandlingProblem;
use App\Model\Enum\ReportStatus;
use App\Model\Rule\MessageTextRule;
use App\Model\Rule\ReportHandlingRule;
use App\Model\Security\ForumPermissionService;
use App\Settings\SiteUrl;
use Contributte\Translation\Translator;
use Doctrine\ORM\QueryBuilder;
use Nette\Application\LinkGenerator;
use Nette\Utils\Strings;
use Psr\Clock\ClockInterface;

/**
 * A logged-in user reports a post he can see (not his own) to the moderators, once per post (also guarded by the unique
 * index of the table report). The moderators of the forum of the post (and the admin) handle it (slice 6): resolved or
 * rejected with a note only for the moderators; the reporter gets a private message from the moderator in his own language.
 */
class ReportService
{
    public const int TEXT_MAX_LENGTH = 5000;

    public const string ERROR_OWN = 'forum-report.error.own';
    public const string ERROR_ALREADY = 'forum-report.error.already';
    public const string ERROR_EMPTY = 'forum-report.error.empty';
    public const string ERROR_TOO_LONG = 'forum-report.error.tooLong';
    public const string ERROR_HANDLED = 'forum-report.error.handled';
    public const string ERROR_STATUS = 'forum-report.error.status';
    public const string ERROR_NOTE_TOO_LONG = 'forum-report.error.noteTooLong';

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ForumPermissionService $permissions,
        private readonly PrivateMessageService $privateMessages,
        private readonly Translator $translator,
        private readonly LinkGenerator $linkGenerator,
        private readonly SiteUrl $siteUrl,
        private readonly ReportHandlingRule $reportHandlingRule,
        private readonly ClockInterface $clock,
        private readonly MessageTextRule $messageTextRule,
    )
    {
    }

    /**
     * May the user report the post at all (the link and the page; "once" is checked separately)?
     */
    public function mayReport(?UserEntity $user, PostEntity $post) : bool
    {
        return $user !== null
            && $post->user->id !== $user->id
            && $this->permissions->isAllowed($user, $post, ForumPrivilege::VIEW);
    }

    public function hasReported(?UserEntity $user, PostEntity $post) : bool
    {
        return $user !== null && $this->em
            ->getRepository(ReportEntity::class)
            ->count(
                [
                    'user' => $user,
                    'post' => $post,
                ],
            ) > 0;
    }

    public function report(UserEntity $user, PostEntity $post, string $text, string $ipAddress) : ReportEntity
    {
        if (!$this->permissions->isAllowed($user, $post, ForumPrivilege::VIEW)) {
            throw new PostWriteException(PostWriteService::ERROR_NOT_ALLOWED);
        }

        if ($post->user->id === $user->id) {
            throw new PostWriteException(self::ERROR_OWN);
        }

        $text = Strings::trim($text);

        $problem = $this->messageTextRule->problemOf($text, null, self::TEXT_MAX_LENGTH);

        if ($problem !== null) {
            throw new PostWriteException(
                match ($problem) {
                    MessageTextProblem::TooShort => self::ERROR_EMPTY,
                    MessageTextProblem::TooLong => self::ERROR_TOO_LONG,
                },
            );
        }

        if ($this->hasReported($user, $post)) {
            throw new PostWriteException(self::ERROR_ALREADY);
        }

        $report = new ReportEntity($this->clock->now());
        $report->user = $user;
        $report->post = $post;
        $report->topic = $post->topic;
        $report->reportText = $text;
        $report->ipAddress = $ipAddress;

        $this->em->persist($report);
        $this->em->flush();

        return $report;
    }

    /**
     * May the user handle the report (a moderator of the forum of the reported post, the admin)?
     */
    public function mayHandle(?UserEntity $user, ReportEntity $report) : bool
    {
        return $user !== null && $this->permissions->isAllowed($user, $report->topic->forum, ForumPrivilege::MODERATE);
    }

    /**
     * Does the user moderate any forum (the link to the reports in the layout, the page)?
     */
    public function isModerator(UserEntity $user) : bool
    {
        return $this->permissions->moderatedForumIds($user) !== [];
    }

    /**
     * Open (or handled) reports of the forums the moderator moderates, the newest first (handled: the last handled first).
     *
     * @return list<ReportEntity>
     */
    public function reportsFor(UserEntity $moderator, bool $open, int $offset, int $limit) : array
    {
        $forumIds = $this->permissions->moderatedForumIds($moderator);

        if ($forumIds === []) {
            return [];
        }

        /** @var list<ReportEntity> $result */
        $result = $this->reportsQuery($forumIds, $open)
            ->select('_r', '_p', '_t', '_f', '_u')
            ->innerJoin('_r.post', '_p')
            ->innerJoin('_t.forum', '_f')
            ->innerJoin('_r.user', '_u')
            ->orderBy($open ? '_r.createdAt' : '_r.handledAt', 'DESC')
            ->addOrderBy('_r.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function countFor(UserEntity $moderator, bool $open) : int
    {
        $forumIds = $this->permissions->moderatedForumIds($moderator);

        if ($forumIds === []) {
            return 0;
        }

        return (int) $this->reportsQuery($forumIds, $open)->select('COUNT(_r.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * The moderator resolves or rejects an open report (with a note for the other moderators); the reporter gets a private
     * message from him with the result, in the language of the reporter.
     */
    public function handle(UserEntity $moderator, ReportEntity $report, ReportStatus $status, ?string $note) : void
    {
        if (!$this->mayHandle($moderator, $report)) {
            throw new PostWriteException(PostWriteService::ERROR_NOT_ALLOWED);
        }

        $note = $note !== null ? Strings::trim($note) : '';
        $problem = $this->reportHandlingRule->problemOf($report->status, $status, $note, self::TEXT_MAX_LENGTH);

        if ($problem !== null) {
            throw new PostWriteException(
                match ($problem) {
                    ReportHandlingProblem::NotResult => self::ERROR_STATUS,
                    ReportHandlingProblem::AlreadyHandled => self::ERROR_HANDLED,
                    ReportHandlingProblem::NoteTooLong => self::ERROR_NOTE_TOO_LONG,
                }
            );
        }

        $report->status = $status;
        $report->handledBy = $moderator;
        $report->handledAt = $this->clock->now();
        $report->moderatorNote = $note !== '' ? $note : null;
        $report->updatedAt = $report->handledAt;
        $this->em->flush();

        $this->notifyReporter($moderator, $report);
    }

    private function notifyReporter(UserEntity $moderator, ReportEntity $report) : void
    {
        $reporter = $report->user;
        $locale = $reporter->language->locale;
        // against the URL of the web, not of the current request
        $url = $this->linkGenerator
            ->withReferenceUrl(
                (string) $this->siteUrl
                    ->get(),
            )
            ->link(
                'Forum:Topic:View:default',
                [
                    'uuid' => $report->topic->uuid->toString(),
                ],
            );
        $parameters = [
            'topic' => $report->topic->name,
            'url' => $url,
            'date' => $report->createdAt->format('j. n. Y H:i'),
        ];

        $this->privateMessages
            ->createAutomaticThread(
                $moderator,
                $reporter,
                $this->translator->translate('forum-report.message.subject', $parameters, null, $locale),
                $this->translator->translate('forum-report.message.' . $report->status->value, $parameters, null, $locale),
            );
    }

    /**
     * One query for the list and its count (the callers skip it when the user moderates no forum: no `IN ()`).
     *
     * @param list<int> $forumIds
     */
    private function reportsQuery(array $forumIds, bool $open) : QueryBuilder
    {
        return $this->em
            ->getRepository(ReportEntity::class)
            ->createQueryBuilder('_r')
            ->innerJoin('_r.topic', '_t')
            ->where('_t.forum IN (:forums)')
            ->andWhere($open ? '_r.status = :open' : '_r.status != :open')
            ->setParameter('forums', $forumIds)
            ->setParameter('open', ReportStatus::Open);
    }
}
