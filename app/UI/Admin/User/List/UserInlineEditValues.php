<?php declare(strict_types=1);

namespace App\UI\Admin\User\List;

/**
 * class UserInlineEditValues
 *
 * @package App\UI\Admin\User\List
 */
#[\AllowDynamicProperties]
final class UserInlineEditValues
{
    public string $name;

    public string $surname;

    public string $username;

    public string $email;

    public int $isActive;
}
