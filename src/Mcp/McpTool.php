<?php

namespace Flashmandu\AppSdk\Mcp;

use Flashmandu\AppSdk\Scope;
use InvalidArgumentException;

/**
 * One MCP tool verb an app declares in its manifest.
 *
 * The host proxies MCP tool calls to the app's own base URL at {@see $endpoint};
 * the tool's code never runs inside the platform. The host enforces
 * {@see $scopes} against the app's granted scopes before it ever POSTs, and
 * treats the tool's output as untrusted third-party content once it comes back.
 */
final readonly class McpTool
{
    /** Pattern a tool name must match: snake_case, starts with a letter, max 64 chars. */
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    /** Pattern an endpoint must match: one or more "/segment" groups, each segment from an allow-listed charset, optional trailing slash. */
    public const ENDPOINT_PATTERN = '#^(/[A-Za-z0-9._~-]+)+/?\z#';

    /** Input property names the host injects itself; a tool's inputSchema must not declare these. */
    public const RESERVED_INPUTS = ['profile_id'];

    /**
     * @param  string  $name  stable machine key surfaced to the MCP client; must match {@see NAME_PATTERN}
     * @param  string  $description  human/agent-facing description of what the tool does
     * @param  array<string, mixed>  $inputSchema  JSON-Schema object describing the tool's input (must declare `type: object`; `properties` must not declare any of {@see RESERVED_INPUTS})
     * @param  string  $endpoint  path on the app's own base URL the host POSTs the call to; must be one or more "/segment" groups (each segment from `[A-Za-z0-9._~-]`, no bare "." or ".." segment), optional trailing slash — allow-listed, not blacklisted
     * @param  array<int, Scope>  $scopes  scopes this verb needs; must be a subset of the app's own {@see \Flashmandu\AppSdk\AppManifest::$scopes}
     * @param  bool  $readOnly  whether the verb only reads; write verbs should set this false
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $inputSchema,
        public string $endpoint,
        public array $scopes = [],
        public bool $readOnly = true,
    ) {
        if (! preg_match(self::NAME_PATTERN, $this->name)) {
            throw new InvalidArgumentException("Invalid MCP tool name: \"{$this->name}\".");
        }

        if (trim($this->description) === '') {
            throw new InvalidArgumentException("MCP tool \"{$this->name}\" must have a non-empty description.");
        }

        if (($this->inputSchema['type'] ?? null) !== 'object') {
            throw new InvalidArgumentException("MCP tool \"{$this->name}\" inputSchema must declare 'type' => 'object'.");
        }

        $segments = explode('/', $this->endpoint);
        $hasDotSegment = in_array('.', $segments, true) || in_array('..', $segments, true);

        if (preg_match(self::ENDPOINT_PATTERN, $this->endpoint) !== 1 || $hasDotSegment) {
            throw new InvalidArgumentException("MCP tool \"{$this->name}\" endpoint must be a plain path like \"/mcp/lookup\": \"{$this->endpoint}\".");
        }

        if (is_array($this->inputSchema['properties'] ?? null)) {
            foreach (self::RESERVED_INPUTS as $reserved) {
                if (array_key_exists($reserved, $this->inputSchema['properties'])) {
                    throw new InvalidArgumentException("MCP tool \"{$this->name}\" inputSchema must not declare \"{$reserved}\"; the host injects it.");
                }
            }
        }

        foreach ($this->scopes as $scope) {
            if (! $scope instanceof Scope) {
                throw new InvalidArgumentException("MCP tool \"{$this->name}\" scopes must all be Scope instances.");
            }
        }
    }

    /**
     * Reconstruct a tool from a manifest/JSON payload.
     *
     * @param  array<string, mixed>  $d
     */
    public static function fromArray(array $d): self
    {
        $scopes = array_map(
            static fn (string|Scope $s) => $s instanceof Scope ? $s : Scope::from($s),
            $d['scopes'] ?? [],
        );

        return new self(
            name: (string) $d['name'],
            description: (string) ($d['description'] ?? ''),
            inputSchema: (array) ($d['input_schema'] ?? []),
            endpoint: (string) $d['endpoint'],
            scopes: $scopes,
            readOnly: (bool) ($d['read_only'] ?? true),
        );
    }

    /** @return array<string, mixed> JSON-friendly representation (input-equivalent to {@see fromArray()}) */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'input_schema' => $this->inputSchema,
            'endpoint' => $this->endpoint,
            'scopes' => array_map(static fn (Scope $s) => $s->value, $this->scopes),
            'read_only' => $this->readOnly,
        ];
    }
}
