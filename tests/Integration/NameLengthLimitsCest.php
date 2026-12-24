<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\ForumEntity;
use App\Model\Service\AdminException;
use App\Model\Service\ForumAccessAdminService;
use App\Model\Service\ForumAdminService;
use App\Model\Service\MassMailService;
use App\Model\Service\PostWriteException;
use App\Model\Service\PostWriteService;
use App\Model\Service\RankAdminService;
use DateTimeImmutable;
use Tests\Support\IntegrationTester;

/**
 * The names and subjects of the application are not empty and not longer than their columns: the longest one passes, one character
 * more and a blank one do not.
 */
class NameLengthLimitsCest
{
    public function _before(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->beginTransaction();
    }

    public function _after(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->rollBack();
        $I->em()->clear();
    }

    public function theNamesOfTheAdministration(IntegrationTester $I) : void
    {
        $longest = ' ' . str_repeat('ř', 255) . ' ';
        $tooLong = str_repeat('ř', 256);
        $admin = $I->createUser('Sender', role: 'Admin');
        $groups = $I->grabService(ForumAccessAdminService::class);
        $forums = $I->grabService(ForumAdminService::class);
        $ranks = $I->grabService(RankAdminService::class);
        $mails = $I->grabService(MassMailService::class);

        foreach ([$tooLong, '  '] as $name) {
            $this->refused($I, ForumAccessAdminService::ERROR_GROUP_NAME, static fn () => $groups->saveGroup(null, $name));
            $this->refused($I, ForumAdminService::ERROR_NAME, static fn () => $forums->saveCategory(null, $name, 1, true));
            $this->refused($I, RankAdminService::ERROR_NAME, static fn () => $ranks->save(null, $name, null, null, false));
        }

        foreach ([str_repeat('ř', 1025), '  '] as $subject) {
            $this->refused($I, MassMailService::ERROR_SUBJECT, static fn () => $mails->send($admin, $subject, 'Body'));
        }

        $I->assertSame(trim($longest), $groups->saveGroup(null, $longest)->name);
        $I->assertSame(trim($longest), $forums->saveCategory(null, $longest, 1, true)->name);
        $I->assertSame(trim($longest), $ranks->save(null, $longest, null, null, false)->name);
        $I->assertSame(str_repeat('ř', 1024), $mails->send($admin, ' ' . str_repeat('ř', 1024) . ' ', 'Body')->subject);
    }

    public function theNameOfTopic(IntegrationTester $I) : void
    {
        $user = $I->createUser('Writer', role: 'Normal');
        $forum = new ForumEntity(new DateTimeImmutable());
        $category = $I->grabService(ForumAdminService::class)->saveCategory(null, 'Names', 1, true);
        $forum->name = 'Names';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $I->em()->persist($forum);
        $I->em()->flush();
        $posts = $I->grabService(PostWriteService::class);

        foreach ([str_repeat('ř', PostWriteService::TOPIC_NAME_MAX_LENGTH + 1), '  '] as $name) {
            try {
                $posts->createTopic($user, $forum, $name, 'A topic text', '127.0.0.1');
                $I->fail('Taken: ' . $name);
            } catch (PostWriteException $exception) {
                $I->assertSame(PostWriteService::ERROR_TOPIC_NAME, $exception->getMessage());
            }
        }

        $longest = str_repeat('ř', PostWriteService::TOPIC_NAME_MAX_LENGTH);
        $I->assertSame($longest, $posts->createTopic($user, $forum, ' ' . $longest . ' ', 'A topic text', '127.0.0.1')->name);
    }

    private function refused(IntegrationTester $I, string $error, callable $action) : void
    {
        try {
            $action();
            $I->fail('Not refused: ' . $error);
        } catch (AdminException $exception) {
            $I->assertSame($error, $exception->getMessage());
        }
    }
}
