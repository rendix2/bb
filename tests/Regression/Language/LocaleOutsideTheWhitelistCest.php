<?php declare(strict_types=1);

namespace Tests\Regression\Language;

use Contributte\Translation\Translator;
use Tests\Support\RegressionTester;

/**
 * Symptom: `?locale=csx` (or `?locale=cs/`) was taken as the language of the page.
 * Cause: `Contributte\Translation\LocaleResolver` compares only the first two characters with the whitelist and returns the WHOLE string, so
 *        the locale of the translator was `csx`; the path of a mail template is built from it, the file does not exist, and the error came
 *        only for an EXISTING account (the forgotten password told whether an account exists).
 * Fix: the routes filter `locale` (`Route::FilterIn` in `App\Core\RouterFactory`): a value that is not exactly one of the whitelist matches
 *      no route (404).
 * Found: 2026-12-23 (crosscheck).
 * Fails without the fix: the page of `?locale=csx` is shown (the locale of the translator is `csx`).
 */
class LocaleOutsideTheWhitelistCest
{
    public function addressLocaleOutsideTheWhitelistIsRefused(RegressionTester $I) : void
    {
        $asked = ['csx', 'cs/', 'en-US', 'EN', '../cs', 'sk ', 'de', ''];

        foreach ($asked as $locale) {
            $I->seePageIsRefused('/web.user.login/?locale=' . rawurlencode($locale), 404);
            $I->seePageIsRefused('/web.user.forget-password.request/?locale=' . rawurlencode($locale), 404);
        }

        $accepted = ['cs', 'en', 'sk'];

        foreach ($accepted as $locale) {
            $I->amOnPage('/web.user.login/?locale=' . $locale);
            $I->assertSame($locale, $I->grabService(Translator::class)->getLocale());
        }
    }
}
