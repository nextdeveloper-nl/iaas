<?php

namespace NextDeveloper\IAAS\Jobs\Gateways;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use NextDeveloper\IAAS\Database\Models\Gateways;
use NextDeveloper\IAAS\Services\GatewayConfigurationService;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Pushes a gateway's current configuration document to its firewall VM's agent over NATS
 * after gateway_data changed (see GatewaysObserver). The job reloads the row and sends the
 * latest document, so several quick edits collapse to the newest revision. The agent ignores
 * a revision it has already applied, so retries and duplicates are harmless.
 */
class PushGatewayConfiguration implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    private Gateways $gateway;

    public function __construct(Gateways $gateway)
    {
        $this->gateway = $gateway;

        $this->queue = 'iaas-config';
    }

    public function backoff(): array
    {
        return [30, 60, 120, 300];
    }

    public function handle()
    {
        UserHelper::setAdminAsCurrentUser();

        $gateway = Gateways::withoutGlobalScopes()->where('id', $this->gateway->id)->first();

        if (!$gateway) {
            return;
        }

        //  A timeout or agent failure throws and the queue retries with backoff - the VM may
        //  simply not be up yet. The first-boot copy on the config ISO covers that case too.
        //  The same document goes to every firewall regardless of vendor, so no driver is involved.
        GatewayConfigurationService::push($gateway);

        Log::info(__METHOD__ . " | Pushed configuration to gateway {$gateway->uuid}");
    }
}
