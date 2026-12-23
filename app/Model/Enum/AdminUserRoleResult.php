<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * How taking a role from an account, or giving it one, ended. Nothing was changed unless it is `Changed`.
 */
enum AdminUserRoleResult
{
    case Changed;

    /** the role is Admin and the account is the last active administrator (`Model\Service\LastAdministratorService`) */
    case LastAdministrator;
}
