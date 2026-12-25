<?php declare(strict_types=1);

namespace App\Core;

use Nette\Application\Routers\Route;
use Nette\Application\Routers\RouteList;
use Ramsey\Uuid\Uuid;

final class RouterFactory
{
    /**
     * The locales of the application = `translation: locales: whitelist` of config/ext/translation.neon (`RouterFactoryLocalesCest` compares
     * them). contributte/translation compares only the FIRST TWO characters of `?locale=` with its whitelist and takes the whole string
     * (`csx`, `cs/`), so the address is checked here: the filter of the route (`Route::FilterIn` of nette/application, nothing of our own)
     * matches no route for another value, and the page is a 404.
     */
    public const array LOCALES = ['cs', 'en', 'sk'];

    public function create() : RouteList
    {
        $router = new RouteList();
        $locale = [
            Route::FilterIn => static fn (mixed $value) : ?string => is_string($value) && in_array($value, self::LOCALES, true) ? $value : null,
        ];

        // a uuid from the query (?uuid=abc) is not checked by any mask: a text that is not one matches no page (a 404, not the 500 of the column type)
        $uuidInTheQuery = [
            Route::FilterIn => static function (array $params) : ?array {
                $uuid = $params['uuid'] ?? null;

                return $uuid === null || (is_string($uuid) && Uuid::isValid($uuid)) ? $params : null;
            },
        ];

        // thumbnails of contributte/imagist outside www/ (config/ext/imagist.neon), the address it generates for n:img
        $router->addRoute(
            'cache/<scope avatars|ranks>/_<filter avatar128|avatar48|rank>/<name [a-zA-Z0-9]{32}\.webp>',
            [
                'presenter' => 'Web:Image',
                'action' => 'default',
                'locale' => $locale,
            ],
        );

        // the default action addressed by uuid without "/default/" (/forum.topic.view/<uuid>); first, so links are generated short
        $router->addRoute(
            '<presenter>/<uuid>',
            [
                'action' => 'default',
                'locale' => $locale,
                'uuid' => [
                    Route::Pattern => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}',
                ],
            ],
        );

        $router->addRoute(
            '<presenter>/<action>/<uuid>',
            [
                'locale' => $locale,
                'uuid' => [
                    Route::Pattern => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}',
                ],
            ],
        );

        $router->addRoute(
            '<presenter>/<action>/<id>',
            [
                '' => $uuidInTheQuery,
                'locale' => $locale,
                'id' => [
                    Route::Pattern => '\d+',
                ],
            ],
        );

        $router->addRoute(
            '<presenter>/<action>',
            [
                '' => $uuidInTheQuery,
                'presenter' => 'Web:Home',
                'action' => 'default',
                'locale' => $locale,
            ],
        );

        return $router;
    }
}
