<?php declare(strict_types=1);

namespace App\Core;

/**
 * A presenter that logs the visitor in by the cookie itself (in its startup()): AutoLoginService leaves it alone. An interface, so that
 * app/Core names no class of app/UI (deptrac.yaml).
 */
interface HandlesItsOwnLogin
{
}
