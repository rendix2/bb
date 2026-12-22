<?php declare(strict_types=1);

namespace App\Settings;

use DateInterval;
use Nette\Utils\DateTime;

/**
 * Description of StartDay
 *
 * @author rendix2
 * @package App\Settings
 */
class StartDay extends Setting
{
    public function getDiff() : DateInterval
    {
        $start = new DateTime($this->get());
        $end   = new DateTime();

        return $end->diff($start);
    }

    public function getRunningDays() : int
    {
        return (int) $this->getDiff()->days;
    }
}
