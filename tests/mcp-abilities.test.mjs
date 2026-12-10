import assert from 'node:assert/strict';
import { describe, it } from '../../xophz-compass/tests/harness/test-framework.mjs';
import { runPhpJson } from '../../xophz-compass/tests/harness/php-executor.mjs';
import { fakeWp, PLUGIN_DIR } from './helpers/wp-fakes.mjs';

const seed = {
  multisite: true,
  currentNetworkId: 1,
  networks: [
    {
      id: 1,
      domain: 'hub.localhost',
      path: '/',
      options: {
        site_name: 'Hub Network',
        active_sitewide_plugins: {
          'mcp-adapter/mcp-adapter.php': 1,
          'ai/ai.php': 1,
          'xophz-compass/xophz-compass.php': 1,
        },
      },
    },
    {
      id: 2,
      domain: 'two.localhost',
      path: '/',
      options: {
        site_name: 'Second Network',
        active_sitewide_plugins: {},
      },
    },
  ],
  sites: [
    {
      id: 1,
      networkId: 1,
      domain: 'hub.localhost',
      path: '/',
      title: 'Hub Main',
      options: {
        blogname: 'Hub Main',
        blogdescription: 'Primary Hub',
        active_plugins: [ 'xophz-compass-moving-castle/xophz-compass-moving-castle.php' ],
        'wpai_feature_mcp-adapter_enabled': 1,
        wpai_mcp_exposed_abilities: { 'core/get-site-info': true },
      },
    },
    {
      id: 2,
      networkId: 1,
      domain: 'shop.hub.localhost',
      path: '/',
      title: 'Shop Site',
      options: {
        blogname: 'Shop Site',
        blogdescription: 'Storefront',
        active_plugins: [ 'woocommerce/woocommerce.php' ],
      },
    },
    {
      id: 3,
      networkId: 2,
      domain: 'www.westwood.localhost',
      path: '/',
      title: 'Westwood Store',
      options: {
        blogname: 'Westwood Store',
        blogdescription: 'Westwood',
        active_plugins: [ 'mcp-adapter/mcp-adapter.php', 'woocommerce/woocommerce.php' ],
        'wpai_feature_mcp-adapter_enabled': 1,
      },
    },
    {
      id: 4,
      networkId: 2,
      domain: 'archived.two.localhost',
      path: '/',
      title: 'Archived Blog',
      archived: true,
      options: { blogname: 'Archived Blog' },
    },
  ],
};

function mcpPrelude( customSeed, extraConfig = {} ) {
  const cfg = JSON.stringify( {
    canManageNetwork: true,
    wpVersion: '7.2',
    mcpVersion: '0.7.2',
    aiVersion: '1.5.0',
    appPasswords: true,
    postsByBlog: {},
    ...extraConfig,
  } );
  return fakeWp( customSeed ) + `
define( 'WP_MCP_VERSION', ${ JSON.stringify( extraConfig.mcpVersion ?? '0.7.2' ) } );
define( 'WPAI_VERSION', ${ JSON.stringify( extraConfig.aiVersion ?? '1.5.0' ) } );
$GLOBALS['mcp_test'] = array(
  'cfg'          => json_decode( base64_decode( '${ Buffer.from( cfg ).toString( 'base64' ) }' ), true ),
  'categories'   => array(),
  'abilities'    => array(),
  'blog_stack'   => array(),
  'current_blog' => 1,
);

function current_user_can( $cap ) {
  if ( 'manage_network' === $cap ) {
    return ! empty( $GLOBALS['mcp_test']['cfg']['canManageNetwork'] );
  }
  return false;
}
function get_option( $key, $default = false ) {
  $blog_id = (int) $GLOBALS['mcp_test']['current_blog'];
  $opts    = $GLOBALS['fake']['blog_options'][ $blog_id ] ?? array();
  return array_key_exists( $key, $opts ) ? $opts[ $key ] : $default;
}
function admin_url( $path = '' ) {
  $blog_id = (int) $GLOBALS['mcp_test']['current_blog'];
  $site    = $GLOBALS['fake']['sites'][ $blog_id ] ?? null;
  $domain  = $site ? $site['domain'] : 'localhost';
  $spath   = $site ? $site['path'] : '/';
  return 'https://' . $domain . $spath . 'wp-admin/' . ltrim( (string) $path, '/' );
}
if ( ! function_exists( 'home_url' ) ) {
  function home_url( $path = '' ) {
    $blog_id = (int) $GLOBALS['mcp_test']['current_blog'];
    $site    = $GLOBALS['fake']['sites'][ $blog_id ] ?? null;
    $domain  = $site ? $site['domain'] : 'localhost';
    $spath   = $site ? $site['path'] : '/';
    return 'https://' . $domain . $spath . ltrim( (string) $path, '/' );
  }
}
if ( ! function_exists( 'wp_register_ability_category' ) ) {
  function wp_register_ability_category( $slug, $args ) {
    $GLOBALS['mcp_test']['categories'][ $slug ] = $args;
  }
}
if ( ! function_exists( 'wp_has_ability' ) ) {
  function wp_has_ability( $name ) {
    return isset( $GLOBALS['mcp_test']['abilities'][ $name ] );
  }
}
if ( ! function_exists( 'wp_register_ability' ) ) {
  function wp_register_ability( $name, $args ) {
    $GLOBALS['mcp_test']['abilities'][ $name ] = $args;
  }
}
if ( ! function_exists( 'switch_to_blog' ) ) {
  function switch_to_blog( $blog_id ) {
    $GLOBALS['mcp_test']['blog_stack'][] = $GLOBALS['mcp_test']['current_blog'];
    $GLOBALS['mcp_test']['current_blog'] = (int) $blog_id;
    return true;
  }
}
if ( ! function_exists( 'restore_current_blog' ) ) {
  function restore_current_blog() {
    if ( ! empty( $GLOBALS['mcp_test']['blog_stack'] ) ) {
      $GLOBALS['mcp_test']['current_blog'] = array_pop( $GLOBALS['mcp_test']['blog_stack'] );
    }
    return true;
  }
}
if ( ! function_exists( 'is_main_site' ) ) {
  function is_main_site( $site_id = null, $network_id = null ) {
    $site_id = null === $site_id ? (int) $GLOBALS['mcp_test']['current_blog'] : (int) $site_id;
    return 1 === $site_id || 3 === $site_id;
  }
}
if ( ! function_exists( 'wp_count_posts' ) ) {
  function wp_count_posts( $type = 'post' ) {
    $blog_id = (int) $GLOBALS['mcp_test']['current_blog'];
    $posts   = $GLOBALS['mcp_test']['cfg']['postsByBlog'][ (string) $blog_id ] ?? array();
    $pub     = 0;
    foreach ( $posts as $p ) {
      if ( ( $p['post_type'] ?? 'post' ) === $type && ( $p['post_status'] ?? 'publish' ) === 'publish' ) {
        $pub++;
      }
    }
    return (object) array( 'publish' => $pub );
  }
}
if ( ! function_exists( 'get_posts' ) ) {
  function get_posts( $args = array() ) {
    $blog_id = (int) $GLOBALS['mcp_test']['current_blog'];
    $posts   = $GLOBALS['mcp_test']['cfg']['postsByBlog'][ (string) $blog_id ] ?? array();
    $out     = array();
    foreach ( $posts as $p ) {
      if ( ! empty( $args['post_type'] ) && 'any' !== $args['post_type'] && ( $p['post_type'] ?? 'post' ) !== $args['post_type'] ) {
        continue;
      }
      if ( ! empty( $args['post_status'] ) && 'any' !== $args['post_status'] && ( $p['post_status'] ?? 'publish' ) !== $args['post_status'] ) {
        continue;
      }
      if ( ! empty( $args['s'] ) && false === stripos( ( $p['post_title'] ?? '' ), $args['s'] ) ) {
        continue;
      }
      $out[] = (object) $p;
    }
    $limit = isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : 10;
    return array_slice( $out, 0, $limit );
  }
}
if ( ! function_exists( 'get_the_title' ) ) {
  function get_the_title( $post ) { return is_object( $post ) ? (string) ( $post->post_title ?? '' ) : ''; }
}
if ( ! function_exists( 'get_permalink' ) ) {
  function get_permalink( $post ) { return is_object( $post ) ? (string) ( $post->url ?? '' ) : ''; }
}
if ( ! function_exists( 'get_bloginfo' ) ) {
  function get_bloginfo( $show = '' ) {
    if ( 'version' === $show ) { return (string) $GLOBALS['mcp_test']['cfg']['wpVersion']; }
    if ( 'name' === $show ) { return (string) get_option( 'blogname', '' ); }
    if ( 'description' === $show ) { return (string) get_option( 'blogdescription', '' ); }
    return '';
  }
}
if ( ! function_exists( 'wp_get_theme' ) ) {
  function wp_get_theme() {
    return new class {
      public function get( $k ) { return 'Name' === $k ? 'Magic Hat' : ''; }
    };
  }
}
if ( ! function_exists( 'wp_is_application_passwords_available' ) ) {
  function wp_is_application_passwords_available() {
    return ! empty( $GLOBALS['mcp_test']['cfg']['appPasswords'] );
  }
}
require_once '${ PLUGIN_DIR }/includes/class-moving-castle-network-manager.php';
require_once '${ PLUGIN_DIR }/includes/class-moving-castle-mcp-abilities.php';
`;
}

describe( 'Moving Castle MCP Abilities', () => {
  it( 'registers category and 5 public readonly abilities on multisite, none on single-site', () => {
    const msOut = runPhpJson( mcpPrelude( seed ) + `
      $mcp = new Moving_Castle_MCP_Abilities();
      $mcp->register_category();
      $mcp->register_abilities();
      $meta = array();
      foreach ( $GLOBALS['mcp_test']['abilities'] as $name => $def ) {
        $meta[ $name ] = array(
          'category' => $def['category'],
          'meta'     => $def['meta'],
          'perm'     => call_user_func( $def['permission_callback'] ),
        );
      }
      echo json_encode( array( 'cats' => array_keys( $GLOBALS['mcp_test']['categories'] ), 'abilities' => $meta ) );
    ` );
    assert.deepEqual( msOut.cats, [ 'moving-castle' ] );
    const expectedNames = [
      'moving-castle/list-networks',
      'moving-castle/list-sites',
      'moving-castle/get-site-summary',
      'moving-castle/network-mcp-status',
      'moving-castle/query-site-content',
    ];
    assert.deepEqual( Object.keys( msOut.abilities ), expectedNames );
    for ( const name of expectedNames ) {
      const item = msOut.abilities[ name ];
      assert.equal( item.category, 'moving-castle' );
      assert.equal( item.meta.show_in_rest, true );
      assert.equal( item.meta.public, true );
      assert.equal( item.meta.mcp.public, true );
      assert.equal( item.meta.annotations.readonly, true );
      assert.equal( item.meta.annotations.destructive, false );
      assert.equal( item.perm, true );
    }

    const singleOut = runPhpJson( mcpPrelude( { ...seed, multisite: false } ) + `
      $mcp = new Moving_Castle_MCP_Abilities();
      $mcp->register_category();
      $mcp->register_abilities();
      echo json_encode( array( 'cats' => $GLOBALS['mcp_test']['categories'], 'abs' => $GLOBALS['mcp_test']['abilities'] ) );
    ` );
    assert.deepEqual( singleOut.cats, [] );
    assert.deepEqual( singleOut.abs, [] );
  } );

  it( 'fails closed for non-super-admins on permission callback', () => {
    const out = runPhpJson( mcpPrelude( seed, { canManageNetwork: false } ) + `
      $mcp = new Moving_Castle_MCP_Abilities();
      $mcp->register_abilities();
      $perms = array();
      foreach ( $GLOBALS['mcp_test']['abilities'] as $name => $def ) {
        $perms[ $name ] = call_user_func( $def['permission_callback'] );
      }
      echo json_encode( $perms );
    ` );
    for ( const val of Object.values( out ) ) {
      assert.equal( val, false );
    }
  } );

  it( 'list-networks reports per-network plugin flags and mcp_endpoint', () => {
    const out = runPhpJson( mcpPrelude( seed ) + `
      $full = Moving_Castle_MCP_Abilities::list_networks( array() );
      $min  = Moving_Castle_MCP_Abilities::list_networks( array( 'include_plugin_status' => false ) );
      echo json_encode( array( 'full' => $full, 'min' => $min ) );
    ` );
    assert.equal( out.full.count, 2 );
    assert.equal( out.full.current_network_id, 1 );
    assert.equal( out.full.networks[0].mcp_active, true );
    assert.equal( out.full.networks[0].ai_active, true );
    assert.equal( out.full.networks[0].compass_active, true );
    assert.equal( out.full.networks[0].mcp_endpoint, 'https://hub.localhost/wp-json/mcp/mcp-adapter-default-server' );
    assert.equal( out.full.networks[1].mcp_active, false );
    assert.equal( 'mcp_active' in out.min.networks[0], false );
  } );

  it( 'list-sites filters by network_id, search, limit, and archived flag', () => {
    const out = runPhpJson( mcpPrelude( seed ) + `
      $all      = Moving_Castle_MCP_Abilities::list_sites( array() );
      $net2     = Moving_Castle_MCP_Abilities::list_sites( array( 'network_id' => 2, 'include_archived' => true ) );
      $searched = Moving_Castle_MCP_Abilities::list_sites( array( 'search' => 'westwood' ) );
      $limited  = Moving_Castle_MCP_Abilities::list_sites( array( 'limit' => 1 ) );
      echo json_encode( compact( 'all', 'net2', 'searched', 'limited' ) );
    ` );
    assert.equal( out.all.total_matched, 3 );
    assert.equal( out.net2.total_matched, 2 );
    assert.equal( out.searched.total_matched, 1 );
    assert.equal( out.searched.sites[0].blog_id, 3 );
    assert.equal( out.searched.sites[0].mcp_active, true );
    assert.equal( out.limited.total_matched, 3 );
    assert.equal( out.limited.returned, 1 );
  } );

  it( 'get-site-summary resolves by blog_id and normalized domain, restores blog context, and errors when missing', () => {
    const out = runPhpJson( mcpPrelude( seed ) + `
      $byId   = Moving_Castle_MCP_Abilities::get_site_summary( array( 'blog_id' => 1 ) );
      $byDom  = Moving_Castle_MCP_Abilities::get_site_summary( array( 'domain' => 'https://westwood.localhost/shop' ) );
      $miss   = Moving_Castle_MCP_Abilities::get_site_summary( array( 'domain' => 'missing.localhost' ) );
      echo json_encode( array(
        'byId' => $byId,
        'byDom' => $byDom,
        'missCode' => is_wp_error( $miss ) ? $miss->get_error_code() : null,
        'blogAfter' => $GLOBALS['mcp_test']['current_blog'],
        'stackAfter' => $GLOBALS['mcp_test']['blog_stack'],
      ) );
    ` );
    assert.equal( out.byId.blog_id, 1 );
    assert.equal( out.byId.mcp.access_ui_enabled, true );
    assert.equal( out.byId.mcp.exposure_overrides_count, 1 );
    assert.equal( out.byDom.blog_id, 3 );
    assert.equal( out.byDom.plugins.mcp_adapter, true );
    assert.equal( out.byDom.plugins.woocommerce, true );
    assert.equal( out.byDom.mcp.endpoint, 'https://www.westwood.localhost/wp-json/mcp/mcp-adapter-default-server' );
    assert.equal( out.missCode, 'castle_site_not_found' );
    assert.equal( out.blogAfter, 1 );
    assert.deepEqual( out.stackAfter, [] );
  } );

  it( 'network-mcp-status aggregates network and site MCP readiness', () => {
    const out = runPhpJson( mcpPrelude( seed ) + `
      echo json_encode( Moving_Castle_MCP_Abilities::network_mcp_status( array( 'include_sites' => true ) ) );
    ` );
    assert.equal( out.wp_version, '7.2' );
    assert.equal( out.mcp_adapter_version, '0.7.2' );
    assert.equal( out.ai_plugin_version, '1.5.0' );
    assert.equal( out.application_passwords_available, true );
    assert.equal( out.networks_total, 2 );
    assert.equal( out.networks_with_mcp, 1 );
    assert.equal( out.networks_with_ai, 1 );
    assert.equal( out.networks_with_compass, 1 );
    assert.equal( out.sites_total, 4 );
    assert.equal( out.sites_with_mcp, 3 );
    assert.equal( out.sites_without_mcp.length, 1 );
    assert.equal( out.sites_without_mcp[0].blog_id, 4 );
  } );

  it( 'query-site-content returns posts from target blog, restores context, and errors on missing blog_id', () => {
    const postsByBlog = {
      '3': [
        { ID: 10, post_title: 'Vintage Mug', post_type: 'product', post_status: 'publish', post_date: '2026-12-01', url: 'https://www.westwood.localhost/p/10' },
        { ID: 11, post_title: 'Draft Tee', post_type: 'product', post_status: 'draft', post_date: '2026-12-02', url: 'https://www.westwood.localhost/p/11' },
      ],
    };
    const out = runPhpJson( mcpPrelude( seed, { postsByBlog } ) + `
      $ok   = Moving_Castle_MCP_Abilities::query_site_content( array( 'blog_id' => 3, 'query' => 'Vintage' ) );
      $miss = Moving_Castle_MCP_Abilities::query_site_content( array( 'blog_id' => 999 ) );
      echo json_encode( array(
        'ok' => $ok,
        'missCode' => is_wp_error( $miss ) ? $miss->get_error_code() : null,
        'blogAfter' => $GLOBALS['mcp_test']['current_blog'],
      ) );
    ` );
    assert.equal( out.ok.blog_id, 3 );
    assert.equal( out.ok.count, 1 );
    assert.equal( out.ok.items[0].title, 'Vintage Mug' );
    assert.equal( out.missCode, 'castle_site_not_found' );
    assert.equal( out.blogAfter, 1 );
  } );
} );
