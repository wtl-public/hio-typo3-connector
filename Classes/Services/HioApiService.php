<?php

declare(strict_types=1);

namespace Wtl\HioTypo3Connector\Services;

use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Log\Logger;
use Psr\EventDispatcher\EventDispatcherInterface;
use Wtl\HioTypo3Connector\Configuration\ApiEndpointConfiguration;
use Wtl\HioTypo3Connector\Configuration\BasicAuthConfiguration;
use Wtl\HioTypo3Connector\Publisher\ApiMeta;
use Wtl\HioTypo3Connector\Publisher\ApiResponse;

class HioApiService
{
    /**
     * @var ApiResponse
     */
    protected ApiResponse $responseBody;

    protected array $headers;

    protected string $url;

    protected int $storagePageId;

    private RequestFactory $requestFactory;

    private Logger $logger;

    /**
     * @var array
     */
    protected $auth = [];

    protected $verifySsl = false;

    protected bool $withTrashed = false;

    public function __construct(
        RequestFactory $requestFactory,
        protected readonly EventDispatcherInterface $eventDispatcher,
        private readonly BasicAuthConfiguration $basicAuthConfiguration
    )
    {
        $this->headers = ['Content-Type' => 'application/json'];
        $this->requestFactory = $requestFactory;
        $this->logger = new Logger('HioApiService');
        $this->url = ''; // configure this in the scheduler task
        $this->storagePageId = 0; // configure this in the scheduler task
    }

    public function configure(
        string $url,
        string $username,
        string $password,
        string $storagePageId,
        bool $verifySsl,
        bool $disableBasicAuth = false
    ): void
    {
        $this->url = ApiEndpointConfiguration::resolve($url);
        $this->auth = $this->basicAuthConfiguration->resolve($username, $password, $disableBasicAuth);
        $this->storagePageId = (int)$storagePageId;
        $this->verifySsl = $verifySsl;
    }

    /**
     * Also fetch the records the middleware has trashed (filter[trashed]=with).
     */
    public function setWithTrashed(bool $withTrashed): void
    {
        $this->withTrashed = $withTrashed;
    }

    public function fetch($page=1): ApiResponse {
        $requestUrl = $this->url . (str_contains($this->url, '?') ? '&' : '?') . 'page=' . $page;
        if ($this->withTrashed) {
            $requestUrl .= '&filter[trashed]=with';
        }
        try {
            $response = $this->requestFactory->request($requestUrl, 'GET', [
                'headers' => $this->headers,
                'auth' => $this->auth,
                'verify' => $this->verifySsl
            ]);
            $rawJsonResponse = json_decode($response->getBody()->getContents(), true)??[];
            $this->responseBody = new ApiResponse(
                $rawJsonResponse['data']??[],
                $rawJsonResponse['meta']??[],
                $rawJsonResponse['links']??[]
            );
        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Error while fetching projects from HIO Middleware API: %s',
                $e->getMessage()
            ));

            throw($e);
        }

        return $this->responseBody;
    }

    /**
     * @template T of object
     * @param callable(array): (T|null) $mapRecord Returns null to skip a record.
     * @param (callable(?int, \Throwable): void)|null $onMappingFailure
     * @return list<T>
     */
    protected function fetchMappedPage(int $page, callable $mapRecord, ?callable $onMappingFailure): array
    {
        $response = $this->fetch($page);
        if ($response->getMeta()->getTotal() === 0) {
            return [];
        }

        $records = [];
        foreach ($response->getData() as $row) {
            try {
                $record = $mapRecord($row);
            } catch (\Throwable $exception) {
                if ($onMappingFailure === null) {
                    throw $exception;
                }
                $id = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
                $onMappingFailure($id, $exception);
                continue;
            }
            if ($record !== null) {
                $records[] = $record;
            }
        }
        return $records;
    }

    public function getData($page=1): array
    {
        $apiResponse = $this->fetch($page);

        if ($apiResponse->getMeta()->getTotal() === 0) {
            return [];
        }

        return $apiResponse->getData();
    }

    public function getResponse(): ApiResponse
    {
        return $this->responseBody;
    }

    public function getMeta(): ApiMeta|null {
        if (!$this->responseBody) {
            return new ApiMeta();
        }
        return $this->responseBody->getMeta();
    }
}
