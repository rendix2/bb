<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserFavouriteUserEntity;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * The lists of the repositories hold every row, and a user without posts has the number zero.
 *
 * Target: app/Model/Repository
 * Missed because: the lists were only tried with one row, the counts only for users who had written
 * Found: 2026-12-24 by `make infection`
 */
class RepositoryListsCest
{
    public function theNumberOfPostsIsKnownForEveryAskedUser(MutationTester $I) : void
    {
        $author = $I->createUser('mutcount');
        $silent = $I->createUser('mutcount');
        $forum = $this->forum($I);
        $this->topic($I, $forum, $author);
        $this->topic($I, $forum, $author);
        $posts = $I->em()->getRepository(PostEntity::class);

        $I->assertSame(
            [
                $silent->id => 0,
                $author->id => 2,
            ],
            $posts->countByUsers([$silent->id, $author->id]),
        );
        $I->assertSame([], $posts->countByUsers([]));
    }

    public function thePageOfForumHoldsAllItsTopics(MutationTester $I) : void
    {
        $author = $I->createUser('mutpage');
        $forum = $this->forum($I);
        $first = $this->topic($I, $forum, $author);
        $second = $this->topic($I, $forum, $author);

        $page = $I->em()->getRepository(TopicEntity::class)->findPageOfForum($forum, 0, 10);

        $I->assertSame([$second->id, $first->id], array_map(static fn (array $row) : int => $row['topic']->id, $page));
    }

    public function theFavouriteUsersAreAllListedByName(MutationTester $I) : void
    {
        $user = $I->createUser('mutfav');
        $second = $I->createUser('mutfavb');
        $first = $I->createUser('mutfava');

        foreach ([$second, $first] as $favourite) {
            $entity = new UserFavouriteUserEntity(new DateTimeImmutable());
            $entity->user = $user;
            $entity->favouriteUser = $favourite;
            $I->em()->persist($entity);
        }

        $I->em()->flush();

        $listed = $I->em()->getRepository(UserFavouriteUserEntity::class)->favouritesOf($user);

        $I->assertSame(
            [$first->id, $second->id],
            array_map(static fn (UserFavouriteUserEntity $favourite) : int => $favourite->favouriteUser->id, $listed),
        );
    }

    private function forum(MutationTester $I) : ForumEntity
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
        $I->em()->flush();

        return $forum;
    }

    private function topic(MutationTester $I, ForumEntity $forum, UserEntity $author) : TopicEntity
    {
        $topic = new TopicEntity(new DateTimeImmutable());
        $topic->name = 'Mutation topic';
        $topic->category = $forum->category ?? throw new \LogicException('A forum without a category.');
        $topic->forum = $forum;
        $topic->user = $author;
        $I->em()->persist($topic);

        $post = new PostEntity(new DateTimeImmutable());
        $post->user = $author;
        $post->topic = $topic;
        $post->title = null;
        $post->text = 'A post';
        $post->addIpAddress = '127.0.0.1';
        $post->editIpAddress = null;
        $I->em()->persist($post);
        $I->em()->flush();

        return $topic;
    }
}
