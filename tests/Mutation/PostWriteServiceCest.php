<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\FileEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Service\AttachmentService;
use App\Model\Service\PostWriteException;
use App\Model\Service\PostWriteService;
use DateTimeImmutable;
use LogicException;
use Nette\Http\FileUpload;
use Nette\Utils\FileSystem;
use Nette\Utils\Image;
use Nette\Utils\ImageColor;
use Nette\Utils\ImageType;
use Nette\Utils\Random;
use Tests\Support\MutationTester;

/**
 * A fast reply is a right of its own, a new topic obeys the flood interval, a deleted topic takes its own files and no others, and
 * the first post of a topic is its oldest.
 *
 * Target: app/Model/Service/PostWriteService.php
 * Missed because: the flood was tried on replies only, no deleted topic had files and no first post was asked of two
 * Found: 2026-12-24 by `make infection`
 */
class PostWriteServiceCest
{
    /** @var list<string> */
    private array $written;

    public function _before() : void
    {
        $this->written = [];
    }

    public function _after() : void
    {
        foreach ($this->written as $path) {
            FileSystem::delete($path);
        }
    }

    public function fastReplyIsItsOwnRight(MutationTester $I) : void
    {
        $service = $I->grabService(PostWriteService::class);
        $user = $I->createUser('mutwrite', role: 'Normal');
        $forum = $this->forum($I);
        $forum->permissions->topicFastReply = false;
        $topic = $this->topic($I, $forum, $I->createUser('mutwrite', role: 'Normal'));

        $post = $service->reply($user, $topic, 'A full reply', null, '127.0.0.1');

        $I->assertSame($topic, $post->topic);
        $this->seeRefused(
            $I,
            PostWriteService::ERROR_NOT_ALLOWED,
            static fn () => $service->reply($user, $topic, 'A fast reply', null, '127.0.0.1', true),
        );
    }

    public function newTopicsObeyTheFloodInterval(MutationTester $I) : void
    {
        $service = $I->grabService(PostWriteService::class);
        $user = $I->createUser('mutwrite', role: 'Normal');
        $forum = $this->forum($I);
        $service->createTopic($user, $forum, 'First', 'The first text', '127.0.0.1');

        $this->seeRefused(
            $I,
            PostWriteService::ERROR_FLOOD,
            static fn () => $service->createTopic($user, $forum, 'Second', 'The second text', '127.0.0.1'),
        );
    }

    public function forumWithoutCategoryTakesNoTopic(MutationTester $I) : void
    {
        $service = $I->grabService(PostWriteService::class);
        $user = $I->createUser('mutwrite', role: 'Normal');
        $forum = $this->forum($I);
        $forum->category = null;
        $I->em()->flush();

        $this->seeRefused(
            $I,
            PostWriteService::ERROR_NOT_ALLOWED,
            static fn () => $service->createTopic($user, $forum, 'Nowhere', 'The text', '127.0.0.1'),
        );
    }

    public function theFirstPostOfTopicIsItsOldest(MutationTester $I) : void
    {
        $service = $I->grabService(PostWriteService::class);
        $user = $I->createUser('mutwrite', role: 'Normal');
        $topic = $this->topic($I, $this->forum($I), $user);

        $I->expectThrowable(
            new LogicException('A topic without posts.'),
            static function () use ($service, $topic) : void {
                $service->firstPostOf($topic);
            },
        );

        $first = $this->post($I, $topic, $user);
        $this->post($I, $topic, $user);

        $I->assertSame($first->id, $service->firstPostOf($topic)->id);
    }

    public function deletedTopicTakesItsOwnFilesOnly(MutationTester $I) : void
    {
        $service = $I->grabService(PostWriteService::class);
        $user = $I->createUser('mutwrite', role: 'Normal');
        $forum = $this->forum($I);
        $deleted = $this->attach($I, $this->post($I, $this->topic($I, $forum, $user), $user), $user);
        $kept = $this->attach($I, $this->post($I, $this->topic($I, $forum, $user), $user), $user);
        $admin = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername') ?? $I->fail('No admin.');
        $topic = $I->em()->find(TopicEntity::class, $deleted['topic']) ?? $I->fail('No topic.');

        $service->deleteTopic($admin, $topic);

        $I->assertFileDoesNotExist($deleted['path']);
        $I->assertFileExists($kept['path']);
    }

    /**
     * @return array{topic: int, path: string}
     */
    private function attach(MutationTester $I, PostEntity $post, UserEntity $user) : array
    {
        $upload = sys_get_temp_dir() . '/post-' . Random::generate(12);
        FileSystem::write($upload, Image::fromBlank(1, 1, ImageColor::rgb(0, 0, 0))->toString(ImageType::PNG));
        $attachments = $I->grabService(AttachmentService::class);
        $attachments->store(
            $user,
            $post,
            [
                new FileUpload(
                    [
                        'name' => 'pixel.png',
                        'size' => filesize($upload),
                        'tmp_name' => $upload,
                        'error' => UPLOAD_ERR_OK,
                    ],
                ),
            ],
        );
        $file = $I->em()->getRepository(FileEntity::class)->findOneBy(['post' => $post]) ?? $I->fail('No file.');
        $path = $attachments->path($file);
        $this->written[] = $upload;
        $this->written[] = $path;

        return [
            'topic' => $post->topic->id,
            'path' => $path,
        ];
    }

    private function seeRefused(MutationTester $I, string $message, callable $write) : void
    {
        try {
            $write();
            $I->fail('Not refused: ' . $message);
        } catch (PostWriteException $exception) {
            $I->assertSame($message, $exception->getMessage());
        }
    }

    private function forum(MutationTester $I) : ForumEntity
    {
        $category = new CategoryEntity(new DateTimeImmutable());
        $category->name = 'Mutation write category';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $I->em()->persist($category);

        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = 'Mutation write forum';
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
        $topic->name = 'Mutation write topic';
        $topic->category = $forum->category ?? throw new LogicException('No category.');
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
