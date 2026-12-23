<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\EntityManagerDecorator;
use Nette\Neon\Entity;
use Nette\Neon\Neon;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Tests\Support\IntegrationTester;

/**
 * The metadata and the query cache of Doctrine are in files in the application and in memory in the tests (config/env/testDatabase.neon):
 * from the files the web server of the tests read the mapping of the entities from before a change for an hour (2026-12-23: a broken column
 * name and a 200 from a direct `codecept run Functional`).
 */
class DoctrineCachesOfTheTestsCest
{
    public function theTestsShareNoCache(IntegrationTester $I) : void
    {
        $configuration = $I->grabService(EntityManagerDecorator::class)->getConfiguration();

        $I->assertInstanceOf(ArrayAdapter::class, $configuration->getMetadataCache());
        $I->assertInstanceOf(ArrayAdapter::class, $configuration->getQueryCache());
    }

    public function theApplicationKeepsThemInFiles(IntegrationTester $I) : void
    {
        $config = Neon::decodeFile(__DIR__ . '/../../config/ext/nettrine.neon');
        assert(is_array($config) && is_array($config['nettrine.orm']) && is_array($config['nettrine.orm']['managers']));
        $manager = $config['nettrine.orm']['managers']['default'];
        assert(is_array($manager));
        $cache = $manager['defaultCache'];

        $I->assertInstanceOf(Entity::class, $cache);
        $I->assertSame(FilesystemAdapter::class, $cache->value);
    }
}
