<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( empty( $elib_block_render ) ) { get_header(); }
$elib_article = get_queried_object();
if ( $elib_article instanceof WP_Post ) {
    // Core's block canvas can already be inside the singular loop.
    $elib_started_loop = ! in_the_loop() && have_posts();
    if ( $elib_started_loop ) { the_post(); }
    $elib_term_id = elib_article_term_id( $elib_article->ID );
    echo '<main class="elib elib-article-page" dir="' . esc_attr( elib_display_dir() ) . '">';
    echo wp_kses( elib_search_form( $elib_term_id, $elib_article->ID ), elib_interface_allowed_html() );
    if ( elib_search_query_text() !== '' && elib_search_scope( $elib_term_id, $elib_article->ID ) !== 'article' ) { echo wp_kses( elib_search_results( $elib_term_id, $elib_article->ID ), elib_interface_allowed_html() ) . '</main>'; } else {
        $elib_sidebar = elib_sidebar_tree( $elib_term_id, $elib_article->ID );
        echo '<div class="elib-layout"><aside class="elib-aside"><details class="elib-mobile-tree"><summary>' . esc_html( elib_front_t( 'Browse folders', 'تصفح الأقسام' ) ) . '</summary><nav>' . wp_kses( $elib_sidebar, elib_interface_allowed_html() ) . '</nav></details>';
        echo '<nav class="elib-desktop-tree" aria-label="' . esc_attr( elib_front_t( 'Library navigation', 'قائمة المكتبة' ) ) . '">' . wp_kses( $elib_sidebar, elib_interface_allowed_html() ) . '</nav></aside>';
        echo '<div class="elib-main">' . wp_kses( elib_breadcrumbs( $elib_term_id, get_the_title( $elib_article ) ), elib_interface_allowed_html() ) . wp_kses( elib_article_view( $elib_article ), elib_interface_allowed_html() ) . '</div></div>' . wp_kses_post( elib_credit_html() ) . '</main>';
    }
    // Preserve the classic loop-end hook when this template started the loop.
    if ( $elib_started_loop ) { have_posts(); }
}
if ( empty( $elib_block_render ) ) { get_footer(); }
