<?php

declare(strict_types=1);

namespace Wtl\HioTypo3Connector\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Wtl\HioTypo3Connector\Configuration\ApiEndpointConfiguration;

final class ApiEndpointConfigurationTest extends TestCase
{
    private const ENV_BASE_URL = 'HIO_TYPO3_CONNECTOR_BASE_URL';

    private string|false $originalBaseUrl;

    protected function setUp(): void
    {
        $this->originalBaseUrl = getenv(self::ENV_BASE_URL);
    }

    protected function tearDown(): void
    {
        putenv($this->originalBaseUrl === false
            ? self::ENV_BASE_URL
            : self::ENV_BASE_URL . '=' . $this->originalBaseUrl);
    }

    #[Test]
    #[DataProvider('validEndpoints')]
    public function resolvesEndpoint(?string $baseUrl, string $endpoint, string $expected): void
    {
        putenv($baseUrl === null ? self::ENV_BASE_URL : self::ENV_BASE_URL . '=' . $baseUrl);

        self::assertSame($expected, ApiEndpointConfiguration::resolve($endpoint));
    }

    public static function validEndpoints(): iterable
    {
        $baseUrl = 'https://publisher.example/typo3/api/v2/test/';
        $explicitUrl = 'https://other.example/projects?size=5';

        yield 'absolute URL without base' => [null, $explicitUrl, $explicitUrl];
        yield 'absolute URL takes precedence' => [$baseUrl, $explicitUrl, $explicitUrl];
        yield 'relative path' => [$baseUrl, 'projects', $baseUrl . 'projects'];
        yield 'leading slash and query' => [$baseUrl, '/projects?size=5', $baseUrl . 'projects?size=5'];
    }

    #[Test]
    #[DataProvider('unusableBaseUrls')]
    public function rejectsRelativeEndpointWithoutUsableBaseUrl(?string $baseUrl): void
    {
        putenv($baseUrl === null ? self::ENV_BASE_URL : self::ENV_BASE_URL . '=' . $baseUrl);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(self::ENV_BASE_URL);
        ApiEndpointConfiguration::resolve('projects');
    }

    public static function unusableBaseUrls(): iterable
    {
        yield 'missing base URL' => [null];
        yield 'base URL with query' => ['https://publisher.example/api?size=5'];
    }
}
