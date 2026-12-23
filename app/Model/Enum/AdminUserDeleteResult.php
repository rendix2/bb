<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * How `UserFacade::delete()` (an administrator deletes an account) ended. Nothing was deleted unless it is `Deleted`.
 */
enum AdminUserDeleteResult
{
    case Deleted;

    /** the account is the last active administrator (`Model\Service\LastAdministratorService`) */
    case LastAdministrator;
}
