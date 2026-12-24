<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\PostHistoryEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\ForumPrivilege;
use App\Model\Enum\MessageTextProblem;
use App\Model\Rule\FloodRule;
use App\Model\Rule\MessageTextRule;
use App\Model\Rule\NameRule;
use App\Model\Security\ForumPermissionService;
use App\Settings\PostSetting;
use Nette\Utils\Strings;
use Psr\Clock\ClockInterface;

/**
 * Writes replies and new topics: the permission is checked HERE (when written, not only when a form is shown - the old
 * code could be bypassed), then the length of the text (posts.minLength / maxLength), the flood interval of the user
 * (posts.minUserTimeInterval) and the same text in the same topic again (posts.minDoublePostTimeInterval).
 */
class PostWriteService
{
    public const string ERROR_NOT_ALLOWED = 'forum-post-write.error.notAllowed';
    public const string ERROR_TOO_SHORT = 'forum-post-write.error.tooShort';
    public const string ERROR_TOO_LONG = 'forum-post-write.error.tooLong';
    public const string ERROR_FLOOD = 'forum-post-write.error.flood';
    public const string ERROR_DOUBLE_POST = 'forum-post-write.error.doublePost';
    public const string ERROR_TOPIC_NAME = 'forum-post-write.error.topicName';
    public const string ERROR_FIRST_POST = 'forum-post-write.error.firstPost';

    public const int TOPIC_NAME_MAX_LENGTH = 1024;

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ForumPermissionService $permissions,
        private readonly PostSetting $postSetting,
        private readonly TopicNotificationService $topicNotification,
        private readonly AttachmentService $attachments,
        private readonly ForumTreeService $forumTree,
        private readonly ClockInterface $clock,
        private readonly MessageTextRule $messageTextRule,
        private readonly FloodRule $floodRule,
        private readonly NameRule $nameRule,
    )
    {
    }

    public function reply(UserEntity $user, TopicEntity $topic, string $text, ?string $title, string $ipAddress, bool $fastReply = false) : PostEntity
    {
        $privilege = $fastReply ? ForumPrivilege::FAST_REPLY : ForumPrivilege::REPLY;

        if (!$this->permissions->isAllowed($user, $topic, $privilege)) {
            throw new PostWriteException(self::ERROR_NOT_ALLOWED);
        }

        $text = $this->checkText($text);
        $this->checkFlood($user);
        $this->checkDoublePost($user, $topic, $text);

        $post = $this->newPost($user, $topic, $text, $title, $ipAddress);
        $this->em->persist($post);
        $this->em->flush();

        // queued mails to the watchers (sent by mail:send-queue)
        $this->topicNotification->notifyWatchers($post);

        return $post;
    }

    public function createTopic(UserEntity $user, ForumEntity $forum, string $name, string $text, string $ipAddress) : TopicEntity
    {
        if (!$this->permissions->isAllowed($user, $forum, ForumPrivilege::TOPIC_ADD)) {
            throw new PostWriteException(self::ERROR_NOT_ALLOWED);
        }

        $name = Strings::trim($name);

        if (!$this->nameRule->isValid($name, self::TOPIC_NAME_MAX_LENGTH)) {
            throw new PostWriteException(self::ERROR_TOPIC_NAME);
        }

        $text = $this->checkText($text);
        $this->checkFlood($user);

        $topic = new TopicEntity($this->clock->now());
        $topic->name = $name;
        $topic->user = $user;
        $topic->forum = $forum;
        $topic->category = $this->forumTree->categoryOf($forum) ?? throw new PostWriteException(self::ERROR_NOT_ALLOWED);

        $this->em
            ->wrapInTransaction(
                function () use ($user, $topic, $text, $ipAddress) : void {
                    $this->em->persist($topic);
                    $this->em->persist($this->newPost($user, $topic, $text, null, $ipAddress));
                },
            );

        return $topic;
    }

    /**
     * Edits the post: the previous version goes to post_history (who changed it and when), the post gets the new title
     * and text, the time and IP address of the edit.
     */
    public function edit(UserEntity $editor, PostEntity $post, ?string $title, string $text, string $ipAddress) : void
    {
        if (!$this->permissions->isAllowed($editor, $post, ForumPrivilege::EDIT)) {
            throw new PostWriteException(self::ERROR_NOT_ALLOWED);
        }

        $text = $this->checkText($text);
        $title = $title !== null && Strings::trim($title) !== '' ? Strings::trim($title) : null;

        if ($title === $post->title && $text === $post->text) {
            return;
        }

        $history = new PostHistoryEntity($this->clock->now());
        $history->post = $post;
        $history->user = $editor;
        $history->topic = $post->topic;
        $history->title = $post->title;
        $history->text = $post->text;

        $post->title = $title;
        $post->text = $text;
        $post->editIpAddress = $ipAddress;
        $post->updatedAt = $this->clock->now();

        $this->em
            ->wrapInTransaction(
                function () use ($history) : void {
                    $this->em->persist($history);
                },
            );
    }

    public function isFirstPost(PostEntity $post) : bool
    {
        $first = $this->em
            ->getRepository(PostEntity::class)
            ->createQueryBuilder('_p')
            ->select('MIN(_p.id)')
            ->where('_p.topic = :topic')
            ->setParameter('topic', $post->topic)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $first === $post->id;
    }

    /**
     * Deletes a reply (with its history, thanks and files by the foreign keys); the first post goes only with its topic.
     */
    public function deletePost(UserEntity $user, PostEntity $post) : void
    {
        if (!$this->permissions->isAllowed($user, $post, ForumPrivilege::DELETE)) {
            throw new PostWriteException(self::ERROR_NOT_ALLOWED);
        }

        if ($this->isFirstPost($post)) {
            throw new PostWriteException(self::ERROR_FIRST_POST);
        }

        $paths = $this->attachments->pathsOf([$post]);
        $this->em->remove($post);
        $this->em->flush();
        // the files on the disk too (the old code left them there)
        $this->attachments->deleteFiles($paths);
    }

    /**
     * Deletes a topic with all its posts (and what hangs on them, by the foreign keys).
     */
    public function deleteTopic(UserEntity $user, TopicEntity $topic) : void
    {
        if (!$this->permissions->isAllowed($user, $topic, ForumPrivilege::DELETE)) {
            throw new PostWriteException(self::ERROR_NOT_ALLOWED);
        }

        $paths = $this->attachments->pathsOf($this->em->getRepository(PostEntity::class)->findBy(['topic' => $topic]));
        $this->em->remove($topic);
        $this->em->flush();
        $this->attachments->deleteFiles($paths);
    }

    public function firstPostOf(TopicEntity $topic) : PostEntity
    {
        return $this->em
            ->getRepository(PostEntity::class)
            ->createQueryBuilder('_post')
            ->where('_post.topic = :topic')
            ->setParameter('topic', $topic)
            ->orderBy('_post.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
            ?? throw new \LogicException('A topic without posts.');
    }

    /**
     * A moderator (or the admin) locks / unlocks a topic: a locked topic takes the rights of its authors (replies, edits).
     */
    public function setTopicLocked(UserEntity $user, TopicEntity $topic, bool $locked) : void
    {
        if (!$this->permissions->isAllowed($user, $topic, ForumPrivilege::MODERATE)) {
            throw new PostWriteException(self::ERROR_NOT_ALLOWED);
        }

        $topic->isLocked = $locked;
        $this->em->flush();
    }

    /**
     * A moderator (or the admin) locks / unlocks one post: a locked post cannot be edited or deleted by its author.
     */
    public function setPostLocked(UserEntity $user, PostEntity $post, bool $locked) : void
    {
        if (!$this->permissions->isAllowed($user, $post, ForumPrivilege::MODERATE)) {
            throw new PostWriteException(self::ERROR_NOT_ALLOWED);
        }

        $post->isLocked = $locked;
        $this->em->flush();
    }

    private function checkText(string $text) : string
    {
        $text = $this->messageTextRule->normalize($text);
        $settings = $this->postSetting->get();
        $problem = $this->messageTextRule
            ->problemOf(
                $text,
                $settings['minLength'] === null ? null : (int) $settings['minLength'],
                $settings['maxLength'] === null ? null : (int) $settings['maxLength'],
            );

        if ($problem !== null) {
            throw new PostWriteException(
                match ($problem) {
                    MessageTextProblem::TooShort => self::ERROR_TOO_SHORT,
                    MessageTextProblem::TooLong => self::ERROR_TOO_LONG,
                },
            );
        }

        return $text;
    }

    private function checkFlood(UserEntity $user) : void
    {
        $since = $this->floodRule->windowStart($this->clock->now(), (int) $this->postSetting->get()['minUserTimeInterval']);

        $recent = $this->em
            ->getRepository(PostEntity::class)
            ->createQueryBuilder('_p')
            ->select('COUNT(_p.id)')
            ->where('_p.user = :user')
            ->andWhere('_p.createdAt > :since')
            ->setParameter('user', $user)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();

        if ((int) $recent > 0) {
            throw new PostWriteException(self::ERROR_FLOOD);
        }
    }

    private function checkDoublePost(UserEntity $user, TopicEntity $topic, string $text) : void
    {
        $since = $this->floodRule->windowStart($this->clock->now(), (int) $this->postSetting->get()['minDoublePostTimeInterval']);

        $same = $this->em
            ->getRepository(PostEntity::class)
            ->createQueryBuilder('_p')
            ->select('COUNT(_p.id)')
            ->where('_p.user = :user')
            ->andWhere('_p.topic = :topic')
            ->andWhere('_p.text = :text')
            ->andWhere('_p.createdAt > :since')
            ->setParameter('user', $user)
            ->setParameter('topic', $topic)
            ->setParameter('text', $text)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();

        if ((int) $same > 0) {
            throw new PostWriteException(self::ERROR_DOUBLE_POST);
        }
    }

    private function newPost(UserEntity $user, TopicEntity $topic, string $text, ?string $title, string $ipAddress) : PostEntity
    {
        $post = new PostEntity($this->clock->now());
        $post->user = $user;
        $post->topic = $topic;
        $post->title = $title !== null && Strings::trim($title) !== '' ? Strings::trim($title) : null;
        $post->text = $text;
        $post->addIpAddress = $ipAddress;
        $post->editIpAddress = null;

        return $post;
    }
}
