<?php

declare(strict_types=1);

namespace Wtl\HioTypo3Connector\Configuration;

use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

final class ApiEndpointConfiguration
{
    private const ENV_BASE_URL = 'HIO_TYPO3_CONNECTOR_BASE_URL';

    public static function resolve(string $endpoint): string
    {
        $trimmedEndpoint = trim($endpoint);
        $parts = parse_url($trimmedEndpoint);
        if ($parts !== false && self::isHttpUrl($parts)) {
            return $endpoint;
        }

        if ($parts === false || $trimmedEndpoint === '' || isset($parts['scheme']) || isset($parts['host']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('Enter a full HTTP(S) API URL or a relative endpoint path without a fragment.');
        }

        $baseUrl = self::getBaseUrl();
        if ($baseUrl === null) {
            throw new \InvalidArgumentException(
                self::ENV_BASE_URL . ' must be an HTTP(S) URL without a query or fragment when using an endpoint path.'
            );
        }

        return $baseUrl . '/' . ltrim($trimmedEndpoint, '/');
    }

    public static function getArgumentDescription(): string
    {
        $prefix = 'LLL:EXT:hio_typo3_connector/Resources/Private/Language/locallang.xlf:scheduler.apiEndpoint.';
        $baseUrl = self::getBaseUrl();
        if ($baseUrl === null) {
            return LocalizationUtility::translate($prefix . 'unavailable')
                ?? 'Enter a full API URL. The base URL for relative paths is missing or invalid.';
        }

        $displayUrl = preg_replace('~^(https?://)[^/]*@~i', '$1', $baseUrl);
        return LocalizationUtility::translate($prefix . 'configured', arguments: [$displayUrl])
            ?? sprintf('Full API URLs take precedence. Relative paths use this base URL: %s', $displayUrl);
    }

    private static function getBaseUrl(): ?string
    {
        $baseUrl = trim((string)getenv(self::ENV_BASE_URL));
        $parts = parse_url($baseUrl);
        if ($parts === false || !self::isHttpUrl($parts) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        return rtrim($baseUrl, '/');
    }

    private static function isHttpUrl(array $parts): bool
    {
        return !empty($parts['host']) && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true);
    }
}
