<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\MailEntity;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Enum\BuiltInRole;
use Codeception\Attribute\Group;
use DateTimeImmutable;
use Tests\Support\FunctionalTester;

/**
 * `allowRowsAction()` of the datagrid only decides what the page SHOWS: the grids are `SecuredDatagrid`s (App\UI\Grid), which ask the
 * very same condition on the server before any handler runs. Every "forbidden" case has a twin that is allowed, so the hand made request
 * is known to be well formed.
 */
#[Group('grid')]
class GridRowPermissionsCest
{
    public function _before(FunctionalTester $I) : void
    {
        $I->loginAs(FunctionalTester::ROLE_ADMIN);
    }

    public function anAdminCannotDeleteHimselfBySignal(FunctionalTester $I) : void
    {
        $own = $this->em($I)->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);

        if ($own === null) {
            $I->fail('The fixture user TestUsername is missing.');
        }

        $uuid = $own->uuid->toString();
        $I->amOnPage($this->deleteUrl($uuid));

        $I->seeRefused(403, 'delete own account');
        $I->assertTrue($this->userExists($I, $uuid), 'The admin deleted his own account by a hand made request.');
    }

    public function anAdminDeletesAnotherUserBySignal(FunctionalTester $I) : void
    {
        $uuid = $I->createUser('gridperm')->uuid->toString();

        $I->amOnPage($this->deleteUrl($uuid));

        $I->seePageIsOk('delete another account');
        $I->assertFalse($this->userExists($I, $uuid), 'The hand made delete request does not work at all (the test request is wrong).');
    }

    public function anAdminDeletesWhatOnlyNamesTheUserToo(FunctionalTester $I) : void
    {
        $other = $I->createUser('gridperm');
        $uuid = $other->uuid->toString();
        $em = $this->em($I);

        $mail = new MailEntity(new DateTimeImmutable());
        $mail->emailTo = $other->email;
        $mail->subject = 'Hello';
        $mail->body = 'Hello';
        $em->persist($mail);

        $attempt = new UserLoginAttemptEntity(new DateTimeImmutable());
        $attempt->username = $other->username;
        $attempt->ipAddress = '203.0.113.7';
        $em->persist($attempt);
        $em->flush();
        $mailId = $mail->id;
        $attemptId = $attempt->id;
        $I->trackCreatedEntity(MailEntity::class, $mailId);
        $I->trackCreatedEntity(UserLoginAttemptEntity::class, $attemptId);

        $I->amOnPage($this->deleteUrl($uuid));

        $I->seePageIsOk('delete another account');
        $em->clear();
        $I->assertNull($em->getRepository(MailEntity::class)->find($mailId), 'The mail sent to the deleted user stayed.');
        $I->assertNull($em->getRepository(UserLoginAttemptEntity::class)->find($attemptId), 'The login attempts of the deleted user stayed.');
    }

    public function anUnknownOrLinkActionIsNotFound(FunctionalTester $I) : void
    {
        $uuid = $I->createUser('gridperm')->uuid->toString();

        // "edit" is a link, no callback; "nope" does not exist: the datagrid threw DatagridException (a 500 in production)
        foreach (['nope', 'edit'] as $action) {
            $I->amOnPage($this->deleteUrl($uuid, $action));
            $I->seeRefused(404, 'action ' . $action);
        }

        $I->assertTrue($this->userExists($I, $uuid));
    }

    /**
     * bb: the grid of the roles of a user offers "add" for a role the user does not have, "remove" for one he has.
     */
    public function aRoleIsAddedOnlyOnceAndRemovedOnlyWhenHeld(FunctionalTester $I) : void
    {
        $user = $I->createUser('gridperm');
        $userId = $user->id;
        $page = '/admin.user.edit/default/' . $user->uuid->toString() . '?';
        $em = $this->em($I);
        $role = $em->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Normal->value]);
        $I->assertNotNull($role);
        $roleId = $role->id;

        $I->amOnPage($page . $this->roleSignal('deleteRole', $roleId));
        $I->seeRefused(403, 'remove a role the user does not have');

        $I->amOnPage($page . $this->roleSignal('addRole', $roleId));
        $I->seePageIsOk('add a role');
        $I->assertSame([BuiltInRole::Normal->value], $this->roleNames($I, $userId));

        $I->amOnPage($page . $this->roleSignal('addRole', $roleId));
        $I->seeRefused(403, 'add a role the user has');

        $I->amOnPage($page . $this->roleSignal('deleteRole', $roleId));
        $I->seePageIsOk('remove a role');
        $I->assertSame([], $this->roleNames($I, $userId));
    }

    private function roleSignal(string $key, int $roleId) : string
    {
        return http_build_query(
            [
                'rolesGrid-__id' => $roleId,
                'rolesGrid-__key' => $key,
                'do' => 'rolesGrid-actionCallback',
            ],
        );
    }

    /**
     * @return list<string>
     */
    private function roleNames(FunctionalTester $I, int $userId) : array
    {
        $em = $this->em($I);
        $em->clear();
        $user = $em->find(UserEntity::class, $userId);
        $I->assertNotNull($user);
        $names = [];

        foreach ($user->roles as $role) {
            $names[] = $role->name;
        }

        return $names;
    }

    private function deleteUrl(string $id, string $action = 'delete') : string
    {
        return '/admin.user.list/?' . http_build_query(
            [
                'grid-__id' => $id,
                'grid-__key' => $action,
                'do' => 'grid-actionCallback',
            ],
        );
    }

    private function userExists(FunctionalTester $I, string $uuid) : bool
    {
        $em = $this->em($I);
        $em->clear();

        return $em->getRepository(UserEntity::class)->findOneBy(['uuid' => $uuid]) !== null;
    }

    private function em(FunctionalTester $I) : EntityManagerDecorator
    {
        return $I->grabService(EntityManagerDecorator::class);
    }
}
