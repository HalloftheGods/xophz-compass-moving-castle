# Changelog

All notable changes to Xophz Moving Castle will be documented in this file.

## [2026-12-10]

### Added
- Native Multi-Network MCP Abilities (#7972): Added `Moving_Castle_MCP_Abilities` (`includes/class-moving-castle-mcp-abilities.php`) and wired it in `includes/class-xophz-compass-moving-castle.php` on `wp_abilities_api_categories_init` and `wp_abilities_api_init`. Registers 5 read-only super-admin (`manage_network`) abilities under the `moving-castle` category (`moving-castle/list-networks`, `moving-castle/list-sites`, `moving-castle/get-site-summary`, `moving-castle/network-mcp-status`, `moving-castle/query-site-content`), all marked `meta.public = true` and `meta.mcp.public = true` for native WordPress MCP Adapter exposure.
- Unit Tests (#7972): Added `tests/mcp-abilities.test.mjs` verifying multisite gating, super-admin permission fail-closed behavior, schema metadata, network/site filtering, blog context restoration (`switch_to_blog` / `restore_current_blog`), and error handling.
