<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/** Allowed SVG elements for the library's fixed, inline interface icons. */
function elib_icon_allowed_html() {
    return array(
        'svg'    => array_fill_keys( array(
            'class',
            'viewbox',
            'width',
            'height',
            'fill',
            'stroke',
            'stroke-width',
            'stroke-linecap',
            'stroke-linejoin',
            'aria-hidden',
            'focusable'
        ), true ),
        'path'   => array(
            'd' => true,
        ),
        'rect'   => array_fill_keys( array(
            'x',
            'y',
            'width',
            'height',
            'rx'
        ), true ),
        'circle' => array_fill_keys( array('cx', 'cy', 'r'), true ),
    );
}

/** Escape generated interface fragments at output without removing their form controls or icons. */
function elib_interface_allowed_html() {
    $allowed = wp_kses_allowed_html( 'post' );
    $common = array_fill_keys( array(
        'class',
        'id',
        'dir',
        'lang',
        'title',
        'hidden',
        'role',
        'tabindex',
        'aria-label',
        'aria-hidden',
        'aria-live',
        'aria-expanded',
        'aria-controls',
        'aria-selected',
        'aria-labelledby',
        'aria-describedby'
    ), true );
    $controls = array(
        'form'     => array('method', 'action', 'data-current-article'),
        'input'    => array(
            'type',
            'name',
            'value',
            'placeholder',
            'checked',
            'required',
            'min',
            'max',
            'step',
            'size',
            'autocomplete',
            'spellcheck',
            'autocapitalize'
        ),
        'button'   => array(
            'type',
            'name',
            'value',
            'disabled',
            'data-url'
        ),
        'label'    => array('for'),
        'fieldset' => array('disabled'),
        'legend'   => array(),
        'select'   => array('name', 'disabled'),
        'option'   => array('value', 'selected', 'disabled'),
        'details'  => array('open', 'data-folder'),
        'summary'  => array(),
        'nav'      => array(),
        'article'  => array(),
        'section'  => array('data-reading-minutes', 'data-reading-label'),
        'span'     => array(
            'data-endpoint',
            'data-kind',
            'data-id',
            'data-library',
            'data-lang',
            'data-signature',
            'data-preview-tool'
        ),
        'mark'     => array(),
    );
    foreach ( $controls as $tag => $attributes ) {
        $allowed[$tag] = array_merge( $allowed[$tag] ?? array(), $common, array_fill_keys( $attributes, true ) );
    }
    return array_merge( $allowed, elib_icon_allowed_html() );
}

function elib_enqueue_front() {
    if ( is_singular( 'elib_article' ) || is_tax( 'elib_folder' ) || is_singular( 'page' ) && (elib_has_library_shortcode( get_post_field( 'post_content', get_queried_object_id() ) ) || elib_page_profile( get_queried_object_id() ) || absint( get_option( 'elib_library_page' ) ) === get_queried_object_id()) ) {
        elib_front_assets();
    }
}

add_action( 'wp_enqueue_scripts', 'elib_enqueue_front' );
function elib_front_assets() {
    static $loaded = false;
    if ( $loaded ) {
        return;
    }
    $loaded = true;
    wp_enqueue_style(
        'elib-front',
        ELIB_URL . 'assets/front.css',
        array(),
        ELIB_VERSION
    );
    if ( function_exists( 'elib_apply_appearance' ) ) {
        elib_apply_appearance();
    }
    wp_enqueue_script(
        'elib-front',
        ELIB_URL . 'assets/front.js',
        array(),
        ELIB_VERSION,
        true
    );
    wp_localize_script( 'elib-front', 'elibFront', array(
        'copied'           => elib_front_t( 'Copied', 'تم النسخ' ),
        'failed'           => elib_front_t( 'Unable to copy automatically', 'تعذر النسخ تلقائيًا' ),
        'previous'         => elib_front_t( 'Previous', 'السابق' ),
        'next'             => elib_front_t( 'Next', 'التالي' ),
        'clear'            => elib_front_t( 'Clear', 'مسح' ),
        'noMatches'        => elib_front_t( 'No matches in this article.', 'لا توجد مطابقات داخل هذا المقال.' ),
        'audioUnsupported' => elib_front_t( 'Listening is unavailable on this device.', 'الاستماع غير متاح على هذا الجهاز.' ),
        'audioUnavailable' => elib_front_t( 'Unable to play this text with an available voice.', 'تعذر قراءة النص بالصوت المتاح.' ),
        'audioPause'       => elib_front_t( 'Pause', 'إيقاف مؤقت' ),
        'audioResume'      => elib_front_t( 'Resume', 'استئناف' ),
        'audioPlay'        => elib_front_t( 'Listen', 'استماع' ),
        'audioNoArabic'    => elib_front_t( 'No Arabic voice is available on this device. Install an Arabic voice and try again.', 'لا يتوفر صوت عربي على هذا الجهاز. ثبّت صوتًا عربيًا من إعدادات الجهاز وأعد المحاولة.' ),
        'audioNoVoice'     => elib_front_t( 'No compatible voice is available for this language.', 'لا يتوفر صوت مناسب لهذه اللغة على هذا الجهاز.' ),
    ) );
}

function elib_terms(  $parent = 0  ) {
    $terms = get_terms( array(
        'taxonomy'   => 'elib_folder',
        'hide_empty' => false,
        'parent'     => (int) $parent,
        'orderby'    => 'name',
        'order'      => 'ASC',
    ) );
    if ( is_wp_error( $terms ) ) {
        return array();
    }
    // Ordered folders appear first; folders without a saved position follow alphabetically.
    usort( $terms, static function ( $a, $b ) {
        $x = (int) get_term_meta( $a->term_id, '_elib_order', true );
        $y = (int) get_term_meta( $b->term_id, '_elib_order', true );
        if ( $x && $y && $x !== $y ) {
            return $x <=> $y;
        }
        if ( $x && !$y ) {
            return -1;
        }
        if ( $y && !$x ) {
            return 1;
        }
        return strcasecmp( $a->name, $b->name );
    } );
    return $terms;
}

function elib_folder_icon(  $term_id  ) {
    $icon = get_term_meta( $term_id, '_elib_icon', true );
    return ( $icon ? $icon : '📁' );
}

function elib_folder_icon_html(  $term_id  ) {
    return '<span class="elib-icon-emoji" aria-hidden="true">' . esc_html( elib_folder_icon( $term_id ) ) . '</span>';
}

function elib_count(  $term_id  ) {
    $counts = elib_quality_folder_counts();
    return ( isset( $counts[(int) $term_id] ) ? $counts[(int) $term_id] : 0 );
}

function elib_home_url() {
    $page_id = elib_current_library_page_id();
    if ( !$page_id ) {
        $page_id = absint( get_option( 'elib_library_page', 0 ) );
    }
    if ( $page_id && get_post_status( $page_id ) === 'publish' ) {
        return get_permalink( $page_id );
    }
    return home_url( '/' );
}

function elib_term_ancestor_ids(  $term_id  ) {
    return array_map( 'intval', get_ancestors( $term_id, 'elib_folder', 'taxonomy' ) );
}

function elib_article_term_id(  $post_id  ) {
    $terms = get_the_terms( $post_id, 'elib_folder' );
    if ( empty( $terms ) || is_wp_error( $terms ) ) {
        return 0;
    }
    // Prefer the deepest assigned folder.
    usort( $terms, function ( $a, $b ) {
        return ( count( elib_term_ancestor_ids( $b->term_id ) ) - count( elib_term_ancestor_ids( $a->term_id ) ) ?: (int) $a->term_id <=> (int) $b->term_id );
    } );
    return $terms[0]->term_id;
}

function elib_tree(
    $parent = 0,
    $active_term = 0,
    $active_post = 0,
    $level = 0
) {
    if ( $level > 15 ) {
        return '';
    }
    $items = elib_order_items( $parent, 'all', true );
    $active_ancestors = elib_term_ancestor_ids( $active_term );
    $html = '<ul class="elib-tree-level">';
    foreach ( $items as $item ) {
        if ( !elib_view_item_visible( $item ) ) {
            continue;
        }
        if ( $item['type'] === 'article' ) {
            $article = $item['object'];
            $html .= '<li><a class="elib-tree-article ' . (( (int) $article->ID === (int) $active_post ? 'is-current' : '' )) . '" href="' . esc_url( elib_article_public_url( $article ) ) . '"><span aria-hidden="true">📄</span> <span dir="auto">' . esc_html( $article->post_title ) . '</span></a></li>';
            continue;
        }
        $term = $item['object'];
        $is_path = (int) $term->term_id === (int) $active_term || in_array( (int) $term->term_id, $active_ancestors, true );
        $html .= '<li><details class="elib-tree-folder" ' . (( $is_path ? 'open' : '' )) . '><summary><span class="elib-tree-chevron" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg></span><span class="elib-ico" aria-hidden="true">' . elib_folder_icon_html( $term->term_id ) . '</span><span class="elib-folder-label" dir="auto">' . esc_html( $term->name ) . '</span><span class="elib-count">' . esc_html( elib_count( $term->term_id ) ) . '</span></summary>';
        $html .= '<div class="elib-tree-children"><a class="elib-folder-open" href="' . esc_url( get_term_link( $term ) ) . '">' . esc_html( elib_front_t( 'Browse folder', 'استعراض القسم' ) ) . '</a>';
        $html .= elib_tree(
            $term->term_id,
            $active_term,
            $active_post,
            $level + 1
        );
        $html .= '</div></details></li>';
    }
    return $html . '</ul>';
}

function elib_folder_preview(  $term  ) {
    $output = '<ul class="elib-card-preview">';
    $items = elib_order_items( $term->term_id, 'all', true );
    foreach ( array_slice( array_values( array_filter( $items, 'elib_view_item_visible' ) ), 0, 5 ) as $item ) {
        if ( $item['type'] === 'folder' ) {
            $output .= '<li><a href="' . esc_url( get_term_link( $item['object'] ) ) . '">▸ ' . esc_html( $item['name'] ) . '</a> <small>' . esc_html( elib_count( $item['id'] ) ) . '</small></li>';
        } else {
            $output .= '<li><a href="' . esc_url( elib_article_public_url( $item['object'] ) ) . '">📄 ' . esc_html( $item['name'] ) . '</a></li>';
        }
    }
    return $output . '</ul>';
}

function elib_card(  $term  ) {
    $html = '<div class="elib-card"><div class="elib-card-top"><span class="elib-card-icon">' . elib_folder_icon_html( $term->term_id ) . '</span><h3><a href="' . esc_url( get_term_link( $term ) ) . '">' . esc_html( $term->name ) . '</a></h3><span class="elib-count">' . esc_html( elib_count( $term->term_id ) ) . '</span></div>';
    return $html . elib_folder_preview( $term ) . '</div>';
}

function elib_search_form(  $term_id = 0, $article_id = 0  ) {
    static $form_count = 0;
    $form_count++;
    $input_id = 'elib-search-input-' . $form_count;
    $value = elib_search_query_text();
    $scope = elib_search_scope( $term_id, $article_id );
    $page_id = get_queried_object_id();
    if ( is_singular( 'elib_article' ) ) {
        $action = elib_article_public_url( get_queried_object(), (string) get_query_var( 'elib_lang', '' ) );
    } elseif ( is_tax( 'elib_folder' ) ) {
        $action = get_term_link( get_queried_object() );
    } elseif ( is_page() && $page_id ) {
        $action = get_permalink( $page_id );
    } else {
        $action = elib_home_url();
    }
    $out = '<form class="elib-search" data-current-article="' . esc_attr( (int) $article_id ) . '" method="get" action="' . esc_url( $action ) . '"><div class="elib-search-line"><label class="screen-reader-text" for="' . esc_attr( $input_id ) . '">' . esc_html( elib_front_t( 'Search the library', 'ابحث في المكتبة' ) ) . '</label><input id="' . esc_attr( $input_id ) . '" type="search" name="elib_q" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( elib_front_t( 'Search the library...', 'ابحث في المكتبة...' ) ) . '"><button type="submit">' . esc_html( elib_front_t( 'Search', 'بحث' ) ) . '</button></div>';
    $options = array(
        'all' => elib_front_t( 'Entire library', 'كل المكتبة' ),
    );
    if ( $term_id ) {
        $options['folder'] = elib_front_t( 'Current folder and subfolders', 'المجلد الحالي وفروعه' );
    }
    if ( $article_id ) {
        $options['article'] = elib_front_t( 'Current article', 'المقال الحالي' );
    }
    $out .= '<fieldset class="elib-search-scopes"><legend class="screen-reader-text">' . esc_html( elib_front_t( 'Search within', 'نطاق البحث' ) ) . '</legend>';
    foreach ( $options as $key => $label ) {
        $out .= '<label><input type="radio" name="elib_scope" value="' . esc_attr( $key ) . '"' . checked( $scope, $key, false ) . '> ' . esc_html( $label ) . '</label>';
    }
    $out .= '</fieldset></form>';
    return $out;
}

/** Normalize a shortcode attribute copied from a rich-text editor. */
/** Root-level folder containing the selected article's deepest folder. */
function elib_top_folder(  $term_id  ) {
    $ancestors = elib_term_ancestor_ids( $term_id );
    return ( $ancestors ? (int) end( $ancestors ) : absint( $term_id ) );
}

function elib_sidebar_tree(  $term_id, $article_id = 0  ) {
    return elib_tree( 0, $term_id, $article_id );
}

function elib_library_shortcode(  $atts = array()  ) {
    elib_front_assets();
    return elib_render_library( null );
}

function elib_credit_html() {
    return ( get_option( 'elib_show_credit', 0 ) ? '<p class="elib-credit" dir="ltr">Powered by OSH Easy Library</p>' : '' );
}

function elib_render_library(  $root, $error = ''  ) {
    if ( !elib_advanced_views() ) {
        $root = null;
        $error = '';
    }
    $dir = elib_display_dir();
    $out = '<div class="elib elib-library" style="' . esc_attr( elib_appearance_declarations() ) . '" dir="' . esc_attr( $dir ) . '">' . elib_search_form( ( $root instanceof WP_Term ? $root->term_id : 0 ) );
    if ( $error === 'scope_mismatch' ) {
        return $out . '<p class="elib-message">' . esc_html( elib_front_t( 'The selected folder does not belong to this library.', 'المجلد المحدد لا ينتمي إلى هذه المكتبة.' ) ) . '</p></div>';
    }
    if ( $root === false ) {
        return $out . '<p class="elib-message">' . esc_html( elib_front_t( 'The selected folder could not be found.', 'تعذر العثور على المجلد المحدد.' ) ) . '</p></div>';
    }
    if ( elib_search_query_text() !== '' ) {
        return $out . elib_search_results( ( $root instanceof WP_Term ? $root->term_id : 0 ) ) . elib_credit_html() . '</div>';
    }
    $parent = 0;
    $out .= '<div class="elib-cards">';
    $items = array_values( array_filter( elib_order_items( $parent, 'all', true ), 'elib_view_item_visible' ) );
    if ( !$items ) {
        $out .= '<p class="elib-message">' . esc_html( elib_front_t( 'This library is empty.', 'هذه المكتبة فارغة.' ) ) . '</p>';
    }
    foreach ( $items as $item ) {
        if ( $item['type'] === 'folder' ) {
            $out .= elib_card( $item['object'] );
        } else {
            $out .= '<div class="elib-folder-item-article"><a href="' . esc_url( elib_article_public_url( $item['object'] ) ) . '">📄 <span dir="auto">' . esc_html( $item['name'] ) . '</span></a></div>';
        }
    }
    return $out . '</div>' . (( $root ? '</div></div>' : '' )) . elib_credit_html() . '</div>';
}

add_shortcode( 'osh_easy_library', 'elib_library_shortcode' );
function elib_has_library_shortcode(  $content  ) {
    return has_shortcode( $content, 'osh_easy_library' );
}

/** A selected library page displays the library automatically unless a shortcode is already present. */
add_filter( 'the_content', function ( $content ) {
    $page_id = get_queried_object_id();
    if ( is_admin() || !$page_id || !is_page( $page_id ) || post_password_required( $page_id ) || !elib_page_profile( $page_id ) && absint( get_option( 'elib_library_page', 0 ) ) !== $page_id || !is_main_query() || !in_the_loop() || get_the_ID() !== $page_id ) {
        return $content;
    }
    // At priority 20, WordPress may already have expanded shortcodes in $content.
    // Check the *stored* page source first, to avoid rendering a second library.
    $saved_content = (string) get_post_field( 'post_content', $page_id, 'raw' );
    if ( elib_has_library_shortcode( $saved_content ) || elib_has_library_shortcode( $content ) ) {
        return $content;
    }
    return $content . elib_library_shortcode();
}, 20 );
/** Render the same escaped library body in the native block-template canvas. */
function elib_render_public_view_block() {
    if ( is_singular( 'elib_article' ) ) {
        $elib_view_file = ELIB_PATH . 'templates/single.php';
    } elseif ( is_tax( 'elib_folder' ) ) {
        $elib_view_file = ELIB_PATH . 'templates/folder.php';
    } else {
        return '';
    }
    $elib_block_render = true;
    ob_start();
    include $elib_view_file;
    return ob_get_clean();
}

add_action( 'init', static function () {
    register_block_type( 'osh-easy-library/public-view', array(
        'api_version'     => 3,
        'render_callback' => 'elib_render_public_view_block',
        'supports'        => array(
            'inserter' => false,
            'html'     => false,
        ),
    ) );
} );
/** Prefer the active theme's usual part; use its first matching area if renamed. */
function elib_block_template_part_markup(  $area  ) {
    if ( !in_array( $area, array('header', 'footer'), true ) ) {
        return '';
    }
    $part = get_block_template( get_stylesheet() . '//' . $area, 'wp_template_part' );
    if ( !$part instanceof WP_Block_Template ) {
        $parts = get_block_templates( array(
            'area' => $area,
        ), 'wp_template_part' );
        $part = reset( $parts );
    }
    if ( !$part instanceof WP_Block_Template || empty( $part->slug ) ) {
        return '';
    }
    return '<!-- wp:template-part ' . wp_json_encode( array(
        'slug'    => $part->slug,
        'area'    => $area,
        'tagName' => $area,
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ' /-->';
}

/** Use a request-local block template, including on WordPress 6.4–6.6. */
function elib_locate_public_block_template(  $type  ) {
    $slug = 'osh-easy-library-public-view';
    $view = new WP_Block_Template();
    $view->id = get_stylesheet() . '//' . $slug;
    $view->theme = get_stylesheet();
    $view->slug = $slug;
    $view->type = 'wp_template';
    $view->source = 'plugin';
    $view->status = 'publish';
    $view->title = 'OSH Easy Library';
    $view->has_theme_file = false;
    $view->is_custom = true;
    $view->content = elib_block_template_part_markup( 'header' ) . "\n" . '<!-- wp:osh-easy-library/public-view /-->' . "\n" . elib_block_template_part_markup( 'footer' );
    $provide = static function ( $templates, $query, $template_type ) use($view, $slug) {
        if ( 'wp_template' === $template_type && array($slug) === ($query['slug__in'] ?? array()) ) {
            return array($view);
        }
        return $templates;
    };
    add_filter(
        'pre_get_block_templates',
        $provide,
        100,
        3
    );
    try {
        // Core sets up the document canvas, head, body, footer and block assets.
        $located = locate_block_template( '', $type, array($slug . '.php') );
    } finally {
        remove_filter( 'pre_get_block_templates', $provide, 100 );
    }
    if ( $located ) {
        // The layout is generated by the plugin, not an editable theme template.
        add_action( 'admin_bar_menu', 'elib_public_block_edit_site_link', 100 );
    }
    return $located;
}

/** Keep the Site Editor accessible without linking to a virtual template ID. */
function elib_public_block_edit_site_link(  $admin_bar  ) {
    if ( $admin_bar->get_node( 'site-editor' ) ) {
        $admin_bar->add_node( array(
            'id'   => 'site-editor',
            'href' => admin_url( 'site-editor.php' ),
        ) );
    }
}

function elib_override_templates(  $template  ) {
    if ( is_singular( 'elib_article' ) ) {
        $type = 'single';
        $classic = ELIB_PATH . 'templates/single.php';
    } elseif ( is_tax( 'elib_folder' ) ) {
        $type = 'taxonomy';
        $classic = ELIB_PATH . 'templates/folder.php';
    } else {
        return $template;
    }
    if ( wp_is_block_theme() ) {
        $block_template = elib_locate_public_block_template( $type );
        // Do not invoke the classic header/footer in a block theme.
        return ( $block_template ? $block_template : $template );
    }
    return $classic;
}

add_filter( 'template_include', 'elib_override_templates', 90 );
function elib_breadcrumbs(  $term_id, $article_title = ''  ) {
    $crumbs = '<nav class="elib-breadcrumbs" aria-label="' . esc_attr( elib_front_t( 'Breadcrumbs', 'مسار التنقل' ) ) . '"><a href="' . esc_url( elib_home_url() ) . '">' . esc_html( elib_front_t( 'Library', 'المكتبة' ) ) . '</a>';
    if ( $term_id ) {
        $ancestors = array_reverse( elib_term_ancestor_ids( $term_id ) );
        $ancestors[] = $term_id;
        foreach ( $ancestors as $id ) {
            $term = get_term( $id, 'elib_folder' );
            if ( $term && !is_wp_error( $term ) ) {
                $crumbs .= ' <span aria-hidden="true">›</span> <a href="' . esc_url( get_term_link( $term ) ) . '">' . esc_html( $term->name ) . '</a>';
            }
        }
    }
    if ( $article_title ) {
        $crumbs .= ' <span aria-hidden="true">›</span> <span>' . esc_html( $article_title ) . '</span>';
    }
    return $crumbs . '</nav>';
}

/** Language variants are separate public URLs, despite sharing one editor screen. */
function elib_translation_map(  $article  ) {
    $id = ( is_object( $article ) ? $article->ID : absint( $article ) );
    $map = array();
    foreach ( elib_tabs( $id ) as $index => $tab ) {
        $code = ( isset( $tab['lang'] ) ? strtolower( $tab['lang'] ) : '' );
        $body = trim( wp_strip_all_tags( strip_shortcodes( (string) (( isset( $tab['body'] ) ? $tab['body'] : '' )) ) ) );
        // Empty tabs do not have valid public language versions. Preserve stored content.
        if ( isset( $tab['kind'] ) && $tab['kind'] === 'translation' && $body !== '' && preg_match( '/^[a-z]{2,3}(?:-[a-z]{2,4})?$/', $code ) && !isset( $map[$code] ) ) {
            $map[$code] = $index;
        }
    }
    return $map;
}

function elib_article_public_url(  $article, $lang = ''  ) {
    $url = get_permalink( $article );
    $map = elib_translation_map( $article );
    if ( !$map ) {
        return $url;
    }
    if ( !$lang ) {
        $tabs = elib_tabs( ( is_object( $article ) ? $article->ID : absint( $article ) ) );
        if ( !isset( $tabs[0]['kind'] ) || $tabs[0]['kind'] !== 'translation' ) {
            return $url;
        }
        $lang = (string) array_key_first( $map );
    }
    if ( !isset( $map[$lang] ) ) {
        $lang = (string) array_key_first( $map );
    }
    if ( !get_option( 'permalink_structure' ) ) {
        return add_query_arg( 'elib_lang', $lang, $url );
    }
    return trailingslashit( $url ) . 'lang/' . rawurlencode( $lang ) . '/';
}

function elib_active_article_lang(  $article  ) {
    $map = elib_translation_map( $article );
    $given = strtolower( (string) get_query_var( 'elib_lang', '' ) );
    if ( $given && isset( $map[$given] ) ) {
        return $given;
    }
    $tabs = elib_tabs( ( is_object( $article ) ? $article->ID : absint( $article ) ) );
    return ( $map && isset( $tabs[0]['kind'] ) && $tabs[0]['kind'] === 'translation' ? (string) array_key_first( $map ) : '' );
}

function elib_current_translation_tab(  $article  ) {
    $map = elib_translation_map( $article );
    $lang = elib_active_article_lang( $article );
    $tabs = elib_tabs( $article->ID );
    return ( isset( $map[$lang], $tabs[$map[$lang]] ) ? $tabs[$map[$lang]] : null );
}

/** Compact, consistent button icons: no external icon font required. */
function elib_action_icon(  $name  ) {
    $common = '<svg class="elib-action-icon" viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">';
    if ( $name === 'copy' ) {
        return $common . '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>';
    }
    if ( $name === 'clock' ) {
        return $common . '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
    }
    if ( $name === 'listen' ) {
        return $common . '<path d="M3 14v-2a9 9 0 0 1 18 0v2M3 14a2 2 0 0 1 2-2h2v7H5a2 2 0 0 1-2-2zm18 0a2 2 0 0 0-2-2h-2v7h2a2 2 0 0 0 2-2z"/></svg>';
    }
    return $common . '<path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v7H6zM18 12h.01"/></svg>';
}

function elib_tab_direction(  $tab  ) {
    $code = ( isset( $tab['lang'] ) ? strtolower( (string) $tab['lang'] ) : '' );
    if ( preg_match( '/^(ar|fa|ur|he|ps|sd|ug)(-|$)/', $code ) ) {
        return 'rtl';
    }
    if ( preg_match( '/^[a-z]{2,3}(-[a-z]{2,4})?$/', $code ) ) {
        return 'ltr';
    }
    $plain = trim( wp_strip_all_tags( strip_shortcodes( ( isset( $tab['body'] ) ? $tab['body'] : '' ) ) ) );
    if ( preg_match( '/^[^\\p{L}]*[\\p{Arabic}\\p{Hebrew}]/u', $plain ) ) {
        return 'rtl';
    }
    return 'auto';
}

function elib_article_view(  $article  ) {
    if ( post_password_required( $article ) ) {
        return '<article class="elib-article"><h1>' . esc_html( get_the_title( $article ) ) . '</h1>' . get_the_password_form( $article ) . '</article>';
    }
    $tabs = elib_tabs( $article->ID );
    $map = elib_translation_map( $article );
    $lang = elib_active_article_lang( $article );
    $selected = ( $lang !== '' && isset( $map[$lang] ) ? $map[$lang] : 0 );
    $n = count( $tabs );
    $post_url = ( $lang ? elib_article_public_url( $article, $lang ) : get_permalink( $article ) );
    $title = ( $selected !== null && !empty( $tabs[$selected]['page_title'] ) ? $tabs[$selected]['page_title'] : get_the_title( $article ) );
    $html = '<article class="elib-article"><h1 dir="auto">' . esc_html( $title ) . '</h1>';
    $summary = trim( (string) get_post_meta( $article->ID, '_elib_summary', true ) );
    if ( $summary !== '' ) {
        $html .= '<p class="elib-article-summary" dir="auto">' . nl2br( esc_html( $summary ) ) . '</p>';
    }
    if ( elib_tool_enabled( 'featured' ) && has_post_thumbnail( $article ) ) {
        $html .= '<figure class="elib-featured">' . get_the_post_thumbnail( $article, 'large', array(
            'loading' => 'lazy',
        ) ) . '</figure>';
    }
    $html .= '<div class="elib-article-actions"><div class="elib-tools">';
    if ( elib_tool_enabled( 'copy' ) ) {
        $label = esc_attr( elib_front_t( 'Copy', 'نسخ' ) );
        $html .= '<button type="button" class="elib-copy elib-icon-only" title="' . $label . '" aria-label="' . $label . '" data-url="' . esc_url( $post_url ) . '">' . elib_action_icon( 'copy' ) . '</button><span class="elib-copy-feedback" role="status" aria-live="polite"></span>';
    }
    if ( elib_tool_enabled( 'print' ) ) {
        $label = esc_attr( elib_front_t( 'Print', 'طباعة' ) );
        $html .= '<button type="button" class="elib-print elib-icon-only" title="' . $label . '" aria-label="' . $label . '">' . elib_action_icon( 'print' ) . '</button>';
    }
    if ( elib_tool_enabled( 'reading_time' ) ) {
        $minutes = elib_reading_minutes( $tabs[$selected] ?? array() );
        $html .= '<span class="elib-reading-time"' . (( $minutes ? '' : ' hidden' )) . '>' . elib_action_icon( 'clock' ) . '<span class="elib-reading-value">' . esc_html( elib_reading_label( $minutes ) ) . '</span></span>';
    }
    $html .= '</div>';
    $html .= '</div>';
    if ( $n > 1 ) {
        $html .= '<div class="elib-tabs" role="tablist" aria-label="' . esc_attr( elib_front_t( 'Article tabs', 'تبويبات المقال' ) ) . '">';
        foreach ( $tabs as $i => $tab ) {
            $label = ( isset( $tab['label'] ) ? $tab['label'] : '' );
            $code = strtolower( ( isset( $tab['lang'] ) ? $tab['lang'] : '' ) );
            if ( ($tab['kind'] ?? '') === 'translation' && (!isset( $map[$code] ) || (int) $map[$code] !== (int) $i) ) {
                continue;
            }
            if ( isset( $tab['kind'] ) && $tab['kind'] === 'translation' && isset( $map[$code] ) && (int) $map[$code] === (int) $i ) {
                $html .= '<a class="elib-translation-link ' . (( $i === $selected ? 'is-active' : '' )) . '" href="' . esc_url( elib_article_public_url( $article, $code ) ) . '" hreflang="' . esc_attr( $code ) . '" lang="' . esc_attr( $code ) . '">' . esc_html( $label ) . '</a>';
            } else {
                $html .= '<button type="button" role="tab" id="elib-tab-' . esc_attr( $article->ID ) . '-' . esc_attr( $i ) . '" aria-controls="elib-panel-' . esc_attr( $article->ID ) . '-' . esc_attr( $i ) . '" aria-selected="' . (( $i === $selected ? 'true' : 'false' )) . '" tabindex="' . (( $i === $selected ? '0' : '-1' )) . '">' . esc_html( $label ) . '</button>';
            }
        }
        $html .= '</div>';
    }
    foreach ( $tabs as $i => $tab ) {
        $code = ( isset( $tab['lang'] ) ? strtolower( $tab['lang'] ) : '' );
        $is_translation = isset( $tab['kind'] ) && $tab['kind'] === 'translation';
        if ( $is_translation && (!isset( $map[$code] ) || (int) $map[$code] !== (int) $i) ) {
            continue;
        }
        // Only one translated body is exposed per URL. General tabs are toggled client-side.
        if ( $is_translation && $i !== $selected ) {
            continue;
        }
        $direction = elib_tab_direction( $tab );
        $hidden = ( $i !== $selected ? ' hidden' : '' );
        $html .= '<section class="elib-tab-content" role="tabpanel" id="elib-panel-' . esc_attr( $article->ID ) . '-' . esc_attr( $i ) . '"' . $hidden . ' dir="' . esc_attr( $direction ) . '" lang="' . esc_attr( $code ) . '" data-reading-minutes="' . esc_attr( elib_reading_minutes( $tab ) ) . '" data-reading-label="' . esc_attr( elib_reading_label( elib_reading_minutes( $tab ) ) ) . '"><div class="elib-copy-source">' . wpautop( do_shortcode( $tab['body'] ) ) . '</div>';
        if ( trim( (string) ($tab['source'] ?? '') ) !== '' ) {
            $html .= '<p class="elib-tab-source" dir="auto">' . esc_html( elib_front_t( 'Author / Source', 'اسم الكاتب / المصدر' ) ) . ': ' . esc_html( $tab['source'] ) . '</p>';
        }
        $html .= '</section>';
    }
    if ( elib_tool_enabled( 'tags' ) ) {
        $html .= elib_article_tags_html( $article->ID );
    }
    return $html . '</article>';
}

/** Redirect a renamed article slug (including language URLs) to its latest URL. */
add_action( 'template_redirect', function () {
    if ( !is_404() || empty( $_SERVER['REQUEST_URI'] ) || !is_string( $_SERVER['REQUEST_URI'] ) ) {
        return;
    }
    $path = wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
    $site_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
    if ( !is_string( $path ) ) {
        return;
    }
    $relative = ltrim( substr( rawurldecode( $path ), strlen( (string) $site_path ) ), '/' );
    if ( !preg_match( '~^' . preg_quote( elib_article_base(), '~' ) . '/([^/]+)(?:/lang/([a-z]{2,3}(?:-[a-z]{2,4})?))?/?$~i', $relative, $matches ) ) {
        return;
    }
    global $wpdb;
    $old_slug = sanitize_title( $matches[1] );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
    $id = $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key='_elib_old_slug' AND m.meta_value=%s AND p.post_type='elib_article' AND p.post_status='publish' ORDER BY p.ID DESC LIMIT 1", $old_slug ) );
    if ( !$id ) {
        return;
    }
    $article = get_post( $id );
    $lang = ( !empty( $matches[2] ) ? strtolower( $matches[2] ) : '' );
    $map = elib_translation_map( $article );
    if ( $lang && !isset( $map[$lang] ) ) {
        return;
    }
    wp_safe_redirect( elib_article_public_url( $article, $lang ), 301 );
    exit;
}, 1 );
/** Register a language query variable and prevent WordPress redirecting a variant to the base post. */
add_filter( 'query_vars', function ( $vars ) {
    $vars[] = 'elib_lang';
    $vars[] = 'elib_old_base';
    return $vars;
} );
add_filter( 'redirect_canonical', function ( $redirect ) {
    if ( is_singular( 'elib_article' ) && get_query_var( 'elib_lang' ) ) {
        return false;
    }
    return $redirect;
} );
add_action( 'template_redirect', function () {
    if ( !is_singular( 'elib_article' ) ) {
        return;
    }
    $article = get_queried_object();
    if ( !$article instanceof WP_Post ) {
        return;
    }
    $map = elib_translation_map( $article );
    $requested = strtolower( (string) get_query_var( 'elib_lang', '' ) );
    if ( get_query_var( 'elib_old_base' ) ) {
        wp_safe_redirect( ( $requested && isset( $map[$requested] ) ? elib_article_public_url( $article, $requested ) : elib_article_public_url( $article ) ), 301 );
        exit;
    }
    if ( $requested && !isset( $map[$requested] ) ) {
        $GLOBALS['wp_query']->set_404();
        status_header( 404 );
        nocache_headers();
        return;
    }
    $tabs = elib_tabs( $article->ID );
    // When the first tab is a language variant, the base permalink is only an alias.
    if ( !$requested && $map && isset( $tabs[0]['kind'] ) && $tabs[0]['kind'] === 'translation' ) {
        wp_safe_redirect( elib_article_public_url( $article ), 301 );
        exit;
    }
}, 2 );
function elib_translation_seo_context() {
    if ( !is_singular( 'elib_article' ) || is_404() ) {
        return null;
    }
    $post = get_queried_object();
    if ( !$post instanceof WP_Post || $post->post_password !== '' ) {
        return null;
    }
    $language = strtolower( (string) get_query_var( 'elib_lang', '' ) );
    $map = elib_translation_map( $post );
    if ( !$language || !isset( $map[$language] ) ) {
        return null;
    }
    $tabs = elib_tabs( $post->ID );
    return array(
        'post' => $post,
        'lang' => $language,
        'tab'  => $tabs[$map[$language]],
        'url'  => elib_article_public_url( $post, $language ),
    );
}

function elib_variant_seo_title(  $existing  ) {
    $ctx = elib_translation_seo_context();
    return ( $ctx && !empty( $ctx['tab']['page_title'] ) ? $ctx['tab']['page_title'] : $existing );
}

add_filter( 'rank_math/frontend/title', 'elib_variant_seo_title' );
add_filter( 'pre_get_document_title', 'elib_variant_seo_title' );
add_filter( 'rank_math/frontend/canonical', function ( $canonical ) {
    $ctx = elib_translation_seo_context();
    return ( $ctx ? $ctx['url'] : $canonical );
} );
add_filter( 'rank_math/frontend/description', function ( $description ) {
    $ctx = elib_translation_seo_context();
    if ( !$ctx ) {
        return $description;
    }
    $custom = trim( (string) ($ctx['tab']['meta_description'] ?? '') );
    if ( $custom !== '' ) {
        return $custom;
    }
    $plain = trim( preg_replace( '/\\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( $ctx['tab']['body'] ) ) ) );
    return ( $plain ? wp_html_excerpt( $plain, 155, '…' ) : $description );
} );
add_action( 'wp', function () {
    if ( elib_translation_seo_context() ) {
        remove_action( 'wp_head', 'rel_canonical' );
    }
} );
add_action( 'wp_head', function () {
    $ctx = elib_translation_seo_context();
    if ( !$ctx ) {
        return;
    }
    // Rank Math prints its canonical through the filter above. Core is suppressed.
    if ( !defined( 'RANK_MATH_VERSION' ) ) {
        echo '<link rel="canonical" href="' . esc_url( $ctx['url'] ) . '" />' . "\n";
    }
    $map = elib_translation_map( $ctx['post'] );
    if ( count( $map ) < 2 ) {
        return;
    }
    foreach ( $map as $lang => $index ) {
        echo '<link rel="alternate" hreflang="' . esc_attr( $lang ) . '" href="' . esc_url( elib_article_public_url( $ctx['post'], $lang ) ) . '" />' . "\n";
    }
}, 7 );
add_filter( 'language_attributes', function ( $attributes ) {
    $ctx = elib_translation_seo_context();
    if ( !$ctx ) {
        return $attributes;
    }
    if ( preg_match( '/\\blang=["\'][^"\']*["\']/', $attributes ) ) {
        return preg_replace(
            '/\\blang=["\'][^"\']*["\']/',
            'lang="' . esc_attr( $ctx['lang'] ) . '"',
            $attributes,
            1
        );
    }
    return $attributes . ' lang="' . esc_attr( $ctx['lang'] ) . '"';
}, 11 );