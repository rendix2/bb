<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\MailEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Service\TopicNotificationService;
use App\Model\Service\TopicWatchService;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * The mail of a new reply names the topic and links to the reply itself.
 *
 * Target: app/Model/Service/TopicNotificationService.php
 * Missed because: the tests looked for the address of the topic only
 * Found: 2026-12-24 by `make infection`
 */
class TopicNotificationServiceCest
{
    public function theMailNamesTheTopicAndLinksToTheReply(MutationTester $I) : void
    {
        $watcher = $I->createUser('mutwatch', role: 'Normal');
        $author = $I->createUser('mutwatch', role: 'Normal');
        $topic = $this->topic($I, $author);
        $I->grabService(TopicWatchService::class)->watch($watcher, $topic);
        $reply = $this->post($I, $topic, $author);

        $I->assertSame(1, $I->grabService(TopicNotificationService::class)->notifyWatchers($reply));

        $mail = $I->em()->getRepository(MailEntity::class)->findOneBy(['emailTo' => $watcher->email]) ?? $I->fail('No mail.');
        $I->assertStringContainsString('<strong>Mutation topic</strong>', $mail->body);
        $I->assertStringContainsString('#post-' . $reply->id . '"', $mail->body);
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
