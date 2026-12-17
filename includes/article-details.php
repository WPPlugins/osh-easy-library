<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Cached per request, Unicode-aware estimate for each tab. No remote service. */
function elib_reading_minutes( $tab ) {
    static $cache = array();
    $body = (string) ( $tab['body'] ?? '' );
    $lang = strtolower( substr( (string) ( $tab['lang'] ?? '' ), 0, 2 ) );
    $key = md5( $lang . ':' . $body );
    if ( isset( $cache[$key] ) ) { return $cache[$key]; }
    $text = html_entity_decode( wp_strip_all_tags( preg_replace( '/<[^>]+>/', ' ', strip_shortcodes( $body ) ) ), ENT_QUOTES, 'UTF-8' );
    $count = preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\p{M}]*(?:[’\x27-][\p{L}\p{N}\p{M}]+)*/u', $text, $unused );
    if ( ! $lang && preg_match( '/\p{Arabic}/u', $text ) ) { $lang = 'ar'; }
    $rate = in_array( $lang, array( 'ar', 'ur' ), true ) ? 180 : 220;
    return $cache[$key] = $count ? max( 1, (int) ceil( $count / $rate ) ) : 0;
}
function elib_reading_label( $minutes ) {
    return sprintf( elib_front_t( '%d min read', 'مدة القراءة: %d د' ), $minutes );
}
function elib_article_tags_html( $id ) {
    $tags = get_the_terms( $id, 'elib_tag' );
    if ( ! $tags || is_wp_error( $tags ) ) { return ''; }
    $html = '<div class="elib-article-tags"><span>' . esc_html( elib_front_t( 'Tags', 'الوسوم' ) ) . ':</span>';
    foreach ( $tags as $tag ) {
        $page = elib_current_library_page_id();
        $base = $page && get_post_status( $page ) === 'publish' ? get_permalink( $page ) : get_permalink( $id );
        $url = add_query_arg( array( 'elib_q' => $tag->name, 'elib_scope' => 'all', 'elib_tag_filter' => $tag->term_id ), $base );
        $html .= '<a dir="auto" href="' . esc_url( $url ) . '">' . esc_html( $tag->name ) . '</a>';
    }
    return $html . '</div>';
}
add_action( 'set_object_terms', function( $id, $terms, $tt_ids, $taxonomy ) {
    if ( $taxonomy === 'elib_tag' ) { elib_search_index_article( $id ); }
}, 20, 4 );

/** Guard new article-editor image uploads; existing files are not changed. */
function elib_image_upload_limit( $file ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This core upload prefilter only restricts file sizes; the upload endpoint verifies permissions and nonce.
    $id = isset( $_REQUEST['post_id'] ) && is_scalar( $_REQUEST['post_id'] ) ? absint( $_REQUEST['post_id'] ) : 0;
    if ( ! $id || get_post_type( $id ) !== 'elib_article' || ! current_user_can( 'edit_post', $id ) ) { return $file; }
    if ( empty( $file['error'] ) && strpos( (string) ( $file['type'] ?? '' ), 'image/' ) === 0 && (int) ( $file['size'] ?? 0 ) > 5 * MB_IN_BYTES ) {
        $file['error'] = elib_t( 'Library images must be no larger than 5 MB. Compress the image and try again.', 'يجب ألا يتجاوز حجم صورة المكتبة 5 ميغابايت. اضغط الصورة وحاول مجددًا.' );
    }
    return $file;
}
add_filter( 'wp_handle_upload_prefilter', 'elib_image_upload_limit' );
