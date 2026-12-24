<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Database\EntityManagerDecorator;
use App\Database\Types\IpAddressType;
use App\Model\Entity\GeoIpCacheEntity;
use Contributte\Guzzlette\ClientFactory;
use GuzzleHttp\Client;
use Nette\Http\IPAddress;
use Nette\Utils\Json;
use Psr\Clock\ClockInterface;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * The country and the city of an IP address (the records of logins and of "stay logged in"), cached in the database for 7 days.
 *
 * Provider: ipwho.is over HTTPS (no key; `fields` limits the answer to what is stored). Until 2026-11-18 it was ip-api.com,
 * whose free plan has no HTTPS at all: every lookup sent the IP address of a visitor over plain HTTP.
 * A private, loopback or reserved address is never sent out ("Local").
 */
class GeoIpService
{
    public const string BASE_URI = 'https://ipwho.is/';

    private readonly Client $client;

    public function __construct(
        private readonly ClientFactory          $clientFactory,
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
    )
    {
        $this->client = $this->clientFactory
            ->createClient(
                [
                    'base_uri' => self::BASE_URI,
                    'timeout'  => 2.0,
                    'connect_timeout' => 1.5,
                ],
            );
    }

    /**
     * @return array{country: string, city: string}
     */
    public function getInfo(string $ip) : array
    {
        if ($this->isLocalIp($ip)) {
            return [
                'country' => 'Local',
                'city' => 'Local',
            ];
        }

        /** @var ?GeoIpCacheEntity $cache */
        $cache = $this->em
            ->getRepository(GeoIpCacheEntity::class)
            ->createQueryBuilder('_geoIpCache')
            ->where('_geoIpCache.ipAddress = :ipAddress')
            ->setParameter('ipAddress', $ip, IpAddressType::NAME)
            ->orderBy('_geoIpCache.updatedAt', 'DESC')
            ->addOrderBy('_geoIpCache.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if ($cache !== null && $cache->updatedAt !== null && $cache->updatedAt > $this->clock->now()->modify('-7 days')) {
            return [
                'country' => $cache->countryCode,
                'city' => $cache->city,
            ];
        }

        try {
            $response = $this->client
                ->request(
                    'GET',
                    rawurlencode($ip),
                    [
                        'query' => ['fields' => 'success,country_code,city'],
                    ],
                );
            $data = Json::decode($response->getBody()->getContents(), true);

            if (is_array($data) && ($data['success'] ?? null) === true) {
                if ($cache === null) {
                    $cache = new GeoIpCacheEntity($this->clock->now());
                    $cache->ipAddress = $ip;
                }

                $cache->countryCode = is_string($data['country_code'] ?? null) ? $data['country_code'] : '??';
                $cache->city = is_string($data['city'] ?? null) ? $data['city'] : '??';
                $cache->updatedAt = $this->clock->now();

                $this->em->persist($cache);
                $this->em->flush();

                return [
                    'country' => $cache->countryCode,
                    'city' => $cache->city,
                ];
            }
        } catch (Throwable $exception) {
            // the lookup is only extra information of a login: it never stops one
            Debugger::log($exception, ILogger::WARNING);
        }

        if ($cache !== null) {
            return [
                'country' => $cache->countryCode,
                'city' => $cache->city,
            ];
        }

        return [
            'country' => '??',
            'city' => '??',
        ];
    }

    /**
     * Loopback, private (10/8, 172.16/12, 192.168/16, fc00::/7) and reserved ranges, and anything that is not an IP address.
     */
    private function isLocalIp(string $ip) : bool
    {
        return IPAddress::tryFrom($ip)?->isPublic() !== true;
    }
}
