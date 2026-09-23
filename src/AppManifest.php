<?php

namespace Flashmandu\AppSdk;

use Flashmandu\AppSdk\Admin\AdminUI;
use Flashmandu\AppSdk\Extensions\Extensions;
use Flashmandu\AppSdk\Mcp\McpSurface;
use Flashmandu\AppSdk\Settings\SettingsSchema;
use Flashmandu\AppSdk\Storefront\Storefront;

/**
 * Immutable description of an app: declared by the app package, read by the host.
 */
final readonly class AppManifest
{
    /**
     * @param  array<int, Scope>  $scopes  scopes the app requests at install
     * @param  Extensions|null  $extensions  optional extension-surface contributions
     * @param  SettingsSchema|null  $settingsSchema  optional declarative settings the host auto-renders as a form
     * @param  McpSurface|null  $mcp  optional MCP tool verbs the app exposes; every tool's scopes must be a subset of {@see $scopes}
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $version,
        public array $scopes = [],
        public ?AppHooks $hooks = null,
        public ?AdminUI $admin = null,
        public ?Storefront $storefront = null,
        public ?Extensions $extensions = null,
        public ?SettingsSchema $settingsSchema = null,
        public ?McpSurface $mcp = null,
    ) {
        if ($this->mcp !== null) {
            $this->mcp->assertWithin($this->scopes);
        }
    }
}
