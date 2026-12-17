<?php

/**
 * Plugin Name: OSH Easy Library – Multilingual Knowledge Base & Tabbed Articles
 * Description: Create multilingual articles with tabs, nested folders and advanced search. Build multiple independent libraries with Pro.
 * Version: 1.0.7
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: OSH Group
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: osh-easy-library
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( defined( 'ELIB_VERSION' ) && !function_exists( 'oshlib_fs' ) ) {
    return;
}
if ( function_exists( 'oshlib_fs' ) ) {
    oshlib_fs()->set_basename( false, __FILE__ );
} else {
    if ( !function_exists( 'oshlib_fs' ) ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Unique Freemius SDK integration prefix.
        function oshlib_fs() {
            global $oshlib_fs;
            if ( !isset( $oshlib_fs ) ) {
                require_once __DIR__ . '/vendor/freemius/start.php';
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Unique Freemius SDK integration prefix.
                $oshlib_fs = fs_dynamic_init( array(
                    'id'               => '47680',
                    'slug'             => 'osh-easy-library',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_93b7d2d6070cbba354bb31f463edd',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'       => 'edit.php?post_type=elib_article',
                        'first-path' => ( is_multisite() ? false : 'edit.php?post_type=elib_article&page=elib-upgrade' ),
                        'account'    => true,
                        'pricing'    => false,
                        'contact'    => false,
                        'support'    => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $oshlib_fs;
        }

        oshlib_fs();
        oshlib_fs()->add_filter( 'pricing/show_annual_in_monthly', '__return_false' );
        oshlib_fs()->add_filter( 'plugin_icon', function () {
            return __DIR__ . '/assets/brand/icon.png';
        } );
        oshlib_fs()->add_filter( 'default_currency', function () {
            return 'eur';
        } );
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Unique Freemius SDK integration prefix.
        do_action( 'oshlib_fs_loaded' );
    }
    define( 'ELIB_VERSION', '1.0.7' );
    define( 'ELIB_PATH', plugin_dir_path( __FILE__ ) );
    define( 'ELIB_URL', plugin_dir_url( __FILE__ ) );
    function elib_display_lang() {
        $current = (string) get_option( 'elib_display_language', 'en' );
        if ( function_exists( 'elib_view_language' ) && did_action( 'wp' ) ) {
            $current = elib_view_language( $current );
        }
        return ( in_array( $current, array(
            'ar',
            'en',
            'nl',
            'de',
            'ur',
            'tr',
            'es',
            'fr',
            'ru'
        ), true ) ? $current : 'en' );
    }

    function elib_admin_lang() {
        return ( get_option( 'elib_admin_language', 'en' ) === 'ar' ? 'ar' : 'en' );
    }

    function elib_t(  $en, $ar  ) {
        return ( elib_admin_lang() === 'ar' ? $ar : $en );
    }

    /**
     * Preserve the original URL prefix on sites upgraded from an earlier OSH Easy Library build.
     * New installations use /maktaba/ by default. Upgrades must not silently change URLs.
     */
    function elib_preserve_existing_article_base() {
        if ( get_option( 'elib_article_base', false ) !== false ) {
            return;
        }
        $is_upgrade = get_option( 'elib_rewrite_version', false ) !== false;
        if ( !$is_upgrade ) {
            global $wpdb;
            // Also recognize older builds that created articles before version tracking existed.
            // This one-time migration runs before the post type is registered and must detect every stored status, including trash and unregistered legacy statuses. A cached or filtered result could change existing public URLs.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time prepared existence check before post type registration; the resulting decision is persisted in elib_article_base.
            $is_upgrade = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 1", 'elib_article' ) );
        }
        update_option( 'elib_article_base', ( $is_upgrade ? 'library-article' : 'maktaba' ) );
    }

    add_action( 'init', 'elib_preserve_existing_article_base', 0 );
    /** Public article URL section. Keep one required prefix to avoid page URL collisions. */
    function elib_article_base() {
        $base = sanitize_title( (string) get_option( 'elib_article_base', 'maktaba' ) );
        return ( $base && preg_match( '/^[a-z0-9-]{2,60}$/', $base ) ? $base : 'maktaba' );
    }

    function elib_register_content() {
        register_post_type( 'elib_article', array(
            'labels'              => array(
                'name'          => elib_t( 'Library Articles', 'مقالات المكتبة' ),
                'singular_name' => elib_t( 'Library Article', 'مقال مكتبة' ),
                'menu_name'     => 'OSH Easy Library',
                'add_new_item'  => elib_t( 'Add Article', 'إضافة مقال' ),
                'edit_item'     => elib_t( 'Edit Article', 'تحرير مقال' ),
                'all_items'     => elib_t( 'All Articles', 'جميع المقالات' ),
                'not_found'     => elib_t( 'No articles found', 'لا توجد مقالات' ),
            ),
            'public'              => true,
            'publicly_queryable'  => true,
            'exclude_from_search' => false,
            'has_archive'         => false,
            'show_in_rest'        => false,
            'show_in_menu'        => true,
            'menu_icon'           => ELIB_URL . 'assets/brand/menu.png',
            'supports'            => array(
                'title',
                'revisions',
                'page-attributes',
                'thumbnail',
                'excerpt'
            ),
            'rewrite'             => array(
                'slug'       => elib_article_base(),
                'with_front' => false,
            ),
            'taxonomies'          => array('elib_folder', 'elib_tag'),
        ) );
        register_taxonomy( 'elib_tag', array('elib_article'), array(
            'labels'             => array(
                'name'          => elib_t( 'Tags', 'الوسوم' ),
                'singular_name' => elib_t( 'Tag', 'وسم' ),
                'menu_name'     => elib_t( 'Tags', 'الوسوم' ),
            ),
            'hierarchical'       => false,
            'show_ui'            => true,
            'show_admin_column'  => true,
            'public'             => false,
            'publicly_queryable' => false,
            'rewrite'            => false,
            'query_var'          => false,
        ) );
        $current_base = preg_quote( elib_article_base(), '/' );
        add_rewrite_rule( '^' . $current_base . '/([^/]+)/lang/([a-zA-Z]{2,3}(?:-[a-zA-Z]{2,4})?)/?$', 'index.php?elib_article=$matches[1]&elib_lang=$matches[2]', 'top' );
        // Preserve older URLs after an admin changes the article URL prefix.
        foreach ( (array) get_option( 'elib_legacy_bases', array() ) as $old_base ) {
            $old_base = sanitize_title( $old_base );
            if ( $old_base === elib_article_base() || !preg_match( '/^[a-z0-9-]{2,60}$/', $old_base ) ) {
                continue;
            }
            $quoted = preg_quote( $old_base, '/' );
            add_rewrite_rule( '^' . $quoted . '/([^/]+)/lang/([a-zA-Z]{2,3}(?:-[a-zA-Z]{2,4})?)/?$', 'index.php?elib_article=$matches[1]&elib_lang=$matches[2]&elib_old_base=1', 'top' );
            add_rewrite_rule( '^' . $quoted . '/([^/]+)/?$', 'index.php?elib_article=$matches[1]&elib_old_base=1', 'top' );
        }
        register_taxonomy( 'elib_folder', array('elib_article'), array(
            'labels'            => array(
                'name'          => elib_t( 'Folders', 'المجلدات' ),
                'singular_name' => elib_t( 'Folder', 'مجلد' ),
                'menu_name'     => elib_t( 'Folders', 'المجلدات' ),
                'add_new_item'  => elib_t( 'Add Folder', 'إضافة مجلد' ),
                'parent_item'   => elib_t( 'Parent Folder', 'المجلد الأب' ),
            ),
            'hierarchical'      => true,
            'show_ui'           => true,
            'show_admin_column' => true,
            'show_in_rest'      => false,
            'public'            => true,
            'rewrite'           => array(
                'slug'         => 'library-folder',
                'with_front'   => false,
                'hierarchical' => false,
            ),
        ) );
    }

    add_action( 'init', 'elib_register_content' );
    function elib_activate() {
        elib_preserve_existing_article_base();
        elib_register_content();
        flush_rewrite_rules();
    }

    register_activation_hook( __FILE__, 'elib_activate' );
    register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );
    // When updating the plugin, refresh rewrite rules once for language-specific article URLs.
    add_action( 'admin_init', function () {
        if ( get_option( 'elib_rewrite_version' ) !== ELIB_VERSION ) {
            elib_register_content();
            flush_rewrite_rules( false );
            update_option( 'elib_rewrite_version', ELIB_VERSION );
        }
    } );
    function elib_tabs(  $post_id  ) {
        $stored = get_post_meta( $post_id, '_elib_tabs', true );
        if ( !is_array( $stored ) || empty( $stored ) ) {
            return array(array(
                'label' => elib_t( 'Content', 'المحتوى' ),
                'kind'  => 'content',
                'lang'  => '',
                'body'  => '',
            ));
        }
        return $stored;
    }

    require_once ELIB_PATH . 'includes/licensing.php';
    require_once ELIB_PATH . 'includes/public-i18n.php';
    require_once ELIB_PATH . 'includes/admin.php';
    require_once ELIB_PATH . 'includes/recovery.php';
    require_once ELIB_PATH . 'includes/frontend.php';
    require_once ELIB_PATH . 'includes/search.php';
    require_once ELIB_PATH . 'includes/order.php';
    require_once ELIB_PATH . 'includes/help.php';
    require_once ELIB_PATH . 'includes/appearance.php';
    require_once ELIB_PATH . 'includes/seo-sitemap.php';
    require_once ELIB_PATH . 'includes/quality.php';
    require_once ELIB_PATH . 'includes/backup.php';
    require_once ELIB_PATH . 'includes/backup-parts.php';
    require_once ELIB_PATH . 'includes/backup-recovery.php';
    require_once ELIB_PATH . 'includes/backup-jobs.php';
    require_once ELIB_PATH . 'includes/restore-jobs.php';
    require_once ELIB_PATH . 'includes/article-details.php';
    require_once ELIB_PATH . 'includes/libraries.php';
}
// End single-instance guard.