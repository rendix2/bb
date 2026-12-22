<?php declare(strict_types=1);

namespace Tests\Functional;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use GuzzleHttp\Client;
use Psr\Http\Message\ResponseInterface;
use Tests\Support\FunctionalTester;

/**
 * Every page of the application is sent with the security headers (config/common.neon, `http:`), as in web-project. There is no
 * Content-Security-Policy yet, and static files are answered by Apache alone, without these headers.
 */
class SecurityHeadersCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('pages')]
    public function thePageIsSentWithTheSecurityHeaders(FunctionalTester $I, Example $example) : void
    {
        $page = (string) $example[0];

        $response = $I->executeInGuzzle(static fn (Client $client) : ResponseInterface => $client->get($page));
        $I->assertInstanceOf(ResponseInterface::class, $response);
        $I->assertSame(200, $response->getStatusCode());

        $I->assertSame('DENY', $response->getHeaderLine('X-Frame-Options'));
        $I->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $I->assertSame('strict-origin-when-cross-origin', $response->getHeaderLine('Referrer-Policy'));
        $I->assertSame('max-age=31536000', $response->getHeaderLine('Strict-Transport-Security'));
    }

    /**
     * @return list<array{string}>
     */
    protected function pages() : array
    {
        return [['/'], ['/web.user.login/'], ['/web.user.registration/']];
    }
}
