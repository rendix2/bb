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
    private string|array $setting;

    public function __construct(string|array $setting)
    {
        $this->setting = $setting;
    }

    public function get() : string|array
    {
        return $this->setting;
    }
}
