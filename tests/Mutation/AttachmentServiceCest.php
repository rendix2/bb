<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\CategoryEntity;
use App\Model\Entity\FileEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Rule\AttachmentRule;
use App\Model\Service\AttachmentService;
use App\Model\Service\PostWriteException;
use App\Model\Service\SystemClock;
use App\Settings\PostSetting;
use DateTimeImmutable;
use Nette\Http\FileUpload;
use Nette\Utils\FileSystem;
use Nette\Utils\Image;
use Nette\Utils\ImageColor;
use Nette\Utils\ImageType;
use Nette\Utils\Random;
use Tests\Support\MutationTester;

/**
 * Attachments belong to their posts: what is listed, counted or deleted with one post does not take those of another; a refused
 * upload says why.
 *
 * Target: app/Model/Service/AttachmentService.php
 * Missed because: the tests had one post with one attachment
 * Found: 2026-12-24 by `make infection`
 */
class AttachmentServiceCest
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

    public function theListsAndThePathsHoldTheFilesOfTheAskedPostsOnly(MutationTester $I) : void
    {
        $user = $I->createUser('mutfile');
        [$topic, $first, $second] = $this->topicOfTwoPosts($I, $user);
        [, $foreign] = $this->topicOfTwoPosts($I, $user);
        $service = $I->grabService(AttachmentService::class);
        $before = $service->totals();

        $files = $this->store($I, $user, $first, 2);
        $other = $this->store($I, $user, $second, 1);
        $untouched = $this->store($I, $user, $foreign, 1);

        $paths = array_map($service->path(...), $files);
        $I->assertEqualsCanonicalizing($paths, $service->pathsOf([$first]));
        $I->assertSame([], $service->pathsOf([]));
        $I->assertSame(
            [
                $first->id => $files,
                $second->id => $other,
            ],
            $service->attachmentsOf([$first, $second]),
        );
        $I->assertSame([], $service->attachmentsOf([]));
        $I->assertSame([...$files, ...$other], $service->attachmentsOfTopic($topic));
        $I->assertSame([...$untouched, ...$other], $service->newest(0, 2));
        $sizes = array_map(static fn (FileEntity $file) : int => $file->size, [...$files, ...$other, ...$untouched]);
        $I->assertSame(
            [
                'count' => $before['count'] + 4,
                'size' => $before['size'] + array_sum($sizes),
            ],
            $service->totals(),
        );
    }

    public function theFileIsStoredUnderLongRandomNameInTheDirectoryOfTheSettings(MutationTester $I) : void
    {
        $user = $I->createUser('mutfile');
        [, $post] = $this->topicOfTwoPosts($I, $user);
        $service = $I->grabService(AttachmentService::class);

        [$file] = $this->store($I, $user, $post, 1, str_repeat('a', 300) . '.png');

        $I->assertSame(str_repeat('a', 255), $file->originalName);
        $I->assertMatchesRegularExpression('~^[0-9a-z]{32}\.png$~', $file->storedName);
        $directory = $I->grabService(PostSetting::class)->get()['attachments']['dir'];
        $I->assertSame(rtrim($directory, '/') . '/' . $file->storedName, $service->path($file));

        // a directory written with the slash in the settings makes no double one
        $slashed = new AttachmentService(
            $I->grabService(EntityManagerDecorator::class),
            new PostSetting(['attachments' => ['dir' => '/srv/files/']]),
            new AttachmentRule(),
            new SystemClock(),
        );
        $I->assertSame('/srv/files/' . $file->storedName, $slashed->path($file));
    }

    public function refusedUploadSaysWhy(MutationTester $I) : void
    {
        $service = $I->grabService(AttachmentService::class);
        $failed = new FileUpload(
            [
                'name' => 'a.png',
                'size' => 0,
                'tmp_name' => '',
                'error' => UPLOAD_ERR_PARTIAL,
            ],
        );
        // posts.attachments.maxSize = 5 MB
        $tooBig = $this->upload('a.png', 5242881);

        foreach ([
            AttachmentService::ERROR_UPLOAD => $failed,
            AttachmentService::ERROR_SIZE => $tooBig,
        ] as $error => $upload) {
            try {
                $service->validate([$upload]);
                $I->fail('Taken, expected ' . $error);
            } catch (PostWriteException $exception) {
                $I->assertSame($error, $exception->getMessage());
            }
        }
    }

    /**
     * @return list<FileEntity>
     */
    private function store(MutationTester $I, UserEntity $user, PostEntity $post, int $count, string $name = 'pixel.png') : array
    {
        $service = $I->grabService(AttachmentService::class);
        $service->store($user, $post, array_map(fn () : FileUpload => $this->upload($name), range(1, $count)));
        $files = $I->em()
            ->getRepository(FileEntity::class)
            ->createQueryBuilder('_f')
            ->where('_f.post = :post')
            ->setParameter('post', $post)
            ->orderBy('_f.id', 'ASC')
            ->getQuery()
            ->getResult();

        foreach ($files as $file) {
            $this->written[] = $service->path($file);
        }

        return $files;
    }

    private function upload(string $name, ?int $size = null) : FileUpload
    {
        $path = sys_get_temp_dir() . '/att-' . Random::generate(12);
        FileSystem::write($path, Image::fromBlank(1, 1, ImageColor::rgb(0, 0, 0))->toString(ImageType::PNG));
        $this->written[] = $path;

        return new FileUpload(
            [
                'name' => $name,
                'size' => $size ?? filesize($path),
                'tmp_name' => $path,
                'error' => UPLOAD_ERR_OK,
            ],
        );
    }

    /**
     * @return array{TopicEntity, PostEntity, PostEntity}
     */
    private function topicOfTwoPosts(MutationTester $I, UserEntity $user) : array
    {
        $em = $I->em();

        $category = new CategoryEntity(new DateTimeImmutable());
        $category->name = 'Mutation category';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $em->persist($category);

        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = 'Mutation forum';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $em->persist($forum);

        $topic = new TopicEntity(new DateTimeImmutable());
        $topic->name = 'Mutation topic';
        $topic->category = $category;
        $topic->forum = $forum;
        $topic->user = $user;
        $em->persist($topic);

        $posts = [];

        foreach (['first', 'second'] as $text) {
            $post = new PostEntity(new DateTimeImmutable());
            $post->user = $user;
            $post->topic = $topic;
            $post->title = null;
            $post->text = $text;
            $post->addIpAddress = '127.0.0.1';
            $post->editIpAddress = null;
            $em->persist($post);
            $em->flush();
            $posts[] = $post;
        }

        return [$topic, $posts[0], $posts[1]];
    }
}
