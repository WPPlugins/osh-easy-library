<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/** Order within one parent only. Folder and article positions share one sequence. */
function elib_order_menu() {
    $GLOBALS['elib_order_hook'] = add_submenu_page(
        'edit.php?post_type=elib_article',
        elib_t( 'Arrange library', 'ترتيب المكتبة' ),
        elib_t( 'Arrange library', 'ترتيب المكتبة' ),
        'edit_others_posts',
        'elib-order',
        'elib_order_page'
    );
}

add_action( 'admin_menu', 'elib_order_menu' );
function elib_direct_articles(  $term_id, $public = false  ) {
    $args = array(
        'post_type'   => 'elib_article',
        'post_status' => ( $public ? array('publish') : array(
            'publish',
            'draft',
            'pending',
            'private',
            'future'
        ) ),
        'numberposts' => -1,
        'orderby'     => array(
            'menu_order' => 'ASC',
            'title'      => 'ASC',
        ),
    );
    if ( $term_id ) {
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Native taxonomy relationship is required for direct children of the selected level.
        $args['tax_query'] = array(array(
            'taxonomy'         => 'elib_folder',
            'terms'            => array($term_id),
            'include_children' => false,
        ));
    } else {
        // Articles without a folder belong to the top level.
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Native NOT EXISTS taxonomy condition is required for unfiled articles.
        $args['tax_query'] = array(array(
            'taxonomy' => 'elib_folder',
            'operator' => 'NOT EXISTS',
        ));
    }
    return get_posts( $args );
}

/** Each item: type (folder/article), id, key, position, name and object. */
function elib_order_items(  $parent = 0, $scope = 'all', $public = false  ) {
    $out = array();
    if ( $scope !== 'articles' ) {
        foreach ( elib_terms( $parent ) as $term ) {
            $out[] = array(
                'type'     => 'folder',
                'id'       => (int) $term->term_id,
                'key'      => 'f-' . $term->term_id,
                'position' => (int) get_term_meta( $term->term_id, '_elib_order', true ),
                'name'     => $term->name,
                'object'   => $term,
            );
        }
    }
    if ( $scope !== 'folders' ) {
        foreach ( elib_direct_articles( $parent, $public ) as $post ) {
            $out[] = array(
                'type'     => 'article',
                'id'       => (int) $post->ID,
                'key'      => 'a-' . $post->ID,
                'position' => (int) $post->menu_order,
                'name'     => $post->post_title,
                'object'   => $post,
            );
        }
    }
    usort( $out, static function ( $a, $b ) {
        if ( $a['position'] > 0 && $b['position'] > 0 && $a['position'] !== $b['position'] ) {
            return $a['position'] <=> $b['position'];
        }
        if ( $a['position'] > 0 && $b['position'] < 1 ) {
            return -1;
        }
        if ( $b['position'] > 0 && $a['position'] < 1 ) {
            return 1;
        }
        if ( $a['type'] !== $b['type'] ) {
            return ( $a['type'] === 'folder' ? -1 : 1 );
        }
        return strcasecmp( $a['name'], $b['name'] );
    } );
    return $out;
}

function elib_order_folder_options(  $selected  ) {
    $terms = get_terms( array(
        'taxonomy'   => 'elib_folder',
        'hide_empty' => false,
    ) );
    if ( is_wp_error( $terms ) ) {
        return '';
    }
    usort( $terms, static function ( $a, $b ) {
        return strcasecmp( $a->name, $b->name );
    } );
    $out = '';
    foreach ( $terms as $term ) {
        $path = array();
        foreach ( array_reverse( elib_term_ancestor_ids( $term->term_id ) ) as $ancestor ) {
            $ancestor_term = get_term( $ancestor, 'elib_folder' );
            if ( $ancestor_term && !is_wp_error( $ancestor_term ) ) {
                $path[] = $ancestor_term->name;
            }
        }
        $path[] = $term->name;
        $out .= '<option value="' . esc_attr( $term->term_id ) . '" ' . selected( $selected, $term->term_id, false ) . '>' . esc_html( implode( ' / ', $path ) ) . '</option>';
    }
    return $out;
}

/** Browsable, non-navigating preview of the public tree. */
function elib_order_preview(  $parent = 0, $level = 0  ) {
    if ( $level > 16 ) {
        return '';
    }
    $items = elib_order_items( $parent, 'all', true );
    if ( !$items ) {
        return ( $level ? '' : '<p>' . esc_html( elib_t( 'No published items yet.', 'لا توجد عناصر منشورة بعد.' ) ) . '</p>' );
    }
    $html = '<ul class="elib-preview-list">';
    foreach ( $items as $item ) {
        if ( $item['type'] === 'folder' ) {
            $children = elib_order_items( $item['id'], 'all', true );
            $html .= '<li><details class="elib-preview-folder" data-folder="' . esc_attr( $item['id'] ) . '"><summary><span class="elib-preview-arrow" aria-hidden="true">▸</span><span aria-hidden="true">' . elib_folder_icon_html( $item['id'] ) . '</span><span class="elib-preview-label">' . esc_html( $item['name'] ) . '</span><span class="elib-preview-count">' . esc_html( elib_count( $item['id'] ) ) . '</span></summary>';
            if ( $children ) {
                $html .= elib_order_preview( $item['id'], $level + 1 );
            }
            $html .= '</details></li>';
        } else {
            $html .= '<li class="elib-preview-article"><span aria-hidden="true">📄</span><span>' . esc_html( $item['name'] ) . '</span></li>';
        }
    }
    return $html . '</ul>';
}

function elib_order_page() {
    if ( !current_user_can( 'edit_others_posts' ) ) {
        wp_die( esc_html( elib_t( 'You do not have permission to access this page.', 'ليس لديك صلاحية الوصول إلى هذه الصفحة.' ) ) );
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/navigation parameter; mutations have separate nonce and capability checks.
    $scope = ( isset( $_GET['scope'] ) && is_string( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : 'all' );
    if ( !in_array( $scope, array('all', 'folders', 'articles'), true ) ) {
        $scope = 'all';
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/navigation parameter; mutations have separate nonce and capability checks.
    $parent = ( isset( $_GET['parent'] ) && is_scalar( $_GET['parent'] ) ? absint( $_GET['parent'] ) : 0 );
    if ( $parent && !term_exists( $parent, 'elib_folder' ) ) {
        $parent = 0;
    }
    $can_folders = current_user_can( 'manage_categories' );
    // Editors who cannot arrange folders may still arrange articles.
    if ( !$can_folders && $scope !== 'articles' ) {
        $scope = 'articles';
    }
    $list = elib_order_items( $parent, $scope );
    // Do not display private/draft titles from articles the current user cannot edit.
    $blocked = false;
    foreach ( $list as $item ) {
        if ( $item['type'] === 'article' && !current_user_can( 'edit_post', $item['id'] ) ) {
            $blocked = true;
            break;
        }
    }
    if ( $blocked ) {
        $list = array();
    }
    $dir = ( elib_admin_lang() === 'ar' ? 'rtl' : 'ltr' );
    echo '<div class="wrap elib-order-wrap" dir="' . esc_attr( $dir ) . '"><h1>' . esc_html( elib_t( 'Arrange library', 'ترتيب المكتبة' ) ) . '</h1>';
    echo '<p class="description">' . esc_html( elib_t( 'Use arrows to arrange items within a level. Drag-and-drop is available in Pro.', 'استخدم الأسهم لترتيب العناصر داخل المستوى. السحب والإفلات متاح في Pro.' ) ) . '</p>';
    echo '<form method="get" class="elib-order-filter">';
    echo '<input type="hidden" name="post_type" value="elib_article"><input type="hidden" name="page" value="elib-order">';
    echo '<label>' . esc_html( elib_t( 'Type', 'النوع' ) ) . ' <select name="scope">';
    if ( $can_folders ) {
        echo '<option value="all" ' . selected( $scope, 'all', false ) . '>' . esc_html( elib_t( 'All', 'الكل' ) ) . '</option><option value="folders" ' . selected( $scope, 'folders', false ) . '>' . esc_html( elib_t( 'Folders', 'المجلدات' ) ) . '</option>';
    }
    echo '<option value="articles" ' . selected( $scope, 'articles', false ) . '>' . esc_html( elib_t( 'Articles', 'المقالات' ) ) . '</option></select></label> ';
    echo '<label>' . esc_html( elib_t( 'Level', 'المستوى' ) ) . ' <select name="parent"><option value="0">' . esc_html( elib_t( 'Top level', 'المستوى الرئيسي' ) ) . '</option>' . wp_kses( elib_order_folder_options( $parent ), array(
        'option' => array(
            'value'    => true,
            'selected' => true,
        ),
    ) ) . '</select></label>';
    echo '<noscript><button type="submit" class="button">' . esc_html( elib_t( 'Show items', 'عرض العناصر' ) ) . '</button></noscript></form>';
    if ( $blocked ) {
        echo '<p class="elib-order-empty">' . esc_html( elib_t( 'You cannot arrange this level because it contains articles you cannot edit.', 'لا يمكنك ترتيب هذا المستوى لأنه يتضمن مقالات لا تملك صلاحية تعديلها.' ) ) . '</p>';
    } elseif ( !$list ) {
        echo '<p class="elib-order-empty">' . esc_html( elib_t( 'No items at this level.', 'لا توجد عناصر في هذا المستوى.' ) ) . '</p>';
    } else {
        echo '<ol class="elib-order-list" data-scope="' . esc_attr( $scope ) . '" data-parent="' . esc_attr( $parent ) . '">';
        foreach ( $list as $item ) {
            $id = $item['id'];
            $type = $item['type'];
            $icon = ( $type === 'folder' ? elib_folder_icon_html( $id ) : '<span aria-hidden="true">📄</span>' );
            $edit_link = ( $type === 'folder' ? get_edit_term_link( $id, 'elib_folder', 'elib_article' ) : get_edit_post_link( $id ) );
            echo '<li class="elib-order-item" data-id="' . esc_attr( $item['key'] ) . '">';
            echo '<span class="elib-order-icon">' . wp_kses( $icon, array(
                'span' => array(
                    'class'       => true,
                    'aria-hidden' => true,
                ),
            ) ) . '</span><span class="elib-order-name">' . esc_html( $item['name'] ) . '</span>';
            if ( $scope === 'all' ) {
                echo '<span class="elib-order-kind">' . esc_html( ( $type === 'folder' ? elib_t( 'Folder', 'مجلد' ) : elib_t( 'Article', 'مقال' ) ) ) . '</span>';
            }
            echo '<button type="button" class="elib-move-up button" aria-label="' . esc_attr( elib_t( 'Move up', 'تحريك للأعلى' ) ) . '" title="' . esc_attr( elib_t( 'Move up', 'تحريك للأعلى' ) ) . '">↑</button>';
            echo '<button type="button" class="elib-move-down button" aria-label="' . esc_attr( elib_t( 'Move down', 'تحريك للأسفل' ) ) . '" title="' . esc_attr( elib_t( 'Move down', 'تحريك للأسفل' ) ) . '">↓</button>';
            if ( $edit_link ) {
                echo '<a class="button elib-order-edit" href="' . esc_url( $edit_link ) . '">' . esc_html( elib_t( 'Edit', 'تحرير' ) ) . '</a>';
            }
            echo '</li>';
        }
        echo '</ol><p class="elib-order-status" role="status" aria-live="polite"></p>';
    }
    echo '<p class="description">' . esc_html( elib_t( 'Items stay in their current folder. To move an article elsewhere, edit its folder.', 'يبقى كل عنصر داخل مجلده الحالي. لنقل مقال إلى مجلد آخر، غيّر مجلده من صفحة التحرير.' ) ) . '</p>';
    echo '<hr class="elib-preview-divider"><section class="elib-order-preview" aria-label="' . esc_attr( elib_t( 'Library preview', 'معاينة المكتبة' ) ) . '"><h2>' . esc_html( elib_t( 'Library preview', 'معاينة المكتبة' ) ) . '</h2>';
    echo '<p class="description">' . esc_html( elib_t( 'Open folders to see their contents. This preview does not open pages.', 'افتح المجلدات لمشاهدة محتوياتها. هذه المعاينة لا تنتقل إلى صفحات الموقع.' ) ) . '</p>';
    echo '<div id="elib-preview-tree">' . wp_kses( elib_order_preview(), elib_interface_allowed_html() ) . '</div></section></div>';
}

function elib_order_assets(  $hook  ) {
    if ( !isset( $GLOBALS['elib_order_hook'] ) || $hook !== $GLOBALS['elib_order_hook'] ) {
        return;
    }
    wp_enqueue_style(
        'elib-order',
        ELIB_URL . 'assets/order.css',
        array(),
        ELIB_VERSION
    );
    wp_enqueue_script(
        'elib-order',
        ELIB_URL . 'assets/order.js',
        array(),
        ELIB_VERSION,
        true
    );
    wp_localize_script( 'elib-order', 'elibOrder', array(
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'elib_save_order' ),
        'saving'  => elib_t( 'Saving…', 'جارٍ الحفظ…' ),
        'saved'   => elib_t( 'Order saved.', 'تم حفظ الترتيب.' ),
        'failed'  => elib_t( 'Could not save. Reload the page and try again.', 'تعذر الحفظ. أعد تحميل الصفحة وحاول مجددًا.' ),
    ) );
}

add_action( 'admin_enqueue_scripts', 'elib_order_assets' );
function elib_ajax_save_order() {
    check_ajax_referer( 'elib_save_order', 'nonce' );
    $scope = ( isset( $_POST['scope'] ) && is_string( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '' );
    $parent = ( isset( $_POST['parent'] ) && is_scalar( $_POST['parent'] ) ? absint( $_POST['parent'] ) : 0 );
    if ( !in_array( $scope, array('all', 'folders', 'articles'), true ) ) {
        wp_send_json_error( array(
            'message' => 'Invalid type.',
        ), 400 );
    }
    if ( in_array( $scope, array('all', 'folders'), true ) && !current_user_can( 'manage_categories' ) ) {
        wp_send_json_error( array(
            'message' => 'Forbidden.',
        ), 403 );
    }
    if ( !current_user_can( 'edit_others_posts' ) ) {
        wp_send_json_error( array(
            'message' => 'Forbidden.',
        ), 403 );
    }
    if ( $parent && !term_exists( $parent, 'elib_folder' ) ) {
        wp_send_json_error( array(
            'message' => 'Unknown folder.',
        ), 400 );
    }
    if ( !isset( $_POST['ids'] ) || !is_array( $_POST['ids'] ) ) {
        wp_send_json_error( array(
            'message' => 'Missing items.',
        ), 400 );
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Validate all elements as strings before the next line unslashes and sanitizes them.
    foreach ( $_POST['ids'] as $raw_id ) {
        if ( !is_string( $raw_id ) ) {
            wp_send_json_error( array(
                'message' => 'Invalid item.',
            ), 400 );
        }
    }
    $ids = array_values( array_map( 'sanitize_text_field', wp_unslash( $_POST['ids'] ) ) );
    foreach ( $ids as $key ) {
        if ( !preg_match( '/^[fa]-[1-9][0-9]*$/', $key ) ) {
            wp_send_json_error( array(
                'message' => 'Invalid item.',
            ), 400 );
        }
    }
    if ( count( $ids ) !== count( array_unique( $ids ) ) ) {
        wp_send_json_error( array(
            'message' => 'Repeated item.',
        ), 400 );
    }
    $all = elib_order_items( $parent, 'all' );
    $allowed = array_values( array_map( static function ( $item ) {
        return $item['key'];
    }, array_filter( $all, static function ( $item ) use($scope) {
        return $scope === 'all' || $scope === 'folders' && $item['type'] === 'folder' || $scope === 'articles' && $item['type'] === 'article';
    } ) ) );
    $check = $ids;
    sort( $check );
    sort( $allowed );
    if ( $check !== $allowed ) {
        wp_send_json_error( array(
            'message' => 'Items changed. Reload the list.',
        ), 409 );
    }
    foreach ( $all as $item ) {
        if ( $item['type'] === 'article' && !current_user_can( 'edit_post', $item['id'] ) ) {
            wp_send_json_error( array(
                'message' => 'Forbidden.',
            ), 403 );
        }
    }
    // In a filtered view, replace only matching slots, leaving other types in place.
    $order = array();
    $cursor = 0;
    foreach ( $all as $item ) {
        $matches = $scope === 'all' || $scope === 'folders' && $item['type'] === 'folder' || $scope === 'articles' && $item['type'] === 'article';
        $order[] = ( $matches ? $ids[$cursor++] : $item['key'] );
    }
    $previous = array_column( $all, 'position', 'key' );
    foreach ( $order as $position => $key ) {
        if ( (int) $previous[$key] === $position + 1 ) {
            continue;
        }
        $id = (int) substr( $key, 2 );
        if ( $key[0] === 'f' ) {
            if ( current_user_can( 'manage_categories' ) ) {
                update_term_meta( $id, '_elib_order', $position + 1 );
            }
        } else {
            $result = wp_update_post( array(
                'ID'         => $id,
                'menu_order' => $position + 1,
            ), true );
            if ( is_wp_error( $result ) || !$result ) {
                wp_send_json_error( array(
                    'message' => 'Could not save order. Reload the list.',
                ), 500 );
            }
        }
    }
    wp_send_json_success( array(
        'preview' => elib_order_preview(),
    ) );
}

add_action( 'wp_ajax_elib_save_order', 'elib_ajax_save_order' );