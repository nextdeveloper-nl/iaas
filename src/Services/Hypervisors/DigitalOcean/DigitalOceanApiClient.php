<?php

namespace NextDeveloper\IAAS\Services\Hypervisors\DigitalOcean;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use NextDeveloper\IAAS\Database\Models\CloudNodes;

/**
 * Thin READ-ONLY wrapper around the DigitalOcean API v1 (https://api.digitalocean.com/v2),
 * authenticated with the customer's own project API token. Only GET calls exist on purpose:
 * the integration lists servers and locations, it never changes anything at DigitalOcean, so a
 * read-only token is enough. The token is never logged and never put in exception messages.
 * One client instance = one token = one DigitalOcean project.
 */
class DigitalOceanApiClient
{
    private const BASE_URL = 'https://api.digitalocean.com/v2';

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
            throw new DigitalOceanApiException('Cloud node ' . $cloudNode->uuid . ' has no DigitalOcean API token stored.');
        }

        return new self($token);
    }

    /**
     * Cheap call used to validate a token before we store it. Returns the account object
     * (email, team name...). A read-only token is enough.
     */
    public function getAccount(): array
    {
        return $this->get('/account')['account'] ?? [];
    }

    /**
     * Billing balance (GET /customers/my/balance): month_to_date_usage, month_to_date_balance,
     * account_balance, all strings in USD. Needs a token with billing read access, so callers
     * must treat a 401/403 here as "no spend data", not as a broken connection.
     */
    public function getBalance(): array
    {
        return $this->get('/customers/my/balance');
    }

    //  DigitalOcean calls them regions (slug nyc3, fra1...); "location" is our provider-neutral word.
    public function listLocations(): array
    {
        return $this->paginate('/regions', 'regions');
    }

    /**
     * Every droplet of the account/team, following DigitalOcean's page based pagination.
     */
    public function listServers(): array
    {
        return $this->paginate('/droplets', 'droplets');
    }

    public function getServer(int|string $serverId): array
    {
        return $this->get('/droplets/' . rawurlencode((string) $serverId))['droplet'] ?? [];
    }

    private function paginate(string $path, string $key): array
    {
        $items = [];
        $page = 1;
        $hasNext = false;

        do {
            $response = $this->get($path, ['per_page' => 200, 'page' => $page]);
            $items = array_merge($items, $response[$key] ?? []);
            //  links.pages.next is only present while there is another page.
            $hasNext = !empty($response['links']['pages']['next']);
            $page++;
        } while ($hasNext);

        return $items;
    }

    private function get(string $path, array $query = []): array
    {
        try {
            $response = $this->request()->get(self::BASE_URL . $path, $query);
        } catch (ConnectionException $e) {
            throw new DigitalOceanApiException('Cannot reach DigitalOcean API: ' . $e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            //  DigitalOcean errors look like {"id": "unauthorized", "message": "..."}
            $error = $response->json('message') ?? $response->reason();

            throw new DigitalOceanApiException('DigitalOcean API GET ' . $path . ' failed: ' . $error, $response->status());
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
