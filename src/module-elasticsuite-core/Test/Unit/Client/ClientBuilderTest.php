<?php
/**
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade Smile ElasticSuite to newer versions in the future.
 *
 * @category  Smile
 * @package   Smile\ElasticsuiteCore
 * @author    Contributors
 * @copyright 2026 Smile
 * @license   Open Software License ("OSL") v. 3.0
 */

namespace Smile\ElasticsuiteCore\Test\Unit\Client;

use Magento\Framework\App\Config\ScopeConfigInterface;
use OpenSearch\ClientBuilder as OpenSearchClientBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Smile\ElasticsuiteCore\Client\ClientBuilder;
use Smile\ElasticsuiteCore\Client\ClientConfiguration;

/**
 * Search client host configuration tests.
 *
 * @category Smile
 * @package  Smile\ElasticsuiteCore
 * @author   Contributors
 */
class ClientBuilderTest extends TestCase
{
    /** @return void */
    public function testStoredHttpsServerWithCredentials(): void
    {
        $this->assertStoredServer('https://search.example.test:9243', null, 'https');
    }

    /** @return void */
    public function testStoredHttpServer(): void
    {
        $this->assertStoredServer('http://search.example.test:9243', null, 'http');
    }

    /** @return void */
    public function testStoredBareServer(): void
    {
        $this->assertStoredServer('search.example.test:9243', null, 'http');
    }

    /** @return void */
    public function testStoredHttpsPrefixOverridesHttpSetting(): void
    {
        $this->assertStoredServer('https://search.example.test:9243', '0', 'https');
    }

    /** @return void */
    public function testStoredHttpPrefixOverridesHttpsSetting(): void
    {
        $this->assertStoredServer('http://search.example.test:9243', '1', 'http');
    }

    /** @return void */
    public function testHttpsPrefixOverridesBuilderOptions(): void
    {
        $builder = new ClientBuilder(new OpenSearchClientBuilder(), new NullLogger());
        foreach ([['scheme' => 'http'], ['enable_https_mode' => 0]] as $options) {
            $options['servers'] = 'https://search.example.test:9243';
            $connection = $builder->build($options)->transport->getConnection();
            $this->assertSame('search.example.test', $connection->getHost());
            $this->assertSame('https', $connection->getTransportSchema());
        }
    }

    /** @return void */
    public function testHttpPrefixOverridesSslOption(): void
    {
        $builder = new ClientBuilder(new OpenSearchClientBuilder(), new NullLogger());
        $connection = $builder->build([
            'servers' => 'HTTP://search.example.test',
            'enable_https_mode' => 1,
        ])->transport->getConnection();
        $this->assertSame('search.example.test', $connection->getHost());
        $this->assertSame(9200, $connection->getPort());
        $this->assertSame('http', $connection->getTransportSchema());
    }

    /** @return void */
    public function testBareHostsKeepPreviousSchemeLogic(): void
    {
        $builder = new ClientBuilder(new OpenSearchClientBuilder(), new NullLogger());
        foreach ([null, false, 0, '0', '', 1] as $ssl) {
            $connection = $builder->build([
                'servers' => 'search.example.test:9243',
                'enable_https_mode' => $ssl,
                'scheme' => 'http',
            ])->transport->getConnection();
            $this->assertSame('search.example.test', $connection->getHost());
            $this->assertSame($ssl === null ? 'http' : 'https', $connection->getTransportSchema());
        }
    }

    /** @return void */
    public function testMixedServerList(): void
    {
        $builder = new ClientBuilder(new OpenSearchClientBuilder(), new NullLogger());
        $client = $builder->build(['servers' => ' HTTPS://secure.test:9243, plain.test ']);
        $connections = [];
        for ($index = 0; $index < 2; $index++) {
            $connection = $client->transport->getConnection();
            $connections[$connection->getHost()] = [$connection->getPort(), $connection->getTransportSchema()];
            $connection->markDead();
        }
        ksort($connections);
        $this->assertSame([
            'plain.test' => [9200, 'http'],
            'secure.test' => ['9243', 'https'],
        ], $connections);
    }

    /**
     * Build a client from the same configuration reader used during upgrade.
     *
     * @param string      $server   Configured server.
     * @param string|null $ssl      Configured SSL option.
     * @param string      $expected Expected scheme.
     *
     * @return void
     */
    private function assertStoredServer(string $server, ?string $ssl, string $expected): void
    {
        $values = [
            'servers' => $server,
            'enable_https_mode' => $ssl,
            'enable_http_auth' => '1',
            'http_auth_user' => 'search-user',
            'http_auth_pwd' => 'search-password',
            'enable_certificate_validation' => '1',
        ];
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(static function ($path) use ($values) {
            return $values[basename($path)] ?? null;
        });
        $configuration = new ClientConfiguration($scopeConfig);
        $options = $configuration->getOptions();
        $this->assertTrue($options['verify']);
        $builder = new ClientBuilder(new OpenSearchClientBuilder(), new NullLogger());
        $connection = $builder->build($options)->transport->getConnection();
        $this->assertSame('search.example.test', $connection->getHost());
        $this->assertSame('9243', $connection->getPort());
        $this->assertSame($expected, $connection->getTransportSchema());
        $this->assertSame('search-user:search-password', $connection->getUserPass());
    }
}
