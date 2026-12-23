<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Nette\Application\BadRequestException;
use Tests\Support\RegressionTester;

/**
 * The list of the users offers no deletion of the own account.
 *
 * Symptom: the administrator saw the button "delete" in his own row, and the hand made request reached the deletion (refused only by
 * `AccountDeletionFacade`).
 * Cause: the condition of the row compared the id (int) with `(string)` of the signed in one, so it was always true.
 * Fix: `OwnAccountRule` (from web-project); `SecuredDatagrid` asks the same condition for the request.
 * Found: 2026-12-23, when the row conditions of the grids were read.
 * Fails without the fix: the own row has the link, the request is not a 403.
 */
class TheAdministratorIsOfferedToDeleteOwnAccountCest
{
    public function theOwnRowHasNoDeletionAndTheRequestIsRefused(RegressionTester $I) : void
    {
        $other = $I->createUser('deletable');
        $I->loginAsAdmin();
        $own = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $I->assertNotNull($own);
        $ownUuid = $own->uuid->toString();

        $I->amOnPage('/admin.user.list/?grid-perPage=all');
        $links = array_filter(
            $I->grabMultiple(Locator::find('a', ['href']), 'href'),
            static fn (string $link) : bool => str_contains($link, 'grid-__key=delete'),
        );

        $I->assertNotSame([], array_filter($links, static fn (string $link) : bool => str_contains($link, $other->uuid->toString())));
        $I->assertSame([], array_filter($links, static fn (string $link) : bool => str_contains($link, $ownUuid)), 'The own row offers the deletion.');

        $code = null;

        try {
            $I->amOnPage(
                '/admin.user.list/?' . http_build_query(
                    [
                        'grid-__id' => $ownUuid,
                        'grid-__key' => 'delete',
                        'do' => 'grid-actionCallback',
                    ],
                ),
            );
        } catch (BadRequestException $exception) {
            $code = $exception->getHttpCode();
        }

        $I->assertSame(403, $code);
    }
}
