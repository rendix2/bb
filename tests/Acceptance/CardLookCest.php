<?php declare(strict_types=1);

namespace Tests\Acceptance;

use Codeception\Util\Locator;
use PHPUnit\Framework\Assert;
use Tests\Support\AcceptanceTester;

/**
 * Every card looks the same: the same corners and a shadow (one `.card` rule in assets/styles.css; a card carries no `shadow*` or
 * `rounded*` class of its own and a `.card-group` is a row of SEPARATE cards, not one glued block). Measured in a real browser from
 * the computed style of every `.card` - a class list in a template can lie, the computed style cannot.
 */
class CardLookCest
{
    public function everyCardHasTheSameCornersAndShadow(AcceptanceTester $I) : void
    {
        $I->resizeWindow(1500, 1200);

        $scan = static function () use ($I) : array {
            $I->wait(1);

            /** @var list<array{radius: string, shadow: string, cls: string}> $found */
            $found = $I->executeJS(
                <<<'JS'
                    // a card under the mouse is lifted on purpose (the home page): its hover state is not its look
                    return Array.from(document.querySelectorAll('.card')).filter(function (card) {
                        return !card.matches(':hover');
                    }).map(function (card) {
                        var s = getComputedStyle(card);
                        return {
                            radius: [s.borderTopLeftRadius, s.borderTopRightRadius, s.borderBottomRightRadius, s.borderBottomLeftRadius].join(' '),
                            shadow: s.boxShadow,
                            cls: card.className
                        };
                    });
    JS,
            );

            return $found;
        };

        $measure = static function (string $page) use ($I, $scan) : array {
            $I->amOnPage($page);

            return $scan();
        };

        $found = [];

        // bb: the pages of the forum and of the administration that exist here
        $pages = ['/', '/web.user.login/', '/web.user.registration/', '/web.user.forget-password.request/', '/forum.index/', '/forum.search/'];

        foreach ($pages as $page) {
            $found[$page] = $measure($page);
        }

        $I->amOnPage('/web.user.login/');
        $I->fillField('username', 'TestUsername');
        $I->fillField('password', 'secret');
        $I->click(Locator::find('button', ['name' => 'login']));
        $I->wait(1);

        $adminPages = [
            '/admin.user.list/',
            '/admin.user.create/',
            '/admin.role.list/',
            '/admin.role.create/',
            '/admin.category.create/',
            '/admin.forum.create/',
            '/admin.group.create/',
            '/admin.rank.create/',
            '/admin.dashboard/',
            '/web.user.edit/',
            '/web.user.change-password/',
            '/web.user.change-email/',
        ];

        foreach ($adminPages as $page) {
            $found[$page] = $measure($page);
        }

        // bb: the forum has a layout and a stylesheet of its own; the preview of a private message is a card without any data
        $I->amOnPage('/forum.pm.create/');
        $I->fillField('recipients', 'TestUsername');
        $I->fillField('subject', 'Cards');
        $I->fillField('text', 'Cards');
        $I->click(Locator::find('input', ['name' => 'preview']));
        $I->waitForElementVisible(Locator::find('div', ['class' => 'card mb-3 pm-preview']));
        $found['/forum.pm.create/'] = $scan();

        $radii = [];
        $shadows = [];
        $cards = 0;
        $problems = [];

        foreach ($found as $page => $pageCards) {
            foreach ($pageCards as $card) {
                $cards++;
                $radii[$card['radius']][] = $page . ' ' . $card['cls'];
                $shadows[$card['shadow']][] = $page . ' ' . $card['cls'];

                if ($card['shadow'] === 'none') {
                    $problems[] = $page . ': a card without a shadow (' . $card['cls'] . ')';
                }
            }
        }

        Assert::assertGreaterThan(8, $cards, 'The scan did not find the cards.');
        Assert::assertSame([], array_slice($problems, 0, 15), implode("\n", array_slice($problems, 0, 15)));
        Assert::assertCount(1, $radii, "The cards have different corners:\n" . $this->describe($radii));
        Assert::assertCount(1, $shadows, "The cards have different shadows:\n" . $this->describe($shadows));
    }

    /**
     * @param array<string, list<string>> $groups
     */
    private function describe(array $groups) : string
    {
        $lines = [];

        foreach ($groups as $style => $cards) {
            $lines[] = $style . ' x' . count($cards) . ' e.g. ' . $cards[0];
        }

        return implode("\n", $lines);
    }
}
