<?php declare(strict_types=1);

namespace Tests\Integration;

use App\ConsoleModule\Scheduler\CommandJob;
use Contributte\Scheduler\IScheduler;
use Tests\Support\IntegrationTester;

/**
 * The crons of bb (config/scheduler.neon): the scheduler of the container has exactly the job of the mail queue, every
 * minute, and the cleanup, every hour.
 */
class SchedulerContainerCest
{
    public function theSchedulerSendsTheMailQueueEveryMinute(IntegrationTester $I) : void
    {
        $scheduler = $I->grabService(IScheduler::class);
        $jobs = $scheduler->getAll();

        $I->assertSame(['cleanup', 'mailQueue'], array_keys($jobs));
        $job = $scheduler->get('mailQueue');
        $I->assertInstanceOf(CommandJob::class, $job);
        $I->assertSame('mail:send-queue', $job->getCommand()->getName());
        $I->assertSame('* * * * *', $job->getExpression()->getExpression());
    }

    public function theSchedulerCleansUpEveryHour(IntegrationTester $I) : void
    {
        $job = $I->grabService(IScheduler::class)->get('cleanup');

        $I->assertInstanceOf(CommandJob::class, $job);
        $I->assertSame('app:cleanup', $job->getCommand()->getName());
        $I->assertSame('17 * * * *', $job->getExpression()->getExpression());
    }
}
