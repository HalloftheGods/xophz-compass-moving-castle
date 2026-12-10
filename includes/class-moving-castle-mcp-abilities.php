<?php
/**
 * Super-admin multi-network abilities for the native WordPress Abilities API and MCP Adapter.
 *
 * @package    Xophz_Compass_Moving_Castle
 * @subpackage Xophz_Compass_Moving_Castle/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Moving_Castle_MCP_Abilities {

	const CATEGORY            = 'moving-castle';
	const MCP_PLUGIN_FILE     = 'mcp-adapter/mcp-adapter.php';
	const AI_PLUGIN_FILE      = 'ai/ai.php';
	const COMPASS_PLUGIN_FILE = 'xophz-compass/xophz-compass.php';
	const CASTLE_PLUGIN_FILE  = 'xophz-compass-moving-castle/xophz-compass-moving-castle.php';
	const WOO_PLUGIN_FILE     = 'woocommerce/woocommerce.php';

	public function register_category(): void {
		if ( ! is_multisite() || ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Moving Castle Multi-Network', 'xophz-compass-moving-castle' ),
				'description' => __( 'Super-admin multi-network discovery and cross-site inspection abilities.', 'xophz-compass-moving-castle' ),
			)
		);
	}

	public function register_abilities(): void {
		if ( ! is_multisite() || ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		foreach ( self::get_definitions() as $name => $args ) {
			if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) {
				continue;
			}
			wp_register_ability( $name, $args );
		}
	}

	public static function can_manage_network(): bool {
		return is_multisite() && current_user_can( 'manage_network' );
	}

	public static function list_networks( $input = array() ): array {
		$args           = is_array( $input ) ? $input : array();
		$include_status = ! array_key_exists( 'include_plugin_status', $args ) || (bool) $args['include_plugin_status'];
		$current_net_id = (int) get_current_network_id();
		$networks       = function_exists( 'get_networks' ) ? get_networks( array( 'number' => 100 ) ) : array();
		$rows           = array();

		foreach ( $networks as $net ) {
			$net_id = (int) $net->id;
			$name   = (string) get_network_option( $net_id, 'site_name', $net->domain );
			$row    = array(
				'id' => $net_id, 'name' => '' !== $name ? $name : (string) $net->domain,
				'domain' => (string) $net->domain, 'path' => (string) $net->path,
				'site_count' => (int) get_sites( array( 'network_id' => $net_id, 'count' => true ) ),
				'is_current' => $net_id === $current_net_id,
				'mcp_endpoint' => self::build_mcp_endpoint( (string) $net->domain, (string) $net->path ),
			);
			if ( $include_status ) {
				$row['mcp_active']     = self::is_plugin_network_active( $net_id, self::MCP_PLUGIN_FILE );
				$row['ai_active']      = self::is_plugin_network_active( $net_id, self::AI_PLUGIN_FILE );
				$row['compass_active'] = self::is_plugin_network_active( $net_id, self::COMPASS_PLUGIN_FILE );
			}
			$rows[] = $row;
		}
		return array( 'count' => count( $rows ), 'current_network_id' => $current_net_id, 'networks' => $rows );
	}

	public static function list_sites( $input = array() ): array {
		$args             = is_array( $input ) ? $input : array();
		$network_id       = isset( $args['network_id'] ) ? (int) $args['network_id'] : 0;
		$search           = strtolower( trim( sanitize_text_field( (string) ( $args['search'] ?? '' ) ) ) );
		$limit            = max( 1, min( 200, (int) ( $args['limit'] ?? 100 ) ) );
		$include_archived = ! empty( $args['include_archived'] );
		$query_args       = $network_id > 0 ? array( 'number' => 0, 'network_id' => $network_id ) : array( 'number' => 0 );
		$matched = array();
		foreach ( get_sites( $query_args ) as $site ) {
			if ( ! $include_archived && ! empty( $site->archived ) ) { continue; }
			$blog_id     = (int) $site->blog_id;
			$site_net_id = (int) $site->site_id;
			$name        = self::resolve_site_name( $site );
			if ( '' !== $search && false === strpos( strtolower( $site->domain . $site->path . ' ' . $name ), $search ) ) { continue; }
			$matched[] = array(
				'blog_id' => $blog_id, 'network_id' => $site_net_id, 'name' => $name,
				'domain' => (string) $site->domain, 'path' => (string) $site->path,
				'url' => self::build_site_url( (string) $site->domain, (string) $site->path ),
				'status' => self::resolve_site_status( $site ),
				'is_main_site' => function_exists( 'is_main_site' ) ? is_main_site( $blog_id, $site_net_id ) : ( 1 === $blog_id ),
				'mcp_active' => self::is_plugin_site_active( $blog_id, $site_net_id, self::MCP_PLUGIN_FILE ),
				'ai_active' => self::is_plugin_site_active( $blog_id, $site_net_id, self::AI_PLUGIN_FILE ),
				'compass_active' => self::is_plugin_site_active( $blog_id, $site_net_id, self::COMPASS_PLUGIN_FILE ),
				'mcp_endpoint' => self::build_mcp_endpoint( (string) $site->domain, (string) $site->path ),
			);
		}
		$sliced = array_slice( $matched, 0, $limit );
		return array( 'total_matched' => count( $matched ), 'returned' => count( $sliced ), 'sites' => $sliced );
	}

	public static function get_site_summary( $input = array() ) {
		$site = self::resolve_site( is_array( $input ) ? $input : array() );
		if ( ! $site ) {
			return new WP_Error( 'castle_site_not_found', 'Target site was not found on any network.' );
		}
		$blog_id     = (int) $site->blog_id;
		$site_net_id = (int) $site->site_id;
		$endpoint    = self::build_mcp_endpoint( (string) $site->domain, (string) $site->path );

		switch_to_blog( $blog_id );
		try {
			$post_counts  = wp_count_posts( 'post' );
			$page_counts  = wp_count_posts( 'page' );
			$theme        = wp_get_theme();
			$site_plugins = (array) get_option( 'active_plugins', array() );
			$net_plugins  = array_keys( (array) get_network_option( $site_net_id, 'active_sitewide_plugins', array() ) );
			$overrides    = get_option( 'wpai_mcp_exposed_abilities', array() );
			$summary      = array(
				'blog_id' => $blog_id, 'network_id' => $site_net_id,
				'name' => (string) get_bloginfo( 'name' ), 'tagline' => (string) get_bloginfo( 'description' ),
				'url' => home_url( '/' ), 'admin_url' => admin_url(),
				'status' => self::resolve_site_status( $site ),
				'theme' => $theme ? (string) $theme->get( 'Name' ) : '',
				'wp_version' => (string) get_bloginfo( 'version' ),
				'published_posts' => isset( $post_counts->publish ) ? (int) $post_counts->publish : 0,
				'published_pages' => isset( $page_counts->publish ) ? (int) $page_counts->publish : 0,
				'active_plugins_count' => count( array_unique( array_merge( $site_plugins, $net_plugins ) ) ),
				'plugins' => array(
					'mcp_adapter' => self::is_plugin_site_active( $blog_id, $site_net_id, self::MCP_PLUGIN_FILE ),
					'ai' => self::is_plugin_site_active( $blog_id, $site_net_id, self::AI_PLUGIN_FILE ),
					'xophz_compass' => self::is_plugin_site_active( $blog_id, $site_net_id, self::COMPASS_PLUGIN_FILE ),
					'moving_castle' => self::is_plugin_site_active( $blog_id, $site_net_id, self::CASTLE_PLUGIN_FILE ),
					'woocommerce' => self::is_plugin_site_active( $blog_id, $site_net_id, self::WOO_PLUGIN_FILE ),
				),
				'mcp' => array(
					'endpoint' => $endpoint,
					'access_ui_enabled' => (bool) get_option( 'wpai_feature_mcp-adapter_enabled', false ),
					'exposure_overrides_count' => is_array( $overrides ) ? count( $overrides ) : 0,
				),
			);
		} finally {
			restore_current_blog();
		}
		return $summary;
	}

	public static function network_mcp_status( $input = array() ): array {
		$args              = is_array( $input ) ? $input : array();
		$include_sites     = ! empty( $args['include_sites'] );
		$networks          = self::list_networks( array( 'include_plugin_status' => true ) )['networks'];
		$nets_with_mcp     = 0;
		$nets_with_ai      = 0;
		$nets_with_compass = 0;

		foreach ( $networks as $net ) {
			if ( ! empty( $net['mcp_active'] ) ) { $nets_with_mcp++; }
			if ( ! empty( $net['ai_active'] ) ) { $nets_with_ai++; }
			if ( ! empty( $net['compass_active'] ) ) { $nets_with_compass++; }
		}

		$all_sites         = get_sites( array( 'number' => 0 ) );
		$sites_with_mcp    = 0;
		$sites_without_mcp = array();
		foreach ( $all_sites as $site ) {
			$blog_id     = (int) $site->blog_id;
			$site_net_id = (int) $site->site_id;
			if ( self::is_plugin_site_active( $blog_id, $site_net_id, self::MCP_PLUGIN_FILE ) ) { $sites_with_mcp++; continue; }
			if ( $include_sites ) {
				$sites_without_mcp[] = array( 'blog_id' => $blog_id, 'network_id' => $site_net_id, 'domain' => (string) $site->domain, 'path' => (string) $site->path, 'status' => self::resolve_site_status( $site ) );
			}
		}

		$result = array(
			'wp_version' => (string) get_bloginfo( 'version' ),
			'mcp_adapter_version' => defined( 'WP_MCP_VERSION' ) ? (string) WP_MCP_VERSION : '',
			'ai_plugin_version' => defined( 'WPAI_VERSION' ) ? (string) WPAI_VERSION : '',
			'application_passwords_available' => function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available(),
			'networks_total' => count( $networks ), 'networks_with_mcp' => $nets_with_mcp,
			'networks_with_ai' => $nets_with_ai, 'networks_with_compass' => $nets_with_compass,
			'sites_total' => count( $all_sites ), 'sites_with_mcp' => $sites_with_mcp, 'networks' => $networks,
		);
		if ( $include_sites ) {
			$result['sites_without_mcp'] = $sites_without_mcp;
		}
		return $result;
	}

	public static function query_site_content( $input = array() ) {
		$args    = is_array( $input ) ? $input : array();
		$blog_id = isset( $args['blog_id'] ) ? (int) $args['blog_id'] : 0;
		$site    = $blog_id > 0 ? get_site( $blog_id ) : null;
		if ( ! $site ) {
			return new WP_Error( 'castle_site_not_found', 'Target site was not found on any network.' );
		}

		$query       = sanitize_text_field( (string) ( $args['query'] ?? '' ) );
		$post_type   = sanitize_key( (string) ( $args['post_type'] ?? 'any' ) );
		$post_status = sanitize_key( (string) ( $args['post_status'] ?? 'publish' ) );
		$query_args  = array(
			'post_type'      => '' !== $post_type ? $post_type : 'any',
			'post_status'    => '' !== $post_status ? $post_status : 'publish',
			'posts_per_page' => max( 1, min( 25, (int) ( $args['limit'] ?? 10 ) ) ),
		);
		if ( '' !== $query ) {
			$query_args['s'] = $query;
		}

		$items = array();
		switch_to_blog( $blog_id );
		try {
			foreach ( get_posts( $query_args ) as $post ) {
				$items[] = array(
					'id' => (int) $post->ID, 'title' => get_the_title( $post ),
					'type' => (string) $post->post_type, 'status' => (string) $post->post_status,
					'date' => (string) $post->post_date, 'url' => get_permalink( $post ),
				);
			}
		} finally {
			restore_current_blog();
		}
		return array( 'blog_id' => $blog_id, 'domain' => (string) $site->domain, 'count' => count( $items ), 'items' => $items );
	}

	private static function get_definitions(): array {
		return array(
			'moving-castle/list-networks'      => self::build_definition( 'List Networks', 'Lists every WordPress network on this multi-network install with site counts and MCP activation status.', array( 'type' => 'object', 'properties' => array( 'include_plugin_status' => array( 'type' => 'boolean', 'default' => true ) ), 'additionalProperties' => false, 'default' => array() ), 'list_networks' ),
			'moving-castle/list-sites'         => self::build_definition( 'List Network Sites', 'Lists subsites across one or all networks with domain, status, plugin activation, and native MCP endpoint URLs.', array( 'type' => 'object', 'properties' => array( 'network_id' => array( 'type' => 'integer', 'default' => 0 ), 'search' => array( 'type' => 'string' ), 'limit' => array( 'type' => 'integer', 'default' => 100 ), 'include_archived' => array( 'type' => 'boolean', 'default' => false ) ), 'additionalProperties' => false, 'default' => array() ), 'list_sites' ),
			'moving-castle/get-site-summary'   => self::build_definition( 'Get Subsite Summary', 'Inspects site metadata, active plugins, and MCP Access readiness for a target subsite by blog_id or domain.', array( 'type' => 'object', 'properties' => array( 'blog_id' => array( 'type' => 'integer' ), 'domain' => array( 'type' => 'string' ) ), 'additionalProperties' => false, 'default' => array() ), 'get_site_summary' ),
			'moving-castle/network-mcp-status' => self::build_definition( 'Get Multi-Network MCP Status', 'Reports WordPress core, MCP Adapter, AI plugin, and per-network activation readiness across the entire cluster.', array( 'type' => 'object', 'properties' => array( 'include_sites' => array( 'type' => 'boolean', 'default' => false ) ), 'additionalProperties' => false, 'default' => array() ), 'network_mcp_status' ),
			'moving-castle/query-site-content' => self::build_definition( 'Query Subsite Content', 'Searches published or draft posts and pages on a target subsite by blog_id.', array( 'type' => 'object', 'properties' => array( 'blog_id' => array( 'type' => 'integer' ), 'query' => array( 'type' => 'string' ), 'post_type' => array( 'type' => 'string', 'default' => 'any' ), 'post_status' => array( 'type' => 'string', 'default' => 'publish' ), 'limit' => array( 'type' => 'integer', 'default' => 10 ) ), 'required' => array( 'blog_id' ), 'additionalProperties' => false ), 'query_site_content' ),
		);
	}

	private static function build_definition( string $label, string $desc, array $schema, string $method ): array {
		return array(
			'label' => $label, 'description' => $desc, 'category' => self::CATEGORY, 'input_schema' => $schema,
			'execute_callback' => array( __CLASS__, $method ), 'permission_callback' => array( __CLASS__, 'can_manage_network' ),
			'meta' => array( 'show_in_rest' => true, 'public' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'mcp' => array( 'public' => true ) ),
		);
	}

	private static function resolve_site( array $args ) {
		$blog_id = isset( $args['blog_id'] ) ? (int) $args['blog_id'] : 0;
		if ( $blog_id > 0 ) {
			return get_site( $blog_id );
		}
		$clean = self::normalize_domain( (string) ( $args['domain'] ?? '' ) );
		if ( '' === $clean ) {
			return null;
		}
		$bare = (string) preg_replace( '/^www\./i', '', $clean );
		foreach ( array_values( array_unique( array_filter( array( $clean, $bare, 'www.' . $bare ) ) ) ) as $candidate ) {
			$hits = get_sites( array( 'domain' => $candidate, 'number' => 1 ) );
			if ( ! empty( $hits ) ) { return $hits[0]; }
		}
		return null;
	}

	private static function normalize_domain( string $raw ): string {
		if ( class_exists( 'Moving_Castle_Network_Manager' ) ) {
			return Moving_Castle_Network_Manager::normalize_domain( $raw );
		}
		$clean = preg_replace( '#^https?://#i', '', strtolower( trim( $raw ) ) );
		$clean = preg_replace( '#/.*$#', '', (string) $clean );
		return rtrim( (string) preg_replace( '/:\d+$/', '', (string) $clean ), '.' );
	}

	private static function build_site_url( string $domain, string $path ): string {
		$clean = trim( $path );
		$norm  = ( '' === $clean || '/' === $clean ) ? '/' : '/' . trim( $clean, '/' ) . '/';
		return 'https://' . trim( $domain ) . $norm;
	}

	private static function build_mcp_endpoint( string $domain, string $path ): string {
		return self::build_site_url( $domain, $path ) . 'wp-json/mcp/mcp-adapter-default-server';
	}

	private static function resolve_site_name( $site ): string {
		if ( ! empty( $site->blogname ) ) {
			return (string) $site->blogname;
		}
		$name = (string) get_blog_option( (int) $site->blog_id, 'blogname', '' );
		return '' !== $name ? $name : (string) $site->domain;
	}

	private static function resolve_site_status( $site ): string {
		if ( class_exists( 'Moving_Castle_Network_Manager' ) ) {
			return Moving_Castle_Network_Manager::resolve_site_status( $site );
		}
		if ( ! empty( $site->deleted ) ) { return 'deleted'; }
		if ( ! empty( $site->spam ) ) { return 'spam'; }
		if ( ! empty( $site->archived ) ) { return 'archived'; }
		return 'active';
	}

	private static function is_plugin_network_active( int $network_id, string $plugin_file ): bool {
		$sitewide = get_network_option( $network_id, 'active_sitewide_plugins', array() );
		return is_array( $sitewide ) && isset( $sitewide[ $plugin_file ] );
	}

	private static function is_plugin_site_active( int $blog_id, int $network_id, string $plugin_file ): bool {
		if ( self::is_plugin_network_active( $network_id, $plugin_file ) ) { return true; }
		$active = get_blog_option( $blog_id, 'active_plugins', array() );
		return is_array( $active ) && in_array( $plugin_file, $active, true );
	}
}
