<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\RouterFactory;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Tests\Support\MutationTester;

/**
 * The addresses of the application: what the router generates for a presenter and what it reads from a path.
 *
 * Target: app/Core/RouterFactory.php
 * Missed because: the pages were opened by some addresses only, nothing said what an address has to look like
 * Found: 2026-12-23 by `make infection`
 */
class RouterFactoryCest
{
    private const string UUID = 'ffffffff-1111-2222-3333-444444444444';

    private const string IMAGE = '0123456789abcdef0123456789abcdef.webp';

    public function linksAreGeneratedShort(MutationTester $I) : void
    {
        $links = [
            '' => ['Web:Home', 'default', []],
            'web.home/edit/5' => ['Web:Home', 'edit', ['id' => 5]],
            'web.home/edit/' . self::UUID => ['Web:Home', 'edit', ['uuid' => self::UUID]],
            'forum.topic.view/' . self::UUID => ['Forum:Topic:View', 'default', ['uuid' => self::UUID]],
            'forum.topic.view/reply/' . self::UUID => ['Forum:Topic:View', 'reply', ['uuid' => self::UUID]],
            'admin.ban.edit/default/5' => ['Admin:Ban:Edit', 'default', ['id' => 5]],
            'web.user.login/' => ['Web:User:Login', 'default', []],
        ];
        $router = new RouterFactory()->create();
        $base = new UrlScript('http://example.com/', '/');

        foreach ($links as $path => [$presenter, $action, $parameters]) {
            $url = $router->constructUrl(
                [
                    'presenter' => $presenter,
                    'action' => $action,
                ] + $parameters,
                $base,
            );

            $I->assertSame('http://example.com/' . $path, $url);
        }
    }

    public function pathsAreReadAsThePresenterAndItsParameters(MutationTester $I) : void
    {
        $I->assertEquals(
            [
                'presenter' => 'Web:Home',
                'action' => 'default',
            ],
            $this->match(''),
        );
        $I->assertEquals(
            [
                'presenter' => 'Web:Image',
                'action' => 'default',
                'scope' => 'avatars',
                'filter' => 'avatar48',
                'name' => self::IMAGE,
            ],
            $this->match('cache/avatars/_avatar48/' . self::IMAGE),
        );
        $I->assertEquals(
            [
                'presenter' => 'Forum:Topic:View',
                'action' => 'default',
                'uuid' => self::UUID,
            ],
            $this->match('forum.topic.view/' . self::UUID),
        );
        $I->assertEquals(
            [
                'presenter' => 'Forum:Topic:View',
                'action' => 'reply',
                'uuid' => self::UUID,
            ],
            $this->match('forum.topic.view/reply/' . self::UUID),
        );
        $I->assertEquals(
            [
                'presenter' => 'Web:Home',
                'action' => 'edit',
                'id' => '5',
            ],
            $this->match('web.home/edit/5'),
        );
        // what is neither an id nor a uuid is the name of an action, never a parameter
        $I->assertEquals(
            [
                'presenter' => 'Forum:Topic:View',
                'action' => 'edit',
            ],
            $this->match('forum.topic.view/edit'),
        );
        $I->assertNull($this->match('web.home/edit/abc'));
    }

    /**
     * @return array<mixed>|null
     */
    private function match(string $path) : ?array
    {
        $url = new UrlScript('http://example.com/' . $path, '/');

        return new RouterFactory()->create()->match(new Request($url));
    }
}
