<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * No hand written CSS selector either (`'#frm-loginForm'`, `'.card'`, `'table tr[data-id]'`): `Locator::find()`,
 * `Locator::firstElement()` ... build it. A CSS selector written by hand is one inside them too (decided by the user 2026-12-23): only a
 * bare element name is fine there (`Locator::firstElement('nav')`). JavaScript in executeJS() is not a path.
 *
 * A path in an Acceptance test (and in the suites Smoke, Negative, Security, Performance, written after it: the older Integration / Regression / Mutation tests are converted when they are touched) is written with `Codeception\Util\Locator` (`Locator::find('button', ['name' => 'login'])`,
 * `Locator::firstElement('nav')`, `Locator::combine(...)`), not as a raw XPath string (`'//button[@name="login"]'`):
 * the Locator is readable, escapes the values and is one way to write a path everywhere. (The DomCrawler adapters of the Functional
 * tests, `tests/Support/Grid`, parse HTML and are not an Acceptance path.)
 */
class AcceptancePathsUseLocatorCest
{
    /** the suites that only browse the application: every literal that looks like an id / a class is a selector */
    private const array BROWSER_DIRECTORIES = ['Acceptance', 'Support/Step', 'Smoke', 'Negative', 'Security', 'Performance', 'E2E'];

    /**
     * the suites that read pages in the process of the test (decided by the user 2026-12-22: Locator everywhere): a string is a selector
     * only where a method takes one, so a file name like '.json' is left alone (`Support/Grid` adapters are not paths)
     */
    private const array PROCESS_DIRECTORIES = ['Functional', 'Integration', 'Regression', 'Mutation', 'Mail', 'Concurrency'];

    /**
     * What `Locator::find()` cannot express yet (a descendant, a part of an attribute, one of several classes), file => how many places.
     * A list that only shrinks: a new place fails, a converted one fails until the number is lowered.
     */
    private const array NOT_YET = [
        'Functional/FormIconsCest.php' => 2,
        'Functional/PrivateMessageCest.php' => 3,
        'Functional/UserAvatarCest.php' => 4,
        'Functional/UserProfileCest.php' => 2,
        'Integration/AdminBanPagesCest.php' => 1,
        'Integration/AdminFaqPagesCest.php' => 4,
        'Integration/AdminFilePagesCest.php' => 1,
        'Integration/AdminForumPagesCest.php' => 4,
        'Integration/AdminGroupPagesCest.php' => 1,
        'Integration/AdminLanguagePagesCest.php' => 2,
        'Integration/AdminMailPagesCest.php' => 2,
        'Integration/AdminRankPagesCest.php' => 3,
        'Integration/AdminReportPagesCest.php' => 3,
        'Integration/AdminUserForumPagesCest.php' => 4,
        'Integration/DeletePagesCest.php' => 4,
        'Integration/ForumJumpCest.php' => 4,
        'Integration/ForumReadingPagesCest.php' => 5,
        'Integration/LockPagesCest.php' => 3,
        'Integration/ModerationReportsPagesCest.php' => 6,
        'Integration/PollPagesCest.php' => 2,
        'Integration/PostEditPagesCest.php' => 3,
        'Integration/PostHistoryPagesCest.php' => 15,
        'Integration/PrivateMessagePagesCest.php' => 14,
        'Integration/RegistrationSpamCest.php' => 1,
        'Integration/ReportPagesCest.php' => 4,
        'Integration/SearchPagesCest.php' => 13,
        'Integration/ThankWatchPagesCest.php' => 1,
        'Integration/TopicCreatePagesCest.php' => 3,
        'Integration/TopicListsPagesCest.php' => 4,
        'Integration/TopicMovePagesCest.php' => 4,
        'Integration/TopicReplyPagesCest.php' => 3,
        'Integration/UserFavouritePagesCest.php' => 6,
        'Integration/UserListPagesCest.php' => 12,
        'Integration/UserProfilePagesCest.php' => 12,
        'Integration/UserSettingsPagesCest.php' => 1,
        'Integration/UserWatchesAndThanksPagesCest.php' => 11,
        'Regression/Grid/FilterTextIsNotARegularExpressionCest.php' => 2,
        'Regression/Grid/GridTextsAreTranslatedCest.php' => 1,
    ];

    /** the selector argument of the page methods written as a string: `see($text, 'table')`, `seeElement('[data-x]')` */
    private const string CALL_PATTERN = '~\$I->(?:see|dontSee)\((?:[^;\n]*?), [\'"][^\'"\n]+[\'"]\)'
        . '|\$I->(?:seeElement|dontSeeElement|seeCheckboxIsChecked|dontSeeCheckboxIsChecked|checkOption|grabValueFrom|grabAttributeFrom|grabTextFrom)'
        . '\(\s*[\'"]'
        . '|\$I->(?:submitForm|seeNumberOfElements)\(\s*[\'"][^\'"\n]*(?:[#.\[]| > )~';

    /** a literal that starts like an id / a class, or an element method whose first argument has CSS syntax */
    private const string CSS_PATTERN = '~(?<!querySelector\()(?<!querySelectorAll\()[\'"][#.][A-Za-z_]'
        . '|->(?:click|doubleClick|see|dontSee|seeElement|dontSeeElement|waitForElement\w*|grab\w+From|grabMultiple|moveMouseOver|scrollTo)'
        . '\(\s*(?:\'[^\'\n]*(?:\[| > |#)[^\'\n]*\'|"[^"\n]*(?:\[| > |#)[^"\n]*")~';

    /** more than an element name handed to a Locator method: `firstElement('table > tbody > tr')` is a hand written CSS selector too */
    private const string WRAPPED_PATTERN = '~Locator::(?:find|firstElement|lastElement|contains|elementAt|combine)\(\s*'
        . '(?:\'[^\'\n]*[ >\[#.:][^\'\n]*\'|"[^"\n]*[ >\[#.:][^"\n]*")~';

    public function noNewHandWrittenSelector(UnitTester $I) : void
    {
        // one place once, whichever patterns find it
        $places = array_unique(
            array_merge(
                $this->violations($I, self::CSS_PATTERN, self::BROWSER_DIRECTORIES),
                $this->violations($I, self::CALL_PATTERN, self::PROCESS_DIRECTORIES),
                $this->violations($I, self::WRAPPED_PATTERN, array_merge(self::BROWSER_DIRECTORIES, self::PROCESS_DIRECTORIES)),
                // a string literal that starts with `//`, `(//`, `./` or `.//` is an XPath
                $this->violations($I, '~[\'"]\(?\.?//~', array_merge(self::BROWSER_DIRECTORIES, self::PROCESS_DIRECTORIES)),
            ),
        );
        $found = [];

        foreach ($places as $place) {
            $file = Strings::before($place, ':') ?? $place;
            $found[$file] = ($found[$file] ?? 0) + 1;
        }

        ksort($found);

        $I->assertSame(
            self::NOT_YET,
            $found,
            "Write the selector with Codeception\\Util\\Locator, not as a CSS / XPath string (NOT_YET only shrinks):\n" . implode("\n", $places),
        );
    }

    /**
     * @param list<string> $directories
     * @return list<string> file:line of every match in the tests of the directories
     */
    private function violations(UnitTester $I, string $pattern, array $directories) : array
    {
        $root = dirname(__DIR__);
        $violations = [];
        $scanned = 0;

        foreach ($directories as $directory) {
            if (!is_dir($root . '/' . $directory)) {
                continue;
            }

            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $directory, \FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                    continue;
                }

                $scanned++;
                $content = (string) file_get_contents($file->getPathname());

                if ((int) preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE) > 0) {
                    foreach ($matches[0] as [, $offset]) {
                        $violations[] = substr($file->getPathname(), strlen($root) + 1) . ':' . (substr_count(substr($content, 0, $offset), "\n") + 1);
                    }
                }
            }
        }

        $I->assertGreaterThan(0, $scanned, 'The scan did not find the Acceptance tests.');

        return $violations;
    }
}
