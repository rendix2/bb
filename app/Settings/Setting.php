<?php declare(strict_types=1);

namespace App\Settings;

/**
 * Description of Setting
 *
 * @author rendix2
 * @package App\Settings
 */
abstract class Setting
{
    public function __construct(
        private readonly string|array $setting,
    )
    {
    }

    public function get() : string|array
    {
        return $this->setting;
    }
}
