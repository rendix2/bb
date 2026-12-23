<?php declare(strict_types=1);

namespace App\Core;

/**
 * A presenter a banned visitor still sees: BanGuard does not redirect from it. An interface, so that app/Core names no class of app/UI
 * (deptrac.yaml).
 */
interface ShownToBanned
{
}
