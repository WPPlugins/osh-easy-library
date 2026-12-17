<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( empty( $elib_block_render ) ) {
    get_header();
}
$elib_term = get_queried_object();
if ( $elib_term instanceof WP_Term ) {
    echo '<main class="elib elib-folder-page" dir="' . esc_attr( elib_display_dir() ) . '">';
    echo wp_kses( elib_search_form( $elib_term->term_id ), elib_interface_allowed_html() );
    if ( elib_search_query_text() !== '' ) {
        echo wp_kses( elib_search_results( $elib_term->term_id ), elib_interface_allowed_html() );
    } else {
        $elib_sidebar = elib_sidebar_tree( $elib_term->term_id );
        echo '<div class="elib-layout"><aside class="elib-aside"><details class="elib-mobile-tree"><summary>' . esc_html( elib_front_t( 'Browse folders', 'تصفح الأقسام' ) ) . '</summary><nav>' . wp_kses( $elib_sidebar, elib_interface_allowed_html() ) . '</nav></details><nav class="elib-desktop-tree" aria-label="' . esc_attr( elib_front_t( 'Library navigation', 'قائمة المكتبة' ) ) . '">' . wp_kses( $elib_sidebar, elib_interface_allowed_html() ) . '</nav></aside><div class="elib-main">' . wp_kses( elib_breadcrumbs( $elib_term->term_id ), elib_interface_allowed_html() ) . '<h1>' . esc_html( $elib_term->name ) . '</h1>';
        if ( $elib_term->description ) {
            echo '<p class="elib-folder-description">' . esc_html( $elib_term->description ) . '</p>';
        }
        $elib_items = array_values( array_filter( elib_order_items( $elib_term->term_id, 'all', true ), 'elib_view_item_visible' ) );
        if ( $elib_items ) {
            echo '<div class="elib-folder-items">';
            foreach ( $elib_items as $elib_item ) {
                if ( $elib_item['type'] === 'folder' ) {
                    echo wp_kses( elib_card( $elib_item['object'] ), elib_interface_allowed_html() );
                } else {
                    echo '<div class="elib-folder-item-article"><a href="' . esc_url( elib_article_public_url( $elib_item['object'] ) ) . '">📄 ' . esc_html( $elib_item['name'] ) . '</a></div>';
                }
            }
            echo '</div>';
        } else {
            echo '<p>' . esc_html( elib_front_t( 'This folder is empty.', 'هذا المجلد فارغ.' ) ) . '</p>';
        }
        echo '</div></div>';
    }
    echo wp_kses_post( elib_credit_html() ) . '</main>';
}
if ( empty( $elib_block_render ) ) {
    get_footer();
}