<?php declare(strict_types=1);

namespace App\Settings;

use DateInterval;
use Nette\Utils\DateTime;
use Psr\Clock\ClockInterface;

/**
 * Description of StartDay
 *
 * @author rendix2
 * @package App\Settings
 */
class StartDay extends Setting
{
    public function __construct(
        string $setting,
        private readonly ClockInterface $clock,
    )
    {
        parent::__construct($setting);
    }

    public function getDiff() : DateInterval
    {
        $start = DateTime::from($this->get());
        $end   = $this->clock->now();

        return $end->diff($start);
    }

    public function getRunningDays() : int
    {
        return (int) $this->getDiff()->days;
    }
}
