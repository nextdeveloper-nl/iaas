<?php

namespace NextDeveloper\IAAS\Services\Hypervisors\Vultr;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use NextDeveloper\IAAS\Database\Models\CloudNodes;

/**
 * Thin wrapper around the Vultr API v2 (https://api.vultr.com/v2), authenticated with the
 * customer's own API key. The key is never logged and never put in exception messages.
 * One client instance = one key = one customer cloud node.
 */
class VultrApiClient
{
    private const BASE_URL = 'https://api.vultr.com/v2';

    //  Retries on 429 (Vultr rate limit) / 5xx / connection errors: 3 tries, 1s apart.
    private const RETRIES = 3;
    private const RETRY_SLEEP_MS = 1000;

    public function __construct(private readonly string $apiKey)
    {
    }

    /**
     * Builds a client from the credentials stored on the cloud node
     * (iaas_cloud_nodes.credentials JSON -> api_key).
     */
    public static function forCloudNode(CloudNodes $cloudNode): self
    {
        $key = $cloudNode->credentials['api_key'] ?? null;

        if (!$key) {
            throw new VultrApiException('Cloud node ' . $cloudNode->uuid . ' has no Vultr API key stored.');
        }

        return new self($key);
    }

    /**
     * Cheap call used to validate a key before we store it. Returns the account object.
     */
    public function getAccount(): array
    {
        return $this->get('/account')['account'] ?? [];
    }

    /**
     * Organizations of the account (GET /organizations). Vultr names the account after the
     * person who owns it; the organization is the name a customer actually recognizes.
     */
    public function listOrganizations(): array
    {
        return $this->paginate('/organizations', 'orgs');
    }

    public function listRegions(): array
    {
        return $this->paginate('/regions', 'regions');
    }

    /**
     * Every instance on the account, following Vultr's cursor pagination.
     */
    public function listInstances(): array
    {
        return $this->paginate('/instances', 'instances');
    }

    public function getInstance(string $instanceId): array
    {
        return $this->get('/instances/' . rawurlencode($instanceId))['instance'] ?? [];
    }

    public function startInstance(string $instanceId): void
    {
        $this->send('post', '/instances/' . rawurlencode($instanceId) . '/start');
    }

    //  Vultr calls a (hard) power off "halt"; there is no graceful ACPI endpoint in v2.
    public function haltInstance(string $instanceId): void
    {
        $this->send('post', '/instances/' . rawurlencode($instanceId) . '/halt');
    }

    public function rebootInstance(string $instanceId): void
    {
        $this->send('post', '/instances/' . rawurlencode($instanceId) . '/reboot');
    }

    public function deleteInstance(string $instanceId): void
    {
        $this->send('delete', '/instances/' . rawurlencode($instanceId));
    }

    private function paginate(string $path, string $key): array
    {
        $items = [];
        $cursor = null;

        do {
            $query = ['per_page' => 500];

            if ($cursor) {
                $query['cursor'] = $cursor;
            }

            $page = $this->get($path, $query);
            $items = array_merge($items, $page[$key] ?? []);
            $cursor = $page['meta']['links']['next'] ?? null;
        } while ($cursor);

        return $items;
    }

    private function get(string $path, array $query = []): array
    {
        return $this->send('get', $path, $query)->json() ?? [];
    }

    private function send(string $method, string $path, array $query = []): Response
    {
        try {
            $response = $this->request()->{$method}(self::BASE_URL . $path, $query);
        } catch (ConnectionException $e) {
            throw new VultrApiException('Cannot reach Vultr API: ' . $e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            //  Vultr errors look like {"error": "...", "status": 401}
            $error = $response->json('error') ?? $response->reason();

            throw new VultrApiException('Vultr API ' . strtoupper($method) . ' ' . $path . ' failed: ' . $error, $response->status());
        }

        return $response;
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->apiKey)
            ->acceptJson()
            ->timeout(30)
            ->retry(self::RETRIES, self::RETRY_SLEEP_MS, function ($exception) {
                //  Only retry rate limits, server errors and network drops - never 4xx auth/validation.
                $status = $exception instanceof \Illuminate\Http\Client\RequestException
                    ? (int) $exception->response->status()
                    : 0;

                return $exception instanceof ConnectionException || $status === 429 || $status >= 500;
            }, throw: false);
    }
}
