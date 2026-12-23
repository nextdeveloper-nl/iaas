<?php

namespace NextDeveloper\IAAS\Http\Controllers\Gateways;

use Illuminate\Http\Request;
use NextDeveloper\Commons\Exceptions\NotFoundException;
use NextDeveloper\Commons\Http\Response\ResponsableFactory;
use NextDeveloper\IAAS\Http\Controllers\AbstractController;
use NextDeveloper\IAAS\Services\GatewaysService;

/**
 * Self-service editing of a gateway's configuration document (gateway.json, schema v1; see
 * docs/gateways/gateway-config-schema.md). Every endpoint edits Gateways.gateway_data only - the
 * save is validated, bumps the revision and is pushed to the firewall agent over NATS by the
 * GatewaysObserver, so nothing here talks to an agent or knows which vendor is behind it.
 *
 * {path} is a walk through the document, e.g. dhcp/servers/dh-0001/static_mappings/sm-0002.
 * Send the revision you last read in an If-Match header (or ?revision=) to get a 409 instead of
 * overwriting someone else's newer edit.
 */
class GatewayConfigurationController extends AbstractController
{
    /** GET config - the whole document. */
    public function show($ref)
    {
        return $this->guard(fn () => ResponsableFactory::makeResponse($this, GatewaysService::getConfiguration($ref)));
    }

    /** PUT config - replaces the whole document. */
    public function replace($ref, Request $request)
    {
        return $this->guard(function () use ($ref, $request) {
            $result = GatewaysService::replaceConfiguration($ref, $request->json()->all(), $this->expectedRevision($request));

            return ResponsableFactory::makeResponse($this, $result + ['config' => GatewaysService::getConfiguration($ref)]);
        });
    }

    /** GET config/{path} - a list, an entity or an object. */
    public function node($ref, $path)
    {
        return $this->guard(fn () => ResponsableFactory::makeResponse($this, [
            'path' => $path,
            'node' => GatewaysService::getConfigurationNode($ref, $path),
        ]));
    }

    /** POST config/{path} - adds an entity to the list at {path}. */
    public function store($ref, $path, Request $request)
    {
        return $this->guard(fn () => ResponsableFactory::makeResponse($this, GatewaysService::editConfiguration(
            $ref, 'add', $path, $request->json()->all(), $this->expectedRevision($request)
        )));
    }

    /** PUT config/{path} - replaces (or creates, for an entity id) the node at {path}. */
    public function update($ref, $path, Request $request)
    {
        return $this->guard(fn () => ResponsableFactory::makeResponse($this, GatewaysService::editConfiguration(
            $ref, 'put', $path, $request->json()->all(), $this->expectedRevision($request)
        )));
    }

    /** PATCH config/{path} - merges the body into the object or entity at {path}; null removes a key. */
    public function patch($ref, $path, Request $request)
    {
        return $this->guard(fn () => ResponsableFactory::makeResponse($this, GatewaysService::editConfiguration(
            $ref, 'patch', $path, $request->json()->all(), $this->expectedRevision($request)
        )));
    }

    /** DELETE config/{path} - removes the entity or key at {path}. */
    public function destroy($ref, $path, Request $request)
    {
        return $this->guard(function () use ($ref, $path, $request) {
            GatewaysService::editConfiguration($ref, 'remove', $path, [], $this->expectedRevision($request));

            return $this->noContent();
        });
    }

    /**
     * Commons exceptions render as HTTP 422 in this application, so a missing gateway, path or entity
     * is answered as a 404 here instead of being left to that renderer.
     */
    private function guard(\Closure $action)
    {
        try {
            return $action();
        } catch (NotFoundException $e) {
            return $this->errorNotFound($e->getMessage());
        }
    }

    private function expectedRevision(Request $request): ?int
    {
        $value = $request->header('If-Match') ?? $request->query('revision');

        if ($value === null || $value === '') {
            return null;
        }

        return (int) trim((string) $value, "\" \t");
    }
}
