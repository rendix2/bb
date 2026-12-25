<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\AutoLoginTokenService;
use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Facade\UserFacade;
use App\Model\Service\CurrentPasswordCheckService;
use App\Model\Service\ForumTreeService;
use App\Model\Service\PostHistoryService;
use App\Model\Service\UserLoginAttemptCheckService;
use App\UI\Admin\User\Edit\EditUserValues;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * What protects an account and what is private: nothing looked at these effects.
 *
 * Target: app/Model (CurrentPasswordCheckService, PostHistoryService, UserLoginAttemptCheckService, UserFacade, ForumTreeService)
 * Missed because: the calls could be removed and every test passed
 * Found: 2026-12-25 by `make infection`
 */
class AccountSecurityServicesCest
{
    public function theRightPasswordForgetsTheWrongOnes(MutationTester $I) : void
    {
        $service = $I->grabService(CurrentPasswordCheckService::class);
        $user = $I->createUser('mutcurrent');
        $rounds = [1, 2];

        foreach ($rounds as $round) {
            for ($i = 0; $i < 4; $i++) {
                $I->assertSame(CurrentPasswordResult::Wrong, $service->check($user, 'Wrong-password-1'), 'round ' . $round);
            }

            $I->assertSame(CurrentPasswordResult::Correct, $service->check($user, MutationTester::PASSWORD), 'round ' . $round);
        }
    }

    public function theHistoryOfPostIsOnlyForItsAuthorAndModerators(MutationTester $I) : void
    {
        $service = $I->grabService(PostHistoryService::class);
        $author = $I->createUser('muthistory', role: 'Normal');
        $stranger = $I->createUser('muthistory', role: 'Normal');
        $post = $this->post($I, $this->topic($I, $author), $author);

        $I->assertTrue($service->mayView($author, $post));
        $I->assertFalse($service->mayView($stranger, $post));
        $I->assertFalse($service->mayView(null, $post));
    }

    public function theReleasedAttemptIsGone(MutationTester $I) : void
    {
        $service = $I->grabService(UserLoginAttemptCheckService::class);
        $name = 'mutrelease' . random_int(100000, 999999);
        $attempt = $service->claim($name, '203.0.113.77');
        $I->assertInstanceOf(UserLoginAttemptEntity::class, $attempt);
        assert($attempt instanceof UserLoginAttemptEntity);

        $service->release($attempt);

        $I->em()->clear();
        $I->assertSame(0, $I->em()->getRepository(UserLoginAttemptEntity::class)->count(['username' => $name]));
    }

    public function newPasswordAndEmailByTheAdministratorAreRememberedAndEndRememberedSignIns(MutationTester $I) : void
    {
        $user = $I->createUser('mutadmin');
        $I->grabService(AutoLoginTokenService::class)->issue($user, '127.0.0.1', null, null);

        $values = new EditUserValues();
        $values->name = $user->name;
        $values->surname = $user->surname;
        $values->username = $user->username;
        $values->email = 'new' . $user->email;
        $values->password = 'New-Password-1234!';
        $values->isActive = true;
        $I->grabService(UserFacade::class)->update($user->uuid->toString(), $values);

        $I->em()->clear();
        $I->assertSame(1, $I->em()->getRepository(UserPasswordEntity::class)->count(['user' => $user->id]));
        $I->assertSame(1, $I->em()->getRepository(UserEmailEntity::class)->count(['user' => $user->id]));
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
    }

    public function theSubtreeHoldsEveryChildAndGrandchild(MutationTester $I) : void
    {
        $author = $I->createUser('muttree');
        $root = $this->topic($I, $author)->forum;
        $first = $this->child($I, $root, 1);
        $second = $this->child($I, $root, 2);
        $grandchild = $this->child($I, $first, 1);

        $found = $I->grabService(ForumTreeService::class)->withDescendants($root);

        $I->assertSame(
            [$root->id, $first->id, $grandchild->id, $second->id],
            array_map(static fn (ForumEntity $forum) : int => $forum->id, $found),
        );
    }

    private function child(MutationTester $I, ForumEntity $parent, int $order) : ForumEntity
    {
        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = 'Child';
        $forum->description = null;
        $forum->category = $parent->category;
        $forum->parent = $parent;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = $order;
        $I->em()->persist($forum);
        $I->em()->flush();

        return $forum;
    }

    private function topic(MutationTester $I, UserEntity $author) : TopicEntity
    {
        $category = new CategoryEntity(new DateTimeImmutable());
        $category->name = 'Mutation category';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $I->em()->persist($category);

        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = 'Mutation forum';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $I->em()->persist($forum);

        $topic = new TopicEntity(new DateTimeImmutable());
        $topic->name = 'Mutation topic';
        $topic->category = $category;
        $topic->forum = $forum;
        $topic->user = $author;
        $I->em()->persist($topic);
        $I->em()->flush();

        return $topic;
    }

    private function post(MutationTester $I, TopicEntity $topic, UserEntity $author) : PostEntity
    {
        $post = new PostEntity(new DateTimeImmutable());
        $post->user = $author;
        $post->topic = $topic;
        $post->title = null;
        $post->text = 'Mutation post';
        $post->addIpAddress = '127.0.0.1';
        $post->editIpAddress = null;
        $I->em()->persist($post);
        $I->em()->flush();

        return $post;
    }
}
