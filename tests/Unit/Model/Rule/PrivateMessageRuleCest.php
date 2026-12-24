<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Entity\PrivateMessageThreadEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\PrivateMessageRecipientProblem;
use App\Model\Rule\PrivateMessageRule;
use DateTimeImmutable;
use Tests\Support\UnitTester;

class PrivateMessageRuleCest
{
    public function theUsernamesAreParsed(UnitTester $I) : void
    {
        $rule = new PrivateMessageRule();

        $I->assertSame(['anna', 'Bob', 'c d'], $rule->parseUsernames(" anna, Bob;\n\n c d ,"));
        $I->assertSame([], $rule->parseUsernames(' , '));
    }

    public function theSubjectIsNotEmptyNorLongerThanTheColumn(UnitTester $I) : void
    {
        $rule = new PrivateMessageRule();

        $I->assertFalse($rule->isSubjectValid(''));
        $I->assertTrue($rule->isSubjectValid(str_repeat('č', 1024)));
        $I->assertFalse($rule->isSubjectValid(str_repeat('č', 1025)));
    }

    public function theRecipientIsAnotherActiveAccount(UnitTester $I) : void
    {
        $rule = new PrivateMessageRule();
        $author = $this->user(1);

        $I->assertNull($rule->problemOfRecipient($this->user(2), $author));
        $I->assertSame(PrivateMessageRecipientProblem::Unknown, $rule->problemOfRecipient(null, $author));
        $I->assertSame(PrivateMessageRecipientProblem::Unknown, $rule->problemOfRecipient($this->user(2, false), $author));
        $I->assertSame(PrivateMessageRecipientProblem::Self, $rule->problemOfRecipient($this->user(1), $author));
    }

    public function theThreadHasTwentyParticipantsAtMost(UnitTester $I) : void
    {
        $I->assertFalse(new PrivateMessageRule()->isTooMany(20));
        $I->assertTrue(new PrivateMessageRule()->isTooMany(21));
    }

    public function theFounderIsTheAuthorOfTheThread(UnitTester $I) : void
    {
        $rule = new PrivateMessageRule();
        $thread = new PrivateMessageThreadEntity(new DateTimeImmutable('2026-01-01'));
        $thread->user = $this->user(1);

        $I->assertTrue($rule->isFounder($thread, $this->user(1)));
        $I->assertFalse($rule->isFounder($thread, $this->user(2)));
        // the account of the founder was deleted
        $thread->user = null;
        $I->assertFalse($rule->isFounder($thread, $this->user(1)));
    }

    public function theFirstWhoAlreadyTakesPartIsNamed(UnitTester $I) : void
    {
        $rule = new PrivateMessageRule();
        $third = $this->user(3);

        $I->assertSame($third, $rule->alreadyParticipating([1, 3], [$this->user(2), $third]));
        $I->assertNull($rule->alreadyParticipating([1, 3], [$this->user(2)]));
    }

    public function theAutomaticMessageGoesToAnotherActiveAccount(UnitTester $I) : void
    {
        $rule = new PrivateMessageRule();
        $author = $this->user(1);

        $I->assertTrue($rule->isAutomaticMessageSent($author, $this->user(2)));
        $I->assertFalse($rule->isAutomaticMessageSent($author, $this->user(1)));
        $I->assertFalse($rule->isAutomaticMessageSent($author, $this->user(2, false)));
    }

    private function user(int $id, bool $active = true) : UserEntity
    {
        $user = new UserEntity(new DateTimeImmutable('2026-01-01'));
        $user->id = $id;
        $user->isActive = $active;

        return $user;
    }
}
