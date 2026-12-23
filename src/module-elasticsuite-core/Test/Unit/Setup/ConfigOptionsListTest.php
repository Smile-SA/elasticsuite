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

namespace Smile\ElasticsuiteCore\Test\Unit\Setup;

use Magento\Framework\App\DeploymentConfig;
use OpenSearch\Client as SearchClient;
use OpenSearch\ClientBuilder as OpenSearchClientBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Smile\ElasticsuiteCore\Client\ClientBuilder;
use Smile\ElasticsuiteCore\Setup\ConfigOptionsList;
use Smile\ElasticsuiteCore\Setup\SearchConfigOptionsList;

/**
 * Exercise setup configuration through client construction without making requests.
 *
 * @category Smile
 * @package  Smile\ElasticsuiteCore
 * @author   Contributors
 */
class ConfigOptionsListTest extends TestCase
{
    /** @return void */
    public function testInheritedHttpsHost(): void
    {
        $this->assertServers('https://search.example.test');
    }

    /** @return void */
    public function testInheritedHttpsHostWithSslEnabled(): void
    {
        $this->assertServers('https://search.example.test', 'elasticsearch', null, true);
    }

    /** @return void */
    public function testInheritedHttpHost(): void
    {
        $this->assertServers('http://search.example.test');
    }

    /** @return void */
    public function testInheritedBareHost(): void
    {
        $this->assertServers('search.example.test');
    }

    /** @return void */
    public function testInheritedOpenSearchHost(): void
    {
        $this->assertServers('https://search.example.test', 'opensearch');
    }

    /** @return void */
    public function testExplicitServersTakePrecedence(): void
    {
        $this->assertServers('https://ignored.example.test', 'elasticsearch', 'search.example.test:9243, other.test');
    }

    /** @return void */
    public function testOpenSearchAuthFallbackWithDefaultSsl(): void
    {
        $builder = new ClientBuilder(new OpenSearchClientBuilder(), new NullLogger());
        $setup = new ConfigOptionsList($builder, new SearchConfigOptionsList());
        foreach ([0, 1] as $auth) {
            $config = $setup->createConfig([
                'opensearch-host' => 'https://search.example.test',
                'opensearch-port' => '9243',
                'opensearch-enable-auth' => $auth,
                'es-enable-ssl' => 0,
            ], $this->createStub(DeploymentConfig::class))[0]->getData();
            $options = $config['system']['default']['smile_elasticsuite_core_base_settings']['es_client'];
            $this->assertSame($auth, $options['enable_https_mode']);
            $connection = $builder->build($options)->transport->getConnection();
            $this->assertSame('https', $connection->getTransportSchema());
        }
    }

    /** @return void */
    public function testValidationFiltersDefaultSslValue(): void
    {
        $client = $this->createMock(SearchClient::class);
        $client->expects($this->once())->method('info')->willReturn([]);
        $builder = $this->createMock(ClientBuilder::class);
        $builder->expects($this->once())->method('build')->with($this->callback(static function ($options) {
            return $options['servers'] === 'https://search.example.test:9243'
                && !array_key_exists('enable_https_mode', $options);
        }))->willReturn($client);
        $setup = new ConfigOptionsList($builder, new SearchConfigOptionsList());
        $this->assertSame([], $setup->validate([
            'elasticsearch-host' => 'https://search.example.test',
            'elasticsearch-port' => '9243',
            'es-enable-ssl' => 0,
        ], $this->createStub(DeploymentConfig::class)));
    }

    /**
     * Assert generated server options and the resulting client connections.
     *
     * @param string      $host     Inherited hostname.
     * @param string      $engine   Search engine option prefix.
     * @param string|null $override Explicit server list.
     * @param bool        $ssl      Whether to enable SSL instead of using the command default.
     *
     * @return void
     */
    private function assertServers(string $host, string $engine = 'elasticsearch', ?string $override = null, bool $ssl = false): void
    {
        $builder = new ClientBuilder(new OpenSearchClientBuilder(), new NullLogger());
        $setup = new ConfigOptionsList($builder, new SearchConfigOptionsList());
        $deployment = $this->createStub(DeploymentConfig::class);
        $deployment->method('get')->willReturnMap([
            [ConfigOptionsList::CONFIG_PATH_ES_HOSTS, null, $override],
        ]);
        $input = [
            $engine . '-host' => $host,
            $engine . '-port' => '9243',
            $engine . '-username' => 'search-user',
            $engine . '-password' => 'search-password',
        ];
        $input['es-enable-ssl'] = $ssl ? 1 : 0;
        $config = $setup->createConfig($input, $deployment)[0]->getData();
        $options = $config['system']['default']['smile_elasticsuite_core_base_settings']['es_client'];
        $this->assertSame($override ?? $host . ':9243', $options['servers']);
        $this->assertSame($ssl ? 1 : null, $options['enable_https_mode']);
        $this->assertTrue($options['enable_http_auth']);

        $client = $builder->build($options);
        $connection = $client->transport->getConnection();
        $expectedPorts = ['search.example.test' => '9243', 'other.test' => 9200];
        $this->assertArrayHasKey($connection->getHost(), $expectedPorts);
        $this->assertSame($expectedPorts[$connection->getHost()], $connection->getPort());
        $expectedScheme = $override === null && strpos($host, 'https://') === 0 || $ssl ? 'https' : 'http';
        $this->assertSame($expectedScheme, $connection->getTransportSchema());
        $this->assertSame('search-user:search-password', $connection->getUserPass());
        if ($override !== null) {
            $firstHost = $connection->getHost();
            $connection->markDead();
            $connection = $client->transport->getConnection();
            $this->assertNotSame($firstHost, $connection->getHost());
            $this->assertArrayHasKey($connection->getHost(), $expectedPorts);
            $this->assertSame($expectedPorts[$connection->getHost()], $connection->getPort());
        }
    }
}
