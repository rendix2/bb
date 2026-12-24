<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\ForumPermissions;
use App\Model\Entity\GroupEntity;
use App\Model\Entity\GroupForumPermissionEntity;
use App\Model\Entity\GroupModeratorEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserForumPermissionEntity;
use App\Model\Entity\UserGroupMemberEntity;
use App\Model\Entity\UserModeratorEntity;
use App\Model\Enum\BanScope;
use App\Model\Enum\ForumPrivilege as P;
use App\Model\Security\ForumPermissionService;
use App\Model\Service\BanAdminService;
use App\Model\Service\BanService;
use DateTimeImmutable;
use Nette\Utils\Random;
use Tests\Support\IntegrationTester;

/**
 * Every privilege on a forum, a topic and a post for every kind of viewer and state: what ForumPermissionService allows today, written
 * out by hand. A change of the way the roles are put together must leave every line as it is.
 */
class ForumPermissionMatrixCest
{
    private const array PRIVILEGES = [P::VIEW, P::TOPIC_ADD, P::REPLY, P::FAST_REPLY, P::THANK, P::EDIT, P::DELETE, P::MODERATE];

    private const string EVERYTHING = 'view topicAdd reply fastReply thank edit delete moderate';

    /** forum | topic | post */
    private const array ALL = [self::EVERYTHING, self::EVERYTHING, self::EVERYTHING];

    private const array READ = ['view', 'view', 'view'];

    public function _before(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->beginTransaction();
    }

    public function _after(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->rollBack();
        $I->em()->clear();
        $I->grabService(BanService::class)->forget();
    }

    public function withEveryFlagOnInAnOpenTopic(IntegrationTester $I) : void
    {
        $author = ['view topicAdd', 'view reply fastReply thank edit delete', 'view edit delete'];
        $reader = ['view topicAdd', 'view reply fastReply thank', 'view'];

        $this->see(
            $I,
            true,
            false,
            false,
            [
                'guest' => self::READ,
                'author' => $author,
                'reader' => $reader,
                // a role of its own gives nothing: the flags of the forum are for every signed-in account
                'withoutRole' => $reader,
                'admin' => self::ALL,
                'moderator' => self::ALL,
                'groupModerator' => self::ALL,
                'moderatorElsewhere' => $reader,
            ],
        );
    }

    public function withEveryFlagOffInAnOpenTopic(IntegrationTester $I) : void
    {
        $this->see(
            $I,
            false,
            false,
            false,
            [
                'guest' => self::READ,
                'author' => self::READ,
                'reader' => self::READ,
                'withoutRole' => self::READ,
                'admin' => self::ALL,
                'moderator' => self::ALL,
                'groupModerator' => self::ALL,
                'moderatorElsewhere' => self::READ,
            ],
        );
    }

    public function inLockedTopic(IntegrationTester $I) : void
    {
        $locked = ['view topicAdd', 'view thank', 'view'];

        $this->see(
            $I,
            true,
            true,
            false,
            [
                'guest' => self::READ,
                'author' => $locked,
                'reader' => $locked,
                'admin' => self::ALL,
                'moderator' => self::ALL,
                'groupModerator' => self::ALL,
            ],
        );
    }

    public function atLockedPost(IntegrationTester $I) : void
    {
        // the lock of a post takes nothing of the topic
        $this->see(
            $I,
            true,
            false,
            true,
            [
                'guest' => self::READ,
                'author' => ['view topicAdd', 'view reply fastReply thank edit delete', 'view'],
                'reader' => ['view topicAdd', 'view reply fastReply thank', 'view'],
                'admin' => self::ALL,
                'moderator' => self::ALL,
            ],
        );
    }

    /**
     * A ban of writing or of the whole web leaves only reading, a ban of signing in or registering does not; the admin cannot be banned.
     */
    public function underBan(IntegrationTester $I) : void
    {
        $author = ['view topicAdd', 'view reply fastReply thank edit delete', 'view edit delete'];
        $expected = [
            BanScope::Writing->value => self::READ,
            BanScope::Web->value => self::READ,
            BanScope::Login->value => $author,
            BanScope::Registration->value => $author,
        ];

        foreach ($expected as $scope => $rights) {
            foreach ([
                'author' => $rights,
                'moderator' => $scope === 'writing' || $scope === 'web' ? self::READ : self::ALL,
                'admin' => self::ALL,
            ] as $kind => $line) {
                [$user, $subjects] = $this->create($I, $kind, true, false, false);
                $this->ban($I, $user, BanScope::from($scope));
                $I->assertSame($line, $this->allowed($I, $user, $subjects), $scope . ' ban of the ' . $kind);
                $I->grabService(BanService::class)->forget();
            }
        }
    }

    /**
     * Each flag from each of its three sources gives exactly its privilege to the author: the default of the forum, a grant of the user,
     * a grant of his group.
     */
    public function everyFlagFromEverySourceGivesItsPrivilege(IntegrationTester $I) : void
    {
        $gives = [
            'topicAdd' => ['view topicAdd', 'view', 'view'],
            'topicUpdate' => ['view', 'view edit', 'view'],
            'topicDelete' => ['view', 'view delete', 'view'],
            'postAdd' => ['view', 'view reply', 'view'],
            'postUpdate' => ['view', 'view', 'view edit'],
            'postDelete' => ['view', 'view', 'view delete'],
            'topicThank' => ['view', 'view thank', 'view'],
            'topicFastReply' => ['view', 'view fastReply', 'view'],
        ];
        $I->assertSame(ForumPermissions::FLAGS, array_keys($gives));

        foreach ($gives as $flag => $rights) {
            foreach (['forum', 'user', 'group'] as $source) {
                [$user, $subjects] = $this->create($I, 'author', false, false, false);
                $permissions = $this->grant($I, $source, $user, $subjects[0]);
                $permissions->{$flag} = true;
                $I->em()->flush();

                $I->assertSame($rights, $this->allowed($I, $user, $subjects), $flag . ' from the ' . $source);
            }
        }
    }

    public function theSourcesAddUp(IntegrationTester $I) : void
    {
        [$user, $subjects] = $this->create($I, 'author', false, false, false);
        $subjects[0]->permissions->topicAdd = true;
        $this->grant($I, 'user', $user, $subjects[0])->postAdd = true;
        $this->grant($I, 'group', $user, $subjects[0])->postUpdate = true;
        // a second group of the user
        $this->grant($I, 'group', $user, $subjects[0])->topicThank = true;
        $I->em()->flush();

        $I->assertSame(['view topicAdd', 'view reply thank', 'view edit'], $this->allowed($I, $user, $subjects));
    }

    /**
     * The list of the moderated forums for every kind of viewer. A ban does not shorten it, although isAllowed() refuses MODERATE then:
     * the banned moderator still sees the reports of his forum and cannot handle them.
     */
    public function theModeratedForumsOfEveryKindOfViewer(IntegrationTester $I) : void
    {
        $service = $I->grabService(ForumPermissionService::class);

        foreach (['author', 'reader', 'withoutRole', 'moderator', 'groupModerator', 'moderatorElsewhere', 'admin'] as $kind) {
            [$user, $subjects] = $this->create($I, $kind, true, false, false);
            assert($user !== null);
            $ids = $service->moderatedForumIds($user);
            $here = in_array($kind, ['moderator', 'groupModerator', 'admin'], true);

            $I->assertSame($here, in_array($subjects[0]->id, $ids, true), $kind);

            if ($kind === 'admin') {
                $I->assertCount($I->em()->getRepository(ForumEntity::class)->count([]), $ids);
            } else {
                $I->assertCount($here || $kind === 'moderatorElsewhere' ? 1 : 0, $ids, $kind);
            }
        }

        [$user, $subjects] = $this->create($I, 'moderator', true, false, false);
        assert($user !== null);
        $this->ban($I, $user, BanScope::Writing);

        $I->assertSame([$subjects[0]->id], $service->moderatedForumIds($user));
        $I->assertFalse($service->isAllowed($user, $subjects[0], P::MODERATE));
    }

    /**
     * @param array<string, array{string, string, string}> $expected kind of the viewer => what he may with the forum, the topic, the post
     */
    private function see(IntegrationTester $I, bool $flags, bool $lockedTopic, bool $lockedPost, array $expected) : void
    {
        foreach ($expected as $kind => $rights) {
            [$user, $subjects] = $this->create($I, $kind, $flags, $lockedTopic, $lockedPost);

            $I->assertSame($rights, $this->allowed($I, $user, $subjects), $kind);
        }
    }

    /**
     * @param array{ForumEntity, TopicEntity, PostEntity} $subjects
     * @return array{string, string, string}
     */
    private function allowed(IntegrationTester $I, ?UserEntity $user, array $subjects) : array
    {
        $service = $I->grabService(ForumPermissionService::class);
        $line = static function (ForumEntity|TopicEntity|PostEntity $subject) use ($service, $user) : string {
            return implode(
                ' ',
                array_filter(self::PRIVILEGES, static fn (string $privilege) : bool => $service->isAllowed($user, $subject, $privilege)),
            );
        };

        return [$line($subjects[0]), $line($subjects[1]), $line($subjects[2])];
    }

    /**
     * A new forum with a topic and its post, and the viewer of the given kind. The topic and the post are of the viewer only when he is
     * the author.
     *
     * @return array{UserEntity|null, array{ForumEntity, TopicEntity, PostEntity}}
     */
    private function create(IntegrationTester $I, string $kind, bool $flags, bool $lockedTopic, bool $lockedPost) : array
    {
        $em = $I->em();
        $now = new DateTimeImmutable('-1 day');
        $viewer = match ($kind) {
            'guest' => null,
            'withoutRole' => $I->createUser('Matrix'),
            'admin' => $I->createUser('Matrix', role: 'Admin'),
            default => $I->createUser('Matrix', role: 'Normal'),
        };
        $author = $kind === 'author' && $viewer !== null ? $viewer : $I->createUser('MatrixAuthor', role: 'Normal');

        $category = new CategoryEntity($now);
        $category->name = 'Matrix category';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $em->persist($category);

        $forum = $this->forum($now, $category, $flags);
        $em->persist($forum);

        $topic = new TopicEntity($now);
        $topic->name = 'Matrix topic';
        $topic->category = $category;
        $topic->forum = $forum;
        $topic->user = $author;
        $topic->isLocked = $lockedTopic;
        $em->persist($topic);

        $post = new PostEntity($now);
        $post->user = $author;
        $post->topic = $topic;
        $post->title = null;
        $post->text = 'Matrix post';
        $post->addIpAddress = '127.0.0.1';
        $post->editIpAddress = null;
        $post->isLocked = $lockedPost;
        $em->persist($post);

        if ($kind === 'moderator' || $kind === 'moderatorElsewhere') {
            $moderated = $forum;

            if ($kind === 'moderatorElsewhere') {
                $moderated = $this->forum($now, $category, $flags);
                $em->persist($moderated);
            }

            $moderation = new UserModeratorEntity($now);
            $moderation->user = $viewer ?? throw new \LogicException('A moderator is signed in.');
            $moderation->forum = $moderated;
            $em->persist($moderation);
        }

        if ($kind === 'groupModerator') {
            $moderation = new GroupModeratorEntity($now);
            $moderation->group = $this->groupOf($I, $viewer ?? throw new \LogicException('A moderator is signed in.'));
            $moderation->forum = $forum;
            $em->persist($moderation);
        }

        $em->flush();

        return [$viewer, [$forum, $topic, $post]];
    }

    private function forum(DateTimeImmutable $now, CategoryEntity $category, bool $flags) : ForumEntity
    {
        $forum = new ForumEntity($now);
        $forum->name = 'Matrix forum';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 1;

        foreach (ForumPermissions::FLAGS as $flag) {
            $forum->permissions->{$flag} = $flags;
        }

        return $forum;
    }

    /**
     * The flags of the given source, to switch one on.
     */
    private function grant(IntegrationTester $I, string $source, ?UserEntity $user, ForumEntity $forum) : ForumPermissions
    {
        assert($user !== null);

        if ($source === 'forum') {
            return $forum->permissions;
        }

        if ($source === 'user') {
            $grant = new UserForumPermissionEntity(new DateTimeImmutable());
            $grant->user = $user;
        } else {
            $grant = new GroupForumPermissionEntity(new DateTimeImmutable());
            $grant->group = $this->groupOf($I, $user);
        }

        $grant->forum = $forum;
        $I->em()->persist($grant);

        return $grant->permissions;
    }

    private function groupOf(IntegrationTester $I, UserEntity $user) : GroupEntity
    {
        $group = new GroupEntity(new DateTimeImmutable());
        $group->name = 'Matrix group ' . Random::generate(12);
        $I->em()->persist($group);

        $membership = new UserGroupMemberEntity(new DateTimeImmutable());
        $membership->user = $user;
        $membership->group = $group;
        $I->em()->persist($membership);

        return $group;
    }

    private function ban(IntegrationTester $I, ?UserEntity $user, BanScope $scope) : void
    {
        assert($user !== null);
        $admin = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername') ?? $I->fail('No admin.');

        if (array_any($user->roles->toArray(), static fn (RoleEntity $role) : bool => $role->name === 'Admin')) {
            // the application refuses to ban an administrator by name, his address is banned instead
            $I->grabService(BanAdminService::class)->saveBan(null, null, $user->email, null, $scope, 'Matrix', null, $admin);
        } else {
            $I->grabService(BanAdminService::class)->saveBan(null, $user->username, null, null, $scope, 'Matrix', null, $admin);
        }

        $I->grabService(BanService::class)->forget();
    }
}
