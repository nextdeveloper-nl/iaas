<?php

namespace NextDeveloper\IAAS\Services\Hypervisors\Hetzner;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use NextDeveloper\IAAS\Database\Models\CloudNodes;

/**
 * Thin READ-ONLY wrapper around the Hetzner Cloud API v1 (https://api.hetzner.cloud/v1),
 * authenticated with the customer's own project API token. Only GET calls exist on purpose:
 * the integration lists servers and locations, it never changes anything at Hetzner, so a
 * read-only token is enough. The token is never logged and never put in exception messages.
 * One client instance = one token = one Hetzner Cloud project.
 */
class HetznerApiClient
{
    private const BASE_URL = 'https://api.hetzner.cloud/v1';

    //  Retries on 429 (rate limit) / 5xx / connection errors: 3 tries, 1s apart.
    private const RETRIES = 3;
    private const RETRY_SLEEP_MS = 1000;

    public function __construct(private readonly string $apiToken)
    {
    }

    /**
     * Builds a client from the credentials stored on the cloud node
     * (iaas_cloud_nodes.credentials JSON -> api_token).
     */
    public static function forCloudNode(CloudNodes $cloudNode): self
    {
        $token = $cloudNode->credentials['api_token'] ?? null;

        if (!$token) {
            throw new HetznerApiException('Cloud node ' . $cloudNode->uuid . ' has no Hetzner API token stored.');
        }

        return new self($token);
    }

    /**
     * Cheap call used to validate a token before we store it: Hetzner has no "account"
     * endpoint, but any valid project token (even read-only) can list one server.
     */
    public function validateToken(): void
    {
        $this->get('/servers', ['per_page' => 1]);
    }

    public function listLocations(): array
    {
        return $this->paginate('/locations', 'locations');
    }

    /**
     * Every server of the project, following Hetzner's page based pagination.
     */
    public function listServers(): array
    {
        return $this->paginate('/servers', 'servers');
    }

    public function getServer(int|string $serverId): array
    {
        return $this->get('/servers/' . rawurlencode((string) $serverId))['server'] ?? [];
    }

    private function paginate(string $path, string $key): array
    {
        $items = [];
        $page = 1;

        do {
            $response = $this->get($path, ['per_page' => 50, 'page' => $page]);
            $items = array_merge($items, $response[$key] ?? []);
            $page = $response['meta']['pagination']['next_page'] ?? null;
        } while ($page);

        return $items;
    }

    private function get(string $path, array $query = []): array
    {
        try {
            $response = $this->request()->get(self::BASE_URL . $path, $query);
        } catch (ConnectionException $e) {
            throw new HetznerApiException('Cannot reach Hetzner Cloud API: ' . $e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            //  Hetzner errors look like {"error": {"code": "unauthorized", "message": "..."}}
            $error = $response->json('error.message') ?? $response->reason();

            throw new HetznerApiException('Hetzner API GET ' . $path . ' failed: ' . $error, $response->status());
        }

        return $response->json() ?? [];
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->apiToken)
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
