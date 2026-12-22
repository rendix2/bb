<?php declare(strict_types=1);

namespace Tests\Regression\Ui;

use Nette\Localization\Translator;
use Tests\Support\RegressionTester;

/**
 * Symptom: the user saw bare keys such as messages.operationFailed
 * Cause: the pages use the shared keys messages.*, but there was no messages.*.json
 * Fix: app/Core/Translations/messages.{cs,en}.json, as in web-project
 * Found: 2026-11-19
 * Fails without the fix: without messages.cs.json the key comes back untranslated
 */
class SharedMessagesAreTranslatedCest
{
    public function theSharedMessagesAreTranslated(RegressionTester $I) : void
    {
        $translator = $I->grabService(Translator::class);

        foreach (['operationFailed', 'yes', 'no', 'select'] as $key) {
            $text = (string) $translator->translate('messages.' . $key);

            $I->assertNotSame('messages.' . $key, $text, 'messages.' . $key . ' is not translated.');
        }

        $I->assertSame('Operace se nezdařila.', (string) $translator->translate('messages.operationFailed'));
    }
}
