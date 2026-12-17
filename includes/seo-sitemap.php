<?php
/**
 * A small paginated XML sitemap for per-language article URLs.
 * These URLs share a single WordPress post, so standard post-type sitemaps
 * alone cannot list all of them.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function elib_language_sitemap_url( $page = 1 ) {
    return home_url( '/easy-library-translations-' . max( 1, absint( $page ) ) . '.xml' );
}
function elib_sitemap_page_count() {
    $counts = wp_count_posts( 'elib_article' );
    $published = isset( $counts->publish ) ? (int) $counts->publish : 0;
    return (int) ceil( $published / 300 );
}
add_action( 'init', function() {
    add_rewrite_rule( '^easy-library-translations-([1-9][0-9]*)\.xml$', 'index.php?elib_lang_sitemap=$matches[1]', 'top' );
} );
add_filter( 'query_vars', function( $query_vars ) { $query_vars[] = 'elib_lang_sitemap'; return $query_vars; } );

/** Respect Rank Math's post-level indexing choices. */
function elib_sitemap_article_allowed( $post_id ) {
    $robots = get_post_meta( $post_id, 'rank_math_robots', true );
    return ! ( is_array( $robots ) && in_array( 'noindex', $robots, true ) );
}

add_action( 'template_redirect', function() {
    $page = absint( get_query_var( 'elib_lang_sitemap', 0 ) );
    if ( ! $page ) { return; }
    if ( get_option( 'blog_public', '1' ) === '0' || $page > max( 1, elib_sitemap_page_count() ) ) {
        status_header( 404 ); nocache_headers(); exit;
    }
    $query = new WP_Query( array(
        'post_type' => 'elib_article', 'post_status' => 'publish',
        'posts_per_page' => 300, 'paged' => $page, 'orderby' => 'ID', 'order' => 'ASC',
        'fields' => 'ids', 'no_found_rows' => true, 'ignore_sticky_posts' => true,
    ) );
    status_header( 200 );
    header( 'Content-Type: application/xml; charset=UTF-8' );
    header( 'X-Content-Type-Options: nosniff' );
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
    foreach ( $query->posts as $id ) {
        if ( ! elib_sitemap_article_allowed( $id ) ) { continue; }
        $article = get_post( $id );
        if ( ! $article || $article->post_password !== '' ) { continue; }
        $languages = elib_translation_map( $article );
        if ( ! $languages ) { continue; }
        $lastmod = get_post_modified_time( 'c', true, $article );
        foreach ( $languages as $lang => $index ) {
            $url = elib_article_public_url( $article, $lang );
            echo '<url><loc>' . esc_xml( $url ) . '</loc>';
            if ( $lastmod ) { echo '<lastmod>' . esc_xml( $lastmod ) . '</lastmod>'; }
            if ( count( $languages ) > 1 ) {
                foreach ( $languages as $code => $other_index ) {
                    echo '<xhtml:link rel="alternate" hreflang="' . esc_attr( $code ) . '" href="' . esc_xml( elib_article_public_url( $article, $code ) ) . '" />';
                }
            }
            echo '</url>' . "\n";
        }
    }
    echo '</urlset>';
    exit;
}, 0 );

/** Rank Math officially provides this hook for custom sitemap-index entries. */
add_filter( 'rank_math/sitemap/index', function( $xml ) {
    if ( get_option( 'blog_public', '1' ) === '0' ) { return $xml; }
    $count = elib_sitemap_page_count();
    for ( $page = 1; $page <= $count; $page++ ) {
        $xml .= '<sitemap><loc>' . esc_xml( elib_language_sitemap_url( $page ) ) . '</loc></sitemap>';
    }
    return $xml;
}, 11 );

/** Avoid redirected /maktaba/post-slug/ aliases appearing alongside their language URLs. */
add_filter( 'rank_math/sitemap/entry', function( $entry, $type, $object ) {
    if ( $type !== 'post' || ! $object instanceof WP_Post || $object->post_type !== 'elib_article' ) { return $entry; }
    if ( $object->post_password !== '' ) { return false; }
    $tabs = elib_tabs( $object->ID );
    $map = elib_translation_map( $object );
    if ( $map && isset( $tabs[0]['kind'] ) && $tabs[0]['kind'] === 'translation' ) { return false; }
    return $entry;
}, 15, 3 );

/** If no SEO plugin provides a sitemap index, expose the translation sitemap for crawlers. */
add_filter( 'robots_txt', function( $output, $public ) {
    if ( ! $public || defined( 'RANK_MATH_VERSION' ) || ! elib_sitemap_page_count() ) { return $output; }
    $output .= "\nSitemap: " . elib_language_sitemap_url() . "\n";
    return $output;
}, 20, 2 );

/** A fallback page description on sites without Rank Math. */
add_action( 'wp_head', function() {
    if ( defined( 'RANK_MATH_VERSION' ) || ! function_exists( 'elib_translation_seo_context' ) ) { return; }
    $context = elib_translation_seo_context();
    if ( ! $context ) { return; }
    $custom = trim( (string) ( $context['tab']['meta_description'] ?? '' ) );
    $plain = $custom !== '' ? $custom : trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $context['tab']['body'] ) ) ) );
    if ( $plain ) { echo '<meta name="description" content="' . esc_attr( wp_html_excerpt( $plain, 160, '…' ) ) . '" />' . "\n"; }
}, 8 );
