<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Entity\ForumPermissions;
use App\Model\Enum\ForumPrivilege;
use App\Model\Rule\ForumRoleRule;
use Tests\Support\UnitTester;

/**
 * ForumRoleRule: which flag gives which role, and what a lock and a foreign author take away.
 */
class ForumRoleRuleCest
{
    public function withoutFlagsNothingIsAdded(UnitTester $I) : void
    {
        $rule = new ForumRoleRule();
        $none = new ForumPermissions();

        $I->assertSame(['guest'], $rule->inForum(['guest'], $none, false));
        $I->assertSame(['guest'], $rule->inTopic(['guest'], $none, false, true, true));
        $I->assertSame(['guest'], $rule->atPost(['guest'], $none, false, true, true));
    }

    public function everyFlagOfAnOpenTopicOfTheAuthor(UnitTester $I) : void
    {
        $rule = new ForumRoleRule();
        $all = $this->all();
        $moderator = ForumPrivilege::ROLE_MODERATOR;
        $editor = ForumPrivilege::ROLE_EDITOR;
        $remover = ForumPrivilege::ROLE_REMOVER;

        $I->assertSame([$moderator, ForumPrivilege::ROLE_TOPIC_ADDER], $rule->inForum([], $all, true));
        $I->assertSame(
            [$moderator, ForumPrivilege::ROLE_REPLIER, ForumPrivilege::ROLE_FAST_REPLIER, ForumPrivilege::ROLE_THANKER, $editor, $remover],
            $rule->inTopic([], $all, true, true, true),
        );
        $I->assertSame([$moderator, $editor, $remover], $rule->atPost([], $all, true, true, true));
    }

    public function lockAndForeignAuthorTakeTheRights(UnitTester $I) : void
    {
        $rule = new ForumRoleRule();
        $all = $this->all();

        $I->assertSame([ForumPrivilege::ROLE_THANKER], $rule->inTopic([], $all, false, false, true));
        $I->assertSame(
            [ForumPrivilege::ROLE_REPLIER, ForumPrivilege::ROLE_FAST_REPLIER, ForumPrivilege::ROLE_THANKER],
            $rule->inTopic([], $all, false, true, false),
        );
        $I->assertSame([], $rule->atPost([], $all, false, false, true));
        $I->assertSame([], $rule->atPost([], $all, false, true, false));
    }

    private function all() : ForumPermissions
    {
        $flags = new ForumPermissions();

        foreach (ForumPermissions::FLAGS as $flag) {
            $flags->{$flag} = true;
        }

        return $flags;
    }
}
