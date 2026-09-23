<?php

use Flashmandu\AppSdk\AppManifest;
use Flashmandu\AppSdk\Mcp\McpSurface;
use Flashmandu\AppSdk\Mcp\McpTool;
use Flashmandu\AppSdk\Scope;

it('still constructs an AppManifest built with the v1.2.0 argument set, with mcp defaulting to null', function (): void {
    $manifest = new AppManifest(
        id: 'example-app',
        name: 'Example App',
        version: '1.2.0',
        scopes: [],
        hooks: null,
        admin: null,
        storefront: null,
        extensions: null,
        settingsSchema: null,
    );

    expect($manifest->mcp)->toBeNull();
});

it('round-trips a full McpSurface through fromArray()/toArray()', function (): void {
    $surface = new McpSurface(tools: [
        new McpTool(
            name: 'list_orders',
            description: 'List recent orders.',
            inputSchema: ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer']]],
            endpoint: '/mcp/list-orders',
            scopes: [Scope::ReadOrders],
            readOnly: true,
        ),
        new McpTool(
            name: 'write_note',
            description: 'Attach a note to an order.',
            inputSchema: ['type' => 'object'],
            endpoint: '/mcp/write-note',
            scopes: [Scope::WriteOrders],
            readOnly: false,
        ),
    ]);

    expect(McpSurface::fromArray($surface->toArray())->toArray())->toBe($surface->toArray());
});

it('refuses an invalid tool name', function (): void {
    expect(fn () => new McpTool(name: 'Bad-Name', description: 'x', inputSchema: ['type' => 'object'], endpoint: '/x'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => new McpTool(name: '1starts_with_digit', description: 'x', inputSchema: ['type' => 'object'], endpoint: '/x'))
        ->toThrow(InvalidArgumentException::class);
});

it('refuses an empty description', function (): void {
    expect(fn () => new McpTool(name: 'valid_name', description: '   ', inputSchema: ['type' => 'object'], endpoint: '/x'))
        ->toThrow(InvalidArgumentException::class);
});

it('refuses an inputSchema without type: object', function (): void {
    expect(fn () => new McpTool(name: 'valid_name', description: 'x', inputSchema: ['type' => 'string'], endpoint: '/x'))
        ->toThrow(InvalidArgumentException::class);
});

it('refuses unsafe endpoints', function (string $endpoint): void {
    expect(fn () => new McpTool(name: 'valid_name', description: 'x', inputSchema: ['type' => 'object'], endpoint: $endpoint))
        ->toThrow(InvalidArgumentException::class);
})->with([
    '//evil.com/x',
    '/\\evil.com',
    '/%2e%2e/x',
    '/a b',
    '/a//b',
    '/a/../b',
    '/./x',
    '/x?y=1',
    '/x#f',
    "/x\n",
    'http://evil.com/x',
    'x',
    '/',
]);

it('accepts safe plain-path endpoints', function (string $endpoint): void {
    expect(fn () => new McpTool(name: 'valid_name', description: 'x', inputSchema: ['type' => 'object'], endpoint: $endpoint))
        ->not->toThrow(Throwable::class);
})->with([
    '/mcp/lookup',
    '/mcp/lookup/',
    '/v1.2/tool_x',
    '/a-b~c',
]);

it('refuses an inputSchema that declares the reserved profile_id property', function (): void {
    expect(fn () => new McpTool(
        name: 'valid_name',
        description: 'x',
        inputSchema: ['type' => 'object', 'properties' => ['profile_id' => ['type' => 'string']]],
        endpoint: '/x',
    ))->toThrow(InvalidArgumentException::class);
});

it('throws in fromArray() on an unknown scope string', function (): void {
    expect(fn () => McpTool::fromArray([
        'name' => 'valid_name',
        'description' => 'x',
        'input_schema' => ['type' => 'object'],
        'endpoint' => '/x',
        'scopes' => ['read:nonexistent'],
    ]))->toThrow(ValueError::class);
});

it('refuses duplicate tool names in a surface', function (): void {
    $duplicate = fn () => new McpTool(name: 'same_name', description: 'x', inputSchema: ['type' => 'object'], endpoint: '/x');

    expect(fn () => new McpSurface(tools: [$duplicate(), $duplicate()]))
        ->toThrow(InvalidArgumentException::class);
});

it('defaults readOnly to true', function (): void {
    $tool = new McpTool(name: 'valid_name', description: 'x', inputSchema: ['type' => 'object'], endpoint: '/x');

    expect($tool->readOnly)->toBeTrue();
});

it('assertWithin passes when all required scopes are granted', function (): void {
    $surface = new McpSurface(tools: [
        new McpTool(name: 'valid_name', description: 'x', inputSchema: ['type' => 'object'], endpoint: '/x', scopes: [Scope::ReadOrders]),
    ]);

    expect(fn () => $surface->assertWithin([Scope::ReadOrders, Scope::ReadMedia]))->not->toThrow(Throwable::class);
});

it('assertWithin throws naming the tool and the missing scope', function (): void {
    $surface = new McpSurface(tools: [
        new McpTool(name: 'needs_orders', description: 'x', inputSchema: ['type' => 'object'], endpoint: '/x', scopes: [Scope::ReadOrders]),
    ]);

    expect(fn () => $surface->assertWithin([]))
        ->toThrow(InvalidArgumentException::class, 'needs_orders')
        ->and(fn () => $surface->assertWithin([]))
        ->toThrow(InvalidArgumentException::class, 'read:orders');
});

it('refuses an AppManifest whose mcp requires a scope not in its own scopes', function (): void {
    $mcp = new McpSurface(tools: [
        new McpTool(name: 'needs_orders', description: 'x', inputSchema: ['type' => 'object'], endpoint: '/x', scopes: [Scope::ReadOrders]),
    ]);

    expect(fn () => new AppManifest(id: 'example-app', name: 'Example App', version: '1.0.0', scopes: [], mcp: $mcp))
        ->toThrow(InvalidArgumentException::class);
});

it('constructs an AppManifest whose mcp scope is present in its own scopes', function (): void {
    $mcp = new McpSurface(tools: [
        new McpTool(name: 'needs_orders', description: 'x', inputSchema: ['type' => 'object'], endpoint: '/x', scopes: [Scope::ReadOrders]),
    ]);

    $manifest = new AppManifest(id: 'example-app', name: 'Example App', version: '1.0.0', scopes: [Scope::ReadOrders], mcp: $mcp);

    expect($manifest->mcp)->toBe($mcp);
});

it('de-duplicates requiredScopes() across tools', function (): void {
    $surface = new McpSurface(tools: [
        new McpTool(name: 'tool_one', description: 'x', inputSchema: ['type' => 'object'], endpoint: '/x', scopes: [Scope::ReadOrders]),
        new McpTool(name: 'tool_two', description: 'x', inputSchema: ['type' => 'object'], endpoint: '/y', scopes: [Scope::ReadOrders, Scope::ReadMedia]),
    ]);

    expect($surface->requiredScopes())->toBe([Scope::ReadOrders, Scope::ReadMedia]);
});
