<?php declare(strict_types=1);

namespace Tests\Regression\Ui;

use Nette\Utils\FileSystem;
use Tests\Support\RegressionTester;

/**
 * Symptom: every forum page ran a script of a foreign server (Font Awesome 5.0.6 from use.fontawesome.com), although the icons
 * are a package of the application.
 * Cause: a line of the old layout taken over into Forum/@layout.latte.
 * Fix: the line is gone, assets/forum.js imports the styles of the npm package.
 * Found: 2026-12-23, review of the commits
 * Fails without the fix: the layout names use.fontawesome.com and forum.js does not import the package.
 */
class ForumLoadsItsIconsFromTheApplicationCest
{
    public function theIconsComeFromThePackage(RegressionTester $I) : void
    {
        $root = dirname(__DIR__, 3);

        $I->assertStringNotContainsString('use.fontawesome.com', FileSystem::read($root . '/app/UI/Forum/@layout.latte'));
        $I->assertStringContainsString("import '@fortawesome/fontawesome-free/css/all.css';", FileSystem::read($root . '/assets/forum.js'));
    }
}
