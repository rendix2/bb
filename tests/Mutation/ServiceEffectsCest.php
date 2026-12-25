<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\BanEntity;
use App\Model\Enum\BanScope;
use App\Model\Service\BanAdminService;
use App\Model\Service\BanService;
use Tests\Support\MutationTester;

/**
 * A ban and its removal count at once, also within the request that made them.
 *
 * Target: app/Model/Service/BanAdminService.php
 * Missed because: no test asked before and after within one container
 * Found: 2026-12-25 by `make infection`
 */
class ServiceEffectsCest
{
    public function savedAndDeletedBanCountAtOnce(MutationTester $I) : void
    {
        $bans = $I->grabService(BanService::class);
        $admin = $I->grabService(BanAdminService::class);
        $moderator = $I->createUser('mutbanner');
        $user = $I->createUser('mutbanned');
        $I->assertNull($bans->find($user, null, '203.0.113.90', BanScope::Writing));

        $ban = $admin->saveBan(null, $user->username, null, null, BanScope::Writing, 'Mutation', null, $moderator);
        $I->trackCreatedEntity(BanEntity::class, $ban->id);
        $I->assertNotNull($bans->find($user, null, '203.0.113.90', BanScope::Writing));

        $admin->deleteBan($ban);
        $I->assertNull($bans->find($user, null, '203.0.113.90', BanScope::Writing));
    }
}
