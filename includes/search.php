<?php
/**
 * OSH Easy Library search: one normalized, update-on-save index for article text,
 * and live taxonomy queries for folder titles and descriptions.
 * Does not load every article body into the visitor's browser.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function elib_search_query_text() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/navigation parameter; mutations have separate nonce and capability checks.
    if ( ! isset( $_GET['elib_q'] ) || ! is_string( $_GET['elib_q'] ) ) { return ''; }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/navigation parameter; mutations have separate nonce and capability checks.
    $value = trim( sanitize_text_field( wp_unslash( $_GET['elib_q'] ) ) );
    return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 120 ) : implode( '', array_slice( preg_split( '//u', $value, -1, PREG_SPLIT_NO_EMPTY ), 0, 120 ) );
}
function elib_search_scope( $folder_id = 0, $article_id = 0 ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/navigation parameter; mutations have separate nonce and capability checks.
    $raw = isset( $_GET['elib_scope'] ) && is_string( $_GET['elib_scope'] ) ? sanitize_key( wp_unslash( $_GET['elib_scope'] ) ) : 'all';
    return $raw === 'article' && $article_id ? 'article' : ( $raw === 'folder' && $folder_id ? 'folder' : 'all' );
}
function elib_search_plain( $html ) {
    $text = html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    return trim( preg_replace( '/\s+/u', ' ', $text ) );
}
function elib_search_normalize_characters( $text ) {
    $text = str_replace( array( 'أ', 'إ', 'آ', 'ٱ', 'ى', 'ؤ', 'ئ', 'ـ' ), array( 'ا', 'ا', 'ا', 'ا', 'ي', 'و', 'ي', '' ), $text );
    $text = preg_replace( '/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]/u', '', $text );
    return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
}
function elib_search_normalize( $text ) {
    return elib_search_normalize_characters( elib_search_plain( $text ) );
}
function elib_search_contains( $text, $needle ) {
    $needle = elib_search_normalize( $needle );
    return $needle !== '' && strpos( elib_search_normalize( $text ), $needle ) !== false;
}

/** Text is indexed on publish/save, not flattened into a frontend JS payload. */
function elib_search_index_article( $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post || $post->post_type !== 'elib_article' || wp_is_post_revision( $post_id ) ) { return; }
    $parts = array( $post->post_title, $post->post_content, $post->post_excerpt, get_post_meta( $post_id, '_elib_summary', true ) );
    foreach ( elib_tabs( $post_id ) as $tab ) {
        $parts[] = isset( $tab['label'] ) ? $tab['label'] : '';
        $parts[] = isset( $tab['page_title'] ) ? $tab['page_title'] : '';
        $parts[] = isset( $tab['body'] ) ? $tab['body'] : '';
        $parts[] = $tab['source'] ?? '';
    }
    $tags = wp_get_post_terms( $post_id, 'elib_tag', array( 'fields' => 'names' ) );
    if ( ! is_wp_error( $tags ) ) { $parts = array_merge( $parts, $tags ); }
    $content = elib_search_normalize( implode( ' ', $parts ) );
    update_post_meta( $post_id, '_elib_search_index', $content );
}
add_action( 'save_post_elib_article', 'elib_search_index_article', 45, 1 );
function elib_search_reindex_on_meta( $meta_id, $post_id, $meta_key ) {
    if ( in_array( $meta_key, array( '_elib_tabs', '_elib_summary' ), true ) ) { elib_search_index_article( $post_id ); }
}
add_action( 'added_post_meta', 'elib_search_reindex_on_meta', 15, 3 );
add_action( 'updated_post_meta', 'elib_search_reindex_on_meta', 15, 3 );
add_action( 'deleted_post_meta', 'elib_search_reindex_on_meta', 15, 3 );
/** Backfill existing posts in bounded admin requests after plugin upgrade. */
function elib_search_backfill() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $schema = 'normalized-tabs-2';
    if ( get_option( 'elib_search_schema' ) === $schema ) { return; }
    global $wpdb;
    $last = absint( get_option( 'elib_search_cursor', 0 ) );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
    $ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND ID > %d ORDER BY ID ASC LIMIT 100",
        'elib_article', $last
    ) );
    foreach ( $ids as $id ) { elib_search_index_article( (int) $id ); $last = (int) $id; }
    if ( count( $ids ) < 100 ) {
        update_option( 'elib_search_schema', $schema, false );
        delete_option( 'elib_search_cursor' );
    } else { update_option( 'elib_search_cursor', $last, false ); }
}
add_action( 'admin_init', 'elib_search_backfill', 30 );

function elib_search_folder_contains( $term_id, $root_id ) {
    return ! $root_id || (int) $term_id === (int) $root_id || in_array( (int) $root_id, elib_term_ancestor_ids( $term_id ), true );
}
function elib_search_article_in_folder( $post_id, $root_id ) {
    if ( ! $root_id ) { return true; }
    $terms = wp_get_post_terms( $post_id, 'elib_folder', array( 'fields' => 'ids' ) );
    if ( is_wp_error( $terms ) ) { return false; }
    foreach ( $terms as $term_id ) { if ( elib_search_folder_contains( $term_id, $root_id ) ) { return true; } }
    return false;
}
/** Get UTF-8 span indices of an accent-insensitive match for a highlighted excerpt. */
function elib_search_match_span( $text, $needle ) {
    $chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
    $mapped = array(); $normalized = '';
    foreach ( $chars as $i => $char ) {
        $norm = elib_search_normalize_characters( $char );
        if ( $norm === '' ) { continue; }
        $nchars = preg_split( '//u', $norm, -1, PREG_SPLIT_NO_EMPTY );
        foreach ( $nchars as $c ) { $normalized .= $c; $mapped[] = $i; }
    }
    $query = elib_search_normalize( $needle );
    $pos = $query !== '' ? strpos( $normalized, $query ) : false;
    if ( $pos === false ) { return array( 0, 0, $chars ); }
    $before = substr( $normalized, 0, $pos );
    $offset = count( preg_split( '//u', $before, -1, PREG_SPLIT_NO_EMPTY ) );
    $length = count( preg_split( '//u', $query, -1, PREG_SPLIT_NO_EMPTY ) );
    $start = isset( $mapped[$offset] ) ? $mapped[$offset] : 0;
    $end = isset( $mapped[$offset + $length - 1] ) ? $mapped[$offset + $length - 1] + 1 : $start;
    // Include combining marks immediately following the last matched letter.
    while ( isset( $chars[$end] ) && preg_match( '/^[\p{Mn}\p{Me}]$/u', $chars[$end] ) ) { ++$end; }
    return array( $start, $end, $chars );
}
function elib_search_excerpt_html( $html, $needle, $limit = 185 ) {
    $plain = elib_search_plain( $html );
    if ( $plain === '' ) { return ''; }
    list( $start, $end, $chars ) = elib_search_match_span( $plain, $needle );
    $from = max( 0, $start - 58 );
    $to = min( count( $chars ), max( $end + 90, $from + $limit ) );
    $before = implode( '', array_slice( $chars, $from, $start - $from ) );
    $match = implode( '', array_slice( $chars, $start, $end - $start ) );
    $after = implode( '', array_slice( $chars, $end, $to - $end ) );
    return ( $from ? '…' : '' ) . esc_html( $before ) . ( $match ? '<mark>' . esc_html( $match ) . '</mark>' : '' ) . esc_html( $after ) . ( $to < count( $chars ) ? '…' : '' );
}
function elib_search_folder_path_html( $term_id ) {
    if ( ! $term_id ) { return ''; }
    $ids = array_reverse( elib_term_ancestor_ids( $term_id ) );
    $ids[] = $term_id;
    $out = array();
    foreach ( $ids as $id ) {
        $folder = get_term( $id, 'elib_folder' );
        if ( $folder instanceof WP_Term ) { $out[] = '<span dir="auto">' . esc_html( $folder->name ) . '</span>'; }
    }
    return implode( ' <span aria-hidden="true">›</span> ', $out );
}
function elib_search_results( $folder_id = 0, $article_id = 0 ) {
    $query = elib_search_query_text();
    if ( $query === '' ) { return ''; }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/navigation parameter; mutations have separate nonce and capability checks.
    $tag_id = isset( $_GET['elib_tag_filter'] ) && is_scalar( $_GET['elib_tag_filter'] ) ? absint( $_GET['elib_tag_filter'] ) : 0;
    $tag = $tag_id ? get_term( $tag_id, 'elib_tag' ) : null;
    if ( ! $tag instanceof WP_Term ) { $tag_id = 0; }
    if ( ! $tag_id && elib_search_normalize( $query ) === '' ) { return '<p class="elib-message">' . esc_html( elib_front_t( 'No matching results.', 'لم يُعثر على نتائج مطابقة.' ) ) . '</p>'; }
    $scope = $tag_id ? 'all' : elib_search_scope( $folder_id, $article_id );
    $root = $scope === 'folder' ? absint( $folder_id ) : 0;
    $output = '<section class="elib-search-output" aria-label="' . esc_attr( elib_front_t( 'Search results', 'نتائج البحث' ) ) . '"><h2>' . esc_html( elib_front_t( 'Search results', 'نتائج البحث' ) ) . '</h2><div class="elib-search-list">';
    $found = 0;
    if ( $scope !== 'article' && ! $tag_id ) {
        $folders = get_terms( array( 'taxonomy' => 'elib_folder', 'hide_empty' => false ) );
        if ( ! is_wp_error( $folders ) ) {
            foreach ( $folders as $folder ) {
                if ( $found >= 30 ) { break; }
                if ( ! elib_view_item_visible( array('type'=>'folder','id'=>$folder->term_id) ) || ! elib_search_folder_contains( $folder->term_id, $root ) ) { continue; }
                if ( ! elib_search_contains( $folder->name . ' ' . $folder->description, $query ) ) { continue; }
                $url = get_term_link( $folder );
                if ( is_wp_error( $url ) ) { continue; }
                $output .= '<article class="elib-search-result"><div class="elib-search-result-title"><span class="elib-result-kind">' . elib_folder_icon_html( $folder->term_id ) . ' ' . esc_html( elib_front_t( 'Folder', 'مجلد' ) ) . '</span><a dir="auto" href="' . esc_url( $url ) . '">' . esc_html( $folder->name ) . '</a></div>';
                $output .= '<div class="elib-result-path">' . elib_search_folder_path_html( $folder->term_id ) . '</div>';
                if ( $folder->description ) { $output .= '<p class="elib-result-excerpt" dir="auto">' . elib_search_excerpt_html( $folder->description, $query ) . '</p>'; }
                $output .= '</article>';
                ++$found;
            }
        }
    }
    if ( $scope === 'article' && ! $tag_id ) {
        $post = get_post( $article_id );
        $articles = $post && $post->post_type === 'elib_article' && $post->post_status === 'publish' ? array( $post ) : array();
    } else {
        $tax = elib_search_library_tax_query( $root );
        $args = array( 'post_type'=>'elib_article', 'post_status'=>'publish', 'has_password'=>false, 'posts_per_page'=>300, 'orderby'=>'date', 'order'=>'DESC', 'suppress_filters'=>false );
        if ( $tag_id ) {
            $tag_clause = array('taxonomy'=>'elib_tag','field'=>'term_id','terms'=>array($tag_id));
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Restrict tag results to the selected library using native WordPress taxonomy queries.
            $args['tax_query'] = $tax ? array('relation'=>'AND',$tax,$tag_clause) : array($tag_clause);
        } else {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Normalized multilingual tab content is indexed in post meta; query is bounded and matching must include Arabic diacritics/hamza variants.
            $args['meta_query'] = array( array('key'=>'_elib_search_index','value'=>elib_search_normalize($query),'compare'=>'LIKE') );
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Native taxonomy scope is required to restrict results to the selected folder/library.
            if ( $tax ) { $args['tax_query'] = $tax; }
        }
        $articles = get_posts( $args );
    }
    foreach ( $articles as $article ) {
        if ( $found >= 75 ) { break; }
        if ( ! $article instanceof WP_Post || $article->post_password !== '' || ! elib_view_item_visible( array('type'=>'article','id'=>$article->ID) ) || ( $root && ! elib_search_article_in_folder( $article->ID, $root ) ) ) { continue; }
        $tabs = elib_tabs( $article->ID );
        $matched = array();
        foreach ( $tabs as $i => $tab ) {
            if ( elib_search_contains( ( $tab['label'] ?? '' ) . ' ' . ( $tab['page_title'] ?? '' ) . ' ' . ( $tab['body'] ?? '' ) . ' ' . ( $tab['source'] ?? '' ), $query ) ) { $matched[$i] = $tab; }
        }
        $headline_match = elib_search_contains( $article->post_title . ' ' . get_post_meta( $article->ID, '_elib_summary', true ), $query );
        $names = wp_get_post_terms( $article->ID, 'elib_tag', array( 'fields' => 'names' ) );
        if ( ! is_wp_error( $names ) && elib_search_contains( implode( ' ', $names ), $query ) ) { $headline_match = true; }
        if ( ! $tag_id && ! $matched && ! $headline_match && ! elib_search_contains( $article->post_content, $query ) ) { continue; }
        $first_index = $matched ? (int) array_key_first( $matched ) : 0;
        $first = $tabs[$first_index] ?? array();
        $first_code = ( $first['kind'] ?? '' ) === 'translation' ? strtolower( (string) ( $first['lang'] ?? '' ) ) : '';
        $url = elib_article_public_url( $article, $first_code );
        if ( ! $first_code && $first_index ) { $url .= '#elib-panel-' . $article->ID . '-' . $first_index; }
        $title = ! empty( $first['page_title'] ) ? $first['page_title'] : $article->post_title;
        $summary = get_post_meta( $article->ID, '_elib_summary', true );
        $excerpt_body = $first['body'] ?? '';
        if ( ! elib_search_contains( $excerpt_body, $query ) ) { $excerpt_body = $summary ?: $excerpt_body; }
        if ( ! elib_search_contains( $excerpt_body, $query ) && $matched ) {
            $other = reset( $matched ); $excerpt_body = $other['body'] ?? $excerpt_body;
        }
        $output .= '<article class="elib-search-result"><div class="elib-search-result-title"><span class="elib-result-kind">' . esc_html( elib_front_t( 'Article', 'مقال' ) ) . '</span><a dir="auto" href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a></div>';
        $folder = elib_article_term_id( $article->ID );
        if ( $folder ) { $output .= '<div class="elib-result-path">' . elib_search_folder_path_html( $folder ) . '</div>'; }
        if ( $excerpt_body ) { $output .= '<p dir="auto" class="elib-result-excerpt">' . elib_search_excerpt_html( $excerpt_body, $query ) . '</p>'; }
        if ( count( $tabs ) > 1 && $matched ) {
            $output .= '<div class="elib-result-tabs">';
            foreach ( $matched as $i => $tab ) {
                $code = ( $tab['kind'] ?? '' ) === 'translation' ? strtolower( (string) ( $tab['lang'] ?? '' ) ) : '';
                $tab_url = elib_article_public_url( $article, $code );
                if ( ! $code ) { $tab_url .= '#elib-panel-' . $article->ID . '-' . $i; }
                $output .= '<a dir="auto" href="' . esc_url( $tab_url ) . '">' . esc_html( $tab['label'] ?? '' ) . '</a>';
            }
            $output .= '</div>';
        }
        $output .= '</article>';
        ++$found;
    }
    if ( ! $found ) { $output .= '<p class="elib-message">' . esc_html( elib_front_t( 'No matching results.', 'لم يُعثر على نتائج مطابقة.' ) ) . '</p>'; }
    return $output . '</div></section>';
}
add_filter( 'wp_robots', function( $robots ) {
    if ( elib_search_query_text() !== '' ) { $robots['noindex'] = true; }
    return $robots;
} );
