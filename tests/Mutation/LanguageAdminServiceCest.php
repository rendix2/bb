<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\DefaultLanguageService;
use App\Database\EntityManagerDecorator;
use App\Model\Rule\LanguageRemovalRule;
use App\Model\Service\AdminException;
use App\Model\Service\LanguageAdminService;
use App\Settings\AppDir;
use Contributte\Translation\Translator;
use Nette\Utils\FileSystem;
use Nette\Utils\Random;
use Psr\Clock\ClockInterface;
use Tests\Support\MutationTester;

/**
 * The missing translations of a language are named by their paths in app/, in order; a language that cannot be added is named.
 *
 * Target: app/Model/Service/LanguageAdminService.php
 * Missed because: the tests had no language with more than one translation missing and did not look at the paths
 * Found: 2026-12-24 by `make infection`
 */
class LanguageAdminServiceCest
{
    private string $dir;

    public function _before() : void
    {
        $this->dir = sys_get_temp_dir() . '/lang-' . Random::generate(12);
    }

    public function _after() : void
    {
        FileSystem::delete($this->dir);
    }

    public function theMissingTranslationsAreSortedPathsInTheApplication(MutationTester $I) : void
    {
        foreach (['z.cs.json', 'a/x.cs.json', 'm.cs.json', 'm.sk.json'] as $file) {
            FileSystem::write($this->dir . '/' . $file, '{}');
        }

        $service = new LanguageAdminService(
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(Translator::class),
            $I->grabService(DefaultLanguageService::class),
            new AppDir($this->dir . '/'),
            new LanguageRemovalRule(),
            $I->grabService(ClockInterface::class),
        );

        $I->assertSame(['a/x.sk.json', 'z.sk.json'], $service->missingTranslations('sk'));
    }

    public function theRefusedLanguageIsNamed(MutationTester $I) : void
    {
        try {
            $I->grabService(LanguageAdminService::class)->add('xx');
            $I->fail('Added a language without translations.');
        } catch (AdminException $exception) {
            $I->assertSame(['locale' => 'xx'], $exception->parameters);
        }
    }
}
