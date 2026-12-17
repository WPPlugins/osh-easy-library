<?php

/** Appearance options for OSH Easy Library only, never the active WordPress theme. */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
function elib_builtin_palettes() {
    return array(
        'classic' => array(
            'name_en'    => 'Classic blue',
            'name_ar'    => 'الأزرق الكلاسيكي',
            'primary'    => '#4675b7',
            'heading'    => '#2d486b',
            'text'       => '#293e58',
            'background' => '#f1f5fa',
            'surface'    => '#ffffff',
            'sidebar'    => '#e7eff9',
            'border'     => '#d5e1f0',
            'muted'      => '#5e6b80',
        ),
        'green'   => array(
            'name_en'    => 'Calm green',
            'name_ar'    => 'الأخضر الهادئ',
            'primary'    => '#397864',
            'heading'    => '#254c40',
            'text'       => '#263f35',
            'background' => '#f4f8f5',
            'surface'    => '#ffffff',
            'sidebar'    => '#edf4ef',
            'border'     => '#d5e5dc',
            'muted'      => '#5d756a',
        ),
        'gold'    => array(
            'name_en'    => 'Warm gold',
            'name_ar'    => 'الذهبي الدافئ',
            'primary'    => '#906821',
            'heading'    => '#51402a',
            'text'       => '#544b3d',
            'background' => '#fbf8f1',
            'surface'    => '#ffffff',
            'sidebar'    => '#f5eee1',
            'border'     => '#e9dec8',
            'muted'      => '#786b55',
        ),
        'violet'  => array(
            'name_en'    => 'Soft violet',
            'name_ar'    => 'البنفسجي الناعم',
            'primary'    => '#7654a6',
            'heading'    => '#3f3258',
            'text'       => '#3b3650',
            'background' => '#f7f5fb',
            'surface'    => '#ffffff',
            'sidebar'    => '#f1ecf8',
            'border'     => '#e3dcef',
            'muted'      => '#706884',
        ),
    );
}

function elib_clean_saved_palettes(  $raw  ) {
    $out = array();
    if ( !is_array( $raw ) ) {
        return $out;
    }
    foreach ( $raw as $id => $p ) {
        if ( !is_string( $id ) || !preg_match( '/^custom-[a-f0-9]{32}$/', $id ) || !is_array( $p ) || !is_string( $p['name_en'] ?? null ) ) {
            continue;
        }
        $name = sanitize_text_field( $p['name_en'] );
        if ( $name === '' ) {
            continue;
        }
        $colors = array();
        foreach ( elib_appearance_keys() as $key => $unused ) {
            $c = ( is_string( $p[$key] ?? null ) ? sanitize_hex_color( $p[$key] ) : null );
            if ( !$c ) {
                continue 2;
            }
            $colors[$key] = $c;
        }
        $out[$id] = array_merge( array(
            'name_en' => $name,
            'name_ar' => $name,
        ), $colors );
    }
    return $out;
}

function elib_saved_palettes() {
    return elib_clean_saved_palettes( get_option( 'elib_saved_palettes', array() ) );
}

function elib_appearance_palettes() {
    $palettes = elib_builtin_palettes();
    return $palettes;
}

function elib_appearance_keys() {
    return array(
        'primary'    => array('Primary color', 'اللون الأساسي'),
        'heading'    => array('Headings', 'العناوين'),
        'text'       => array('Body text', 'النصوص'),
        'background' => array('Library background', 'خلفية المكتبة'),
        'surface'    => array('Cards and article background', 'خلفية البطاقات والمقالات'),
        'sidebar'    => array('Sidebar background', 'خلفية القائمة الجانبية'),
        'border'     => array('Borders', 'الحدود'),
        'muted'      => array('Secondary text', 'النصوص الثانوية'),
    );
}

/** Visibility is a display concern. Preserve existing installs' general options until saved in Appearance. */
function elib_tool_defaults() {
    return array(
        'copy'         => 1,
        'print'        => 1,
        'reading_time' => 1,
        'tags'         => 1,
        'listening'    => (int) get_option( 'elib_enable_listening', 1 ),
        'featured'     => (int) get_option( 'elib_show_featured', 0 ),
    );
}

function elib_tool_enabled(  $name  ) {
    $settings = elib_appearance_settings();
    if ( $name === 'listening' ) {
        return false;
    }
    return isset( $settings['tools'][$name] ) && (bool) $settings['tools'][$name];
}

function elib_appearance_settings() {
    $saved = get_option( 'elib_appearance', array() );
    if ( !is_array( $saved ) ) {
        $saved = array();
    }
    $palettes = elib_appearance_palettes();
    $palette = ( is_string( $saved['palette'] ?? null ) && isset( $palettes[$saved['palette']] ) ? $saved['palette'] : 'classic' );
    $mode = 'preset';
    $colors = $palettes['classic'];
    $tools = elib_tool_defaults();
    if ( isset( $saved['tools'] ) && is_array( $saved['tools'] ) ) {
        foreach ( $tools as $key => $unused ) {
            if ( array_key_exists( $key, $saved['tools'] ) ) {
                $tools[$key] = ( !empty( $saved['tools'][$key] ) ? 1 : 0 );
            }
        }
    }
    $fallback = get_option( 'elib_free_palette', '' );
    if ( is_string( $fallback ) && isset( elib_builtin_palettes()[$fallback] ) ) {
        $use_fallback = true;
        if ( $use_fallback ) {
            $palette = $fallback;
        }
    }
    return elib_view_appearance( array(
        'mode'    => $mode,
        'palette' => $palette,
        'colors'  => $colors,
        'tools'   => $tools,
    ) );
}

/** Color settings are applied only to the .elib subtree on pages where OSH Easy Library is enqueued. */
function elib_appearance_declarations() {
    $settings = elib_appearance_settings();
    $presets = elib_appearance_palettes();
    $colors = $presets[$settings['palette']] ?? $presets['classic'];
    $properties = array(
        'primary'    => 'primary',
        'heading'    => 'heading',
        'text'       => 'text',
        'background' => 'page-bg',
        'surface'    => 'surface',
        'sidebar'    => 'sidebar-bg',
        'border'     => 'border',
        'muted'      => 'muted',
    );
    $style = '';
    foreach ( $properties as $key => $cssname ) {
        $color = sanitize_hex_color( $colors[$key] );
        if ( $color ) {
            $style .= '--elib-' . $cssname . ':' . $color . ';';
        }
    }
    $background = $colors['primary'];
    // Black or white button text chosen for legibility on user-selected primary colors.
    $hex = ltrim( $background, '#' );
    if ( strlen( $hex ) === 3 ) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    $rgb = array(hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ));
    $linear = array_map( static function ( $channel ) {
        $v = $channel / 255;
        return ( $v <= 0.04045 ? $v / 12.92 : pow( ($v + 0.055) / 1.055, 2.4 ) );
    }, $rgb );
    $luminance = 0.2126 * $linear[0] + 0.7151999999999999 * $linear[1] + 0.0722 * $linear[2];
    $style .= '--elib-on-primary:' . (( $luminance > 0.179 ? '#111827' : '#ffffff' )) . ';';
    return $style;
}

function elib_apply_appearance() {
    wp_add_inline_style( 'elib-front', '.elib{' . elib_appearance_declarations() . '}' );
}

/** Legacy appearance-menu bookmarks now point to the Appearance settings tab. */
add_action( 'admin_init', function () {
    if ( !is_admin() || !current_user_can( 'manage_options' ) ) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/navigation parameter; mutations have separate nonce and capability checks.
    $page = ( isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' );
    if ( $page === 'elib-appearance' ) {
        wp_safe_redirect( admin_url( 'edit.php?post_type=elib_article&page=elib-settings&tab=appearance' ), 302 );
        exit;
    }
} );
function elib_appearance_admin_assets(  $hook  ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/navigation parameter; mutations have separate nonce and capability checks.
    if ( strpos( (string) $hook, 'elib-settings' ) === false || !isset( $_GET['tab'] ) || !is_string( $_GET['tab'] ) || sanitize_key( wp_unslash( $_GET['tab'] ) ) !== 'appearance' ) {
        return;
    }
    wp_enqueue_style(
        'elib-appearance-admin',
        ELIB_URL . 'assets/appearance.css',
        array(),
        ELIB_VERSION
    );
    wp_enqueue_script(
        'elib-appearance-admin',
        ELIB_URL . 'assets/appearance.js',
        array(),
        ELIB_VERSION,
        true
    );
    $presets = elib_appearance_palettes();
    foreach ( $presets as &$preset ) {
        unset($preset['name_en'], $preset['name_ar']);
    }
    unset($preset);
    wp_localize_script( 'elib-appearance-admin', 'elibAppearanceData', array(
        'palettes' => $presets,
    ) );
}

add_action( 'admin_enqueue_scripts', 'elib_appearance_admin_assets' );
function elib_appearance_page() {
    if ( !current_user_can( 'manage_options' ) ) {
        return;
    }
    $palettes = elib_appearance_palettes();
    $keys = elib_appearance_keys();
    if ( isset( $_POST['elib_save_appearance'] ) || isset( $_POST['elib_add_palette'] ) ) {
        check_admin_referer( 'elib_save_appearance' );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only allowlisted mode, palette, tools and sanitized hex colors are consumed below.
        $posted = ( isset( $_POST['elib_appearance'] ) && is_array( $_POST['elib_appearance'] ) ? wp_unslash( $_POST['elib_appearance'] ) : array() );
        $mode = 'preset';
        $palette = ( is_string( $posted['palette'] ?? null ) && isset( $palettes[$posted['palette']] ) ? $posted['palette'] : 'classic' );
        $colors = array();
        $colors = $palettes['classic'];
        $old = get_option( 'elib_appearance', array() );
        if ( !is_array( $old ) ) {
            $old = array();
        }
        if ( !elib_pro_enabled() ) {
            // Do not overwrite hidden premium preferences while saving the free tools.
            if ( isset( elib_builtin_palettes()[$palette] ) ) {
                update_option( 'elib_free_palette', $palette, false );
            }
            $mode = $old['mode'] ?? 'preset';
            $colors = $old['colors'] ?? $colors;
            $palette = $old['palette'] ?? $palette;
        }
        $tools = array();
        foreach ( array_keys( elib_tool_defaults() ) as $tool ) {
            $tools[$tool] = ( !empty( $posted['tools'][$tool] ) ? 1 : 0 );
        }
        if ( !elib_pro_enabled() ) {
            $tools['listening'] = $old['tools']['listening'] ?? (int) get_option( 'elib_enable_listening', 1 );
        }
        update_option( 'elib_appearance', array(
            'mode'    => $mode,
            'palette' => $palette,
            'colors'  => $colors,
            'tools'   => $tools,
        ) );
        // Keep the older options synchronized for compatibility with earlier builds.
        update_option( 'elib_enable_listening', $tools['listening'] );
        update_option( 'elib_show_featured', $tools['featured'] );
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( elib_t( 'Appearance saved.', 'تم حفظ إعدادات المظهر.' ) ) . '</p></div>';
    }
    $settings = elib_appearance_settings();
    $is_ar = elib_admin_lang() === 'ar';
    echo '<div class="wrap elib-appearance-admin" dir="' . (( $is_ar ? 'rtl' : 'ltr' )) . '">';
    echo '<h1>OSH Easy Library — ' . esc_html( elib_t( 'Settings', 'الإعدادات' ) ) . '</h1>';
    if ( function_exists( 'elib_settings_tabs' ) ) {
        elib_settings_tabs( 'appearance' );
    }
    echo '<p class="description">' . esc_html( elib_t( 'Choose a color palette. Changes affect OSH Easy Library only.', 'اختر مجموعة ألوان جاهزة. تسري التغييرات على المكتبة فقط.' ) ) . '</p>';
    echo '<form method="post" id="elib-appearance-form">';
    wp_nonce_field( 'elib_save_appearance' );
    echo '<section class="elib-appearance-box"><h2>' . esc_html( elib_t( 'Color style', 'نمط الألوان' ) ) . '</h2>';
    echo '<div class="elib-choice-line"><label><input type="radio" name="elib_appearance[mode]" value="preset" ' . checked( $settings['mode'], 'preset', false ) . '> ' . esc_html( elib_t( 'Ready-made palettes', 'ألوان جاهزة' ) ) . '</label>';
    echo '</div>';
    echo '<div class="elib-palette-grid" role="group" aria-label="' . esc_attr( elib_t( 'Color palettes', 'مجموعات الألوان' ) ) . '">';
    foreach ( $palettes as $slug => $p ) {
        $name = ( $is_ar ? $p['name_ar'] : $p['name_en'] );
        echo '<label class="elib-palette-option"><input type="radio" name="elib_appearance[palette]" value="' . esc_attr( $slug ) . '" ' . checked( $settings['palette'], $slug, false ) . '><span class="elib-palette-swatch" aria-hidden="true">';
        foreach ( array(
            'primary',
            'background',
            'sidebar',
            'heading'
        ) as $chip ) {
            echo '<i style="background:' . esc_attr( $p[$chip] ) . '"></i>';
        }
        echo '</span><span class="elib-palette-name">' . esc_html( $name ) . '</span></label>';
    }
    echo '</div>';
    echo '</section>';
    echo '<p class="description">' . esc_html( elib_t( 'Pro offers custom colors, saved palettes and article listening.', 'تتيح Pro تخصيص الألوان وحفظ مجموعاتها والاستماع إلى المقالات.' ) ) . '</p>';
    echo '<section class="elib-appearance-box"><h2>' . esc_html( elib_t( 'Article display', 'عرض المقال' ) ) . '</h2>';
    echo '<p class="description">' . esc_html( elib_t( 'Choose which tools appear on the article page. The preview updates immediately.', 'اختر الأدوات التي تظهر في صفحة المقال. تتحدث المعاينة مباشرةً عند تغيير الخيارات.' ) ) . '</p>';
    $tool_labels = array(
        'reading_time' => array('Estimated reading time', 'الوقت المقدر للقراءة'),
        'tags'         => array('Article tags', 'وسوم المقال'),
        'copy'         => array('Copy', 'نسخ'),
        'print'        => array('Print', 'طباعة'),
        'featured'     => array('Featured image', 'الصورة البارزة'),
    );
    echo '<div class="elib-display-tools">';
    foreach ( $tool_labels as $tool => $names ) {
        echo '<label><input type="checkbox" ' . '' . 'data-elib-tool="' . esc_attr( $tool ) . '" name="elib_appearance[tools][' . esc_attr( $tool ) . ']" value="1" ' . checked( $settings['tools'][$tool], 1, false ) . '> ' . esc_html( ( $is_ar ? $names[1] : $names[0] ) ) . '</label>';
    }
    echo '</div>';
    echo '</section>';
    echo '<section class="elib-appearance-box"><h2>' . esc_html( elib_t( 'Live preview', 'معاينة مباشرة' ) ) . '</h2>';
    echo '<div class="elib-look-preview" id="elib-look-preview">';
    echo '<div class="elib-preview-search">' . esc_html( elib_t( 'Search the library...', 'ابحث في المكتبة...' ) ) . '<span class="elib-preview-search-action">' . esc_html( elib_t( 'Search', 'بحث' ) ) . '</span></div>';
    echo '<div class="elib-preview-layout"><div class="elib-preview-sidebar">';
    echo '<div class="elib-preview-folder">📁 ' . esc_html( elib_t( 'Stories', 'القصص' ) ) . ' <span>12</span></div>';
    echo '<div class="elib-preview-subfolder">📖 ' . esc_html( elib_t( 'Children’s stories', 'قصص الأطفال' ) ) . '</div>';
    echo '<div class="elib-preview-subfolder">📄 ' . esc_html( elib_t( 'First article', 'المقال الأول' ) ) . '</div></div>';
    echo '<div class="elib-preview-card"><h3>' . esc_html( elib_t( 'Article title', 'عنوان المقال' ) ) . '</h3>';
    echo '<p>' . esc_html( elib_t( 'A short description appears below the article title.', 'يظهر وصف مختصر تحت عنوان المقال.' ) ) . '</p>';
    echo '<div class="elib-preview-featured" data-preview-tool="featured"><span>' . esc_html( elib_t( 'Featured image', 'الصورة البارزة' ) ) . '</span></div>';
    echo '<div class="elib-preview-tools"><span data-preview-tool="copy" title="' . esc_attr( elib_t( 'Copy', 'نسخ' ) ) . '">' . wp_kses( elib_action_icon( 'copy' ), elib_icon_allowed_html() ) . '</span><span data-preview-tool="print" title="' . esc_attr( elib_t( 'Print', 'طباعة' ) ) . '">' . wp_kses( elib_action_icon( 'print' ), elib_icon_allowed_html() ) . '</span><span data-preview-tool="reading_time">' . wp_kses( elib_action_icon( 'clock' ), elib_icon_allowed_html() ) . ' ' . esc_html( elib_t( '5 min read', 'مدة القراءة: 5 د' ) ) . '</span>';
    echo '</div>';
    echo '<div class="elib-preview-tabs"><b>' . esc_html( elib_t( 'Content', 'المحتوى' ) ) . '</b><span>' . esc_html( elib_t( 'Sources', 'المصادر' ) ) . '</span></div>';
    echo '<div class="elib-preview-paragraph"></div><div class="elib-preview-paragraph short"></div><div class="elib-preview-tags" data-preview-tool="tags"><span>' . esc_html( elib_t( 'Tags', 'الوسوم' ) ) . ':</span><b>' . esc_html( elib_t( 'Reading', 'القراءة' ) ) . '</b><b>' . esc_html( elib_t( 'Learning', 'التعلم' ) ) . '</b></div></div></div></div>';
    echo '<p class="description elib-contrast-notice" id="elib-contrast-notice" data-warning="' . esc_attr( elib_t( 'Some text colors have low contrast against their background. Choose a darker text color or lighter background.', 'بعض ألوان النصوص لا تتباين بشكل كافٍ مع الخلفية. اختر لون نص أغمق أو خلفية أفتح.' ) ) . '" role="status" aria-live="polite"></p></section>';
    submit_button( elib_t( 'Save appearance', 'حفظ المظهر' ), 'primary', 'elib_save_appearance' );
    echo '</form>';
    echo '</div>';
}
