<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\CategoryEntity;
use App\Model\Entity\FileEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\Support\FunctionalTester;

/**
 * A file attached to a reply is stored with it. Over HTTP: the browser inside the test process does not send several files.
 * `make infection` showed that the page could stop storing them unnoticed.
 */
class AttachmentOfReplyIsStoredCest
{
    /** @var list<string> the names of the files written by the test */
    private array $names;

    public function _before() : void
    {
        $this->names = [];
    }

    public function _after() : void
    {
        foreach ($this->names as $name) {
            foreach (Finder::findFiles($name)->from(codecept_root_dir('temp')) as $file) {
                FileSystem::delete($file->getPathname());
            }
        }

        $this->names = [];
    }

    public function theAttachmentOfReplyIsStored(FunctionalTester $I) : void
    {
        $user = $I->createUser('attachreply');
        $topic = $this->topic($I, $user);
        $I->login($user->username, FunctionalTester::PASSWORD);

        $I->amOnPage('/forum.topic.reply/default/' . $topic->uuid->toString());
        $I->attachFile(Locator::find('input', ['type' => 'file']), 'attachments/pixel.png');
        $I->fillField(Locator::find('textarea', ['name' => 'text']), 'With a picture');
        $I->click(Locator::find('input', ['name' => 'send']));

        $post = $I->grabService(EntityManagerDecorator::class)->getRepository(PostEntity::class)->findOneBy(['topic' => $topic->id]);
        $I->assertNotNull($post, 'The reply was not written.');
        $files = $I->grabService(EntityManagerDecorator::class)->getRepository(FileEntity::class)->findBy(['post' => $post]);
        $this->names = array_map(static fn (FileEntity $file) : string => $file->storedName, $files);
        $I->assertCount(1, $files);
    }

    private function topic(FunctionalTester $I, UserEntity $author) : TopicEntity
    {
        $category = new CategoryEntity(new DateTimeImmutable());
        $category->name = 'Attachment of reply';
        $category->parent = null;
        $category->active = true;
        $category->sortOrder = 0;
        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = 'Attachment of reply';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 0;
        $topic = new TopicEntity(new DateTimeImmutable());
        $topic->user = $author;
        $topic->forum = $forum;
        $topic->category = $category;
        $topic->name = 'Attachment of reply';
        $topic->isLocked = false;
        $I->grabService(EntityManagerDecorator::class)->persist($category);
        $I->grabService(EntityManagerDecorator::class)->persist($forum);
        $I->grabService(EntityManagerDecorator::class)->persist($topic);
        $I->grabService(EntityManagerDecorator::class)->flush();
        $I->trackCreatedEntity(CategoryEntity::class, $category->id);

        return $topic;
    }
}
