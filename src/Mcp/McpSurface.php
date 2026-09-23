<?php

namespace Flashmandu\AppSdk\Mcp;

use Flashmandu\AppSdk\Scope;
use InvalidArgumentException;

/**
 * The full set of MCP tool verbs an app declares in its manifest.
 *
 * This is the one implementation of the scope-subset check: the SDK uses it
 * at manifest-construction time ({@see \Flashmandu\AppSdk\AppManifest}) and
 * the host uses it again before granting an install, so the rule can never
 * drift between the two sides.
 */
final readonly class McpSurface
{
    /**
     * @param  array<int, McpTool>  $tools
     */
    public function __construct(
        public array $tools = [],
    ) {
        $seen = [];

        foreach ($this->tools as $tool) {
            if (! $tool instanceof McpTool) {
                throw new InvalidArgumentException('McpSurface tools must all be McpTool instances.');
            }

            if (isset($seen[$tool->name])) {
                throw new InvalidArgumentException("Duplicate MCP tool name: \"{$tool->name}\".");
            }

            $seen[$tool->name] = true;
        }
    }

    /** @return array<int, McpTool> */
    public function tools(): array
    {
        return $this->tools;
    }

    /** @return array<int, Scope> de-duplicated scopes required across every tool */
    public function requiredScopes(): array
    {
        $scopes = [];

        foreach ($this->tools as $tool) {
            foreach ($tool->scopes as $scope) {
                $scopes[$scope->value] = $scope;
            }
        }

        return array_values($scopes);
    }

    /**
     * Assert every tool's required scopes are present in the granted set.
     *
     * @param  array<int, Scope>  $grantedScopes
     */
    public function assertWithin(array $grantedScopes): void
    {
        $granted = array_map(static fn (Scope $s) => $s->value, $grantedScopes);

        foreach ($this->tools as $tool) {
            foreach ($tool->scopes as $scope) {
                if (! in_array($scope->value, $granted, true)) {
                    throw new InvalidArgumentException(
                        "MCP tool \"{$tool->name}\" requires scope \"{$scope->value}\" which is not granted."
                    );
                }
            }
        }
    }

    /**
     * Reconstruct a surface from a manifest/JSON payload.
     *
     * @param  array<string, mixed>  $d
     */
    public static function fromArray(array $d): self
    {
        return new self(
            tools: array_map(
                static fn (array $t) => McpTool::fromArray($t),
                $d['tools'] ?? [],
            ),
        );
    }

    /** @return array<string, mixed> JSON-friendly representation (input-equivalent to {@see fromArray()}) */
    public function toArray(): array
    {
        return [
            'tools' => array_map(static fn (McpTool $t) => $t->toArray(), $this->tools),
        ];
    }
}
