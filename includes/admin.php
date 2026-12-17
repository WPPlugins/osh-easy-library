<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
function elib_admin_brand(  $pro = false  ) {
    echo '<div style="margin:12px 0 16px;max-width:380px"><img style="display:block;width:100%;height:auto" src="' . esc_url( ELIB_URL . 'assets/brand/' . (( $pro ? 'pro-logo.svg' : 'logo.svg' )) ) . '" alt="' . esc_attr( ( $pro ? 'OSH Easy Library Pro' : 'OSH Easy Library' ) ) . '"><p class="description" style="margin:5px 0">' . esc_html( elib_t( 'Developed by OSH Group', 'تطوير OSH Group' ) ) . '</p></div>';
}

function elib_admin_menu() {
    add_submenu_page(
        'edit.php?post_type=elib_article',
        elib_t( 'Settings', 'الإعدادات' ),
        elib_t( 'Settings', 'الإعدادات' ),
        'manage_options',
        'elib-settings',
        'elib_settings_page'
    );
}

add_action( 'admin_menu', 'elib_admin_menu' );
function elib_settings_tabs(  $active = 'general'  ) {
    $base = admin_url( 'edit.php?post_type=elib_article&page=elib-settings' );
    $tabs = array(
        'general'    => elib_t( 'General', 'عام' ),
        'appearance' => elib_t( 'Appearance', 'المظهر' ),
    );
    echo '<nav class="nav-tab-wrapper elib-settings-tabs" aria-label="' . esc_attr( elib_t( 'Settings sections', 'أقسام الإعدادات' ) ) . '">';
    foreach ( $tabs as $slug => $label ) {
        $url = ( $slug === 'general' ? $base : add_query_arg( 'tab', $slug, $base ) );
        echo '<a class="nav-tab ' . (( $active === $slug ? 'nav-tab-active' : '' )) . '" href="' . esc_url( $url ) . '"' . (( $active === $slug ? ' aria-current="page"' : '' )) . '>' . esc_html( $label ) . '</a>';
    }
    echo '</nav>';
}

function elib_settings_page() {
    if ( !current_user_can( 'manage_options' ) ) {
        return;
    }
    $tab = ( isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general' );
    if ( $tab === 'appearance' ) {
        elib_appearance_page();
        return;
    }
    if ( isset( $_POST['elib_save_settings'] ) ) {
        check_admin_referer( 'elib_save_settings' );
        $lang = ( isset( $_POST['elib_admin_language'] ) && is_string( $_POST['elib_admin_language'] ) ? sanitize_key( wp_unslash( $_POST['elib_admin_language'] ) ) : 'en' );
        update_option( 'elib_admin_language', ( $lang === 'ar' ? 'ar' : 'en' ) );
        update_option( 'elib_show_credit', ( empty( $_POST['elib_show_credit'] ) ? 0 : 1 ) );
        $display = ( isset( $_POST['elib_display_language'] ) && is_string( $_POST['elib_display_language'] ) ? sanitize_key( wp_unslash( $_POST['elib_display_language'] ) ) : 'en' );
        update_option( 'elib_display_language', ( isset( elib_public_languages()[$display] ) ? $display : 'en' ) );
        $page_id = ( isset( $_POST['elib_library_page'] ) && is_scalar( $_POST['elib_library_page'] ) ? absint( $_POST['elib_library_page'] ) : 0 );
        if ( $page_id && get_post_type( $page_id ) !== 'page' ) {
            $page_id = 0;
        }
        update_option( 'elib_library_page', $page_id );
        // The prefix is shared by all articles. Keep aliases for links published before a change.
        $old_base = elib_article_base();
        $requested_base = ( isset( $_POST['elib_article_base'] ) && is_string( $_POST['elib_article_base'] ) ? sanitize_title( wp_unslash( $_POST['elib_article_base'] ) ) : $old_base );
        $reserved = array(
            'wp-admin',
            'wp-json',
            'wp-content',
            'wp-includes',
            'feed',
            'author',
            'category',
            'tag',
            'page'
        );
        $conflicting_page = $requested_base !== $old_base && $requested_base && get_page_by_path( $requested_base, OBJECT, 'page' );
        if ( !preg_match( '/^[a-z0-9-]{2,60}$/', $requested_base ) || in_array( $requested_base, $reserved, true ) || $conflicting_page ) {
            echo '<div class="notice notice-error"><p>' . esc_html( elib_t( 'Article URL prefix was not changed. Choose a different short name that is not used by a WordPress page.', 'لم يتم تغيير بادئة روابط المقالات. اختر اسمًا قصيرًا مختلفًا وغير مستخدم لصفحة في ووردبريس.' ) ) . '</p></div>';
        } elseif ( $requested_base !== $old_base ) {
            $older = (array) get_option( 'elib_legacy_bases', array() );
            $older[] = $old_base;
            $older = array_values( array_diff( array_unique( array_map( 'sanitize_title', $older ) ), array($requested_base) ) );
            update_option( 'elib_legacy_bases', array_slice( $older, -12 ) );
            update_option( 'elib_article_base', $requested_base );
            elib_register_content();
            flush_rewrite_rules( false );
            update_option( 'elib_rewrite_version', ELIB_VERSION );
        }
        echo '<div class="notice notice-success"><p>' . esc_html( elib_t( 'Settings saved.', 'تم حفظ الإعدادات.' ) ) . '</p></div>';
    }
    $lang = elib_admin_lang();
    $page_id = absint( get_option( 'elib_library_page', 0 ) );
    $display_lang = elib_display_lang();
    echo '<div class="wrap" dir="' . (( $lang === 'ar' ? 'rtl' : 'ltr' )) . '"><h1>OSH Easy Library — ' . esc_html( elib_t( 'Settings', 'الإعدادات' ) ) . '</h1>';
    elib_settings_tabs( 'general' );
    echo '<p>' . esc_html( elib_t( 'Choose administration language and public library interface language separately. Article languages and tabs are chosen by the author.', 'اختر لغة الإدارة ولغة واجهة المكتبة للزوار بشكل مستقل، أما لغات المقالات والتبويبات فيحددها الكاتب.' ) ) . '</p>';
    echo '<form method="post">';
    wp_nonce_field( 'elib_save_settings' );
    echo '<table class="form-table"><tbody><tr><th><label for="elib_admin_language">' . esc_html( elib_t( 'Admin language', 'لغة الإدارة' ) ) . '</label></th><td><select name="elib_admin_language" id="elib_admin_language"><option value="en" ' . selected( $lang, 'en', false ) . '>English (default)</option><option value="ar" ' . selected( $lang, 'ar', false ) . '>العربية</option></select></td></tr>';
    echo '<tr><th><label for="elib_display_language">' . esc_html( elib_t( 'Public library interface', 'لغة عرض المكتبة للزوار' ) ) . '</label></th><td><select name="elib_display_language" id="elib_display_language">';
    foreach ( elib_public_languages() as $code => $label ) {
        echo '<option value="' . esc_attr( $code ) . '" ' . selected( $display_lang, $code, false ) . '>' . esc_html( $label ) . '</option>';
    }
    echo '</select><p class="description">' . esc_html( elib_t( 'Only the visitor-facing library interface is translated. Article content, tab languages, the WordPress site and the admin interface are unchanged.', 'تُترجم واجهة المكتبة للزوار فقط، دون تغيير نصوص المقالات أو لغات التبويبات أو بقية الموقع أو لغة الإدارة.' ) ) . '</p></td></tr>';
    echo '<tr><th>' . esc_html( elib_t( 'Library page', 'صفحة المكتبة' ) ) . '</th><td>';
    echo wp_kses( wp_dropdown_pages( array(
        'name'              => 'elib_library_page',
        'show_option_none'  => '— ' . elib_t( 'Select a page', 'اختر صفحة' ) . ' —',
        'option_none_value' => '0',
        'selected'          => $page_id,
        'echo'              => 0,
    ) ), array(
        'select' => array(
            'name'  => true,
            'id'    => true,
            'class' => true,
        ),
        'option' => array(
            'value'    => true,
            'selected' => true,
            'class'    => true,
        ),
    ) );
    echo '<p class="description">' . esc_html( elib_t( 'The selected page displays the library automatically without a shortcode. To display the library on another page, insert this shortcode:', 'تظهر المكتبة تلقائيًا في الصفحة المختارة دون رمز قصير. لعرض المكتبة في صفحة أخرى استخدم الرمز التالي:' ) ) . ' <code dir="ltr">[osh_easy_library]</code></p><p class="description">' . esc_html( elib_t( 'The library is not displayed twice if the linked page already contains its shortcode. Pro offers independent libraries and advanced shortcodes.', 'لن تتكرر المكتبة إذا كانت الصفحة المرتبطة تحتوي على رمزها القصير. تتيح Pro إنشاء مكتبات مستقلة واستخدام رموز قصيرة متقدمة.' ) ) . '</p></td></tr>';
    echo '<tr><th><label for="elib_article_base">' . esc_html( elib_t( 'Article URL prefix', 'بادئة رابط المقال' ) ) . '</label></th><td><input type="text" class="regular-text" name="elib_article_base" id="elib_article_base" value="' . esc_attr( elib_article_base() ) . '" dir="ltr" placeholder="maktaba" pattern="[a-z0-9-]{2,60}" maxlength="60">';
    echo '<p class="description">' . esc_html( elib_t( 'Shared path before each article address, for example /maktaba/ or /reading/. You can also edit each article’s URL name separately. Changing published URLs should be checked for redirects.', 'الجزء المشترك الذي يسبق عنوان كل مقال، مثل /maktaba/ أو /reading/. ويمكنك تعديل رابط كل مقال على حدة. يُنصح بالتحقق من التحويلات عند تغيير الروابط المنشورة.' ) ) . '</p></td></tr></tbody></table>';
    echo '<table class="form-table"><tbody><tr><th>' . esc_html( elib_t( 'Article sidebar', 'القائمة الجانبية للمقالات' ) ) . '</th><td>';
    echo '<p class="description">' . esc_html( elib_t( 'All library folders are shown by default. Pro can limit the sidebar to the current top-level folder or an independent library.', 'تُعرض جميع مجلدات المكتبة افتراضيًا. تتيح Pro حصر القائمة بالمجلد الرئيسي الحالي أو عرض مكتبة مستقلة.' ) ) . '</p></td></tr></tbody></table>';
    echo '<p><label><input type="checkbox" name="elib_show_credit" value="1" ' . checked( (int) get_option( 'elib_show_credit', 0 ), 1, false ) . '> ' . esc_html( elib_t( 'Show optional OSH Easy Library credit below library pages', 'إظهار اسم OSH Easy Library اختياريًا أسفل صفحات المكتبة' ) ) . '</label></p>';
    submit_button( elib_t( 'Save settings', 'حفظ الإعدادات' ), 'primary', 'elib_save_settings' );
    echo '</form><hr/><h2>' . esc_html( elib_t( 'Search engines', 'محركات البحث' ) ) . '</h2>';
    echo '<p>' . esc_html( elib_t( 'Language-specific article URLs are included in a separate XML sitemap. Verify that search engines can access it before relying on multilingual indexing.', 'أُدرجت روابط اللغات في خريطة XML منفصلة. تحقق من إمكانية وصول محركات البحث إليها قبل الاعتماد على الفهرسة متعددة اللغات.' ) ) . '</p>';
    if ( function_exists( 'elib_language_sitemap_url' ) ) {
        echo '<p><a href="' . esc_url( elib_language_sitemap_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( elib_t( 'Open language sitemap', 'فتح خريطة مواقع اللغات' ) ) . '</a></p>';
    }
    echo '<hr/><h2>' . esc_html( elib_t( 'Version information', 'معلومات الإصدار' ) ) . '</h2><p>';
    echo esc_html( 'OSH Easy Library ' . ELIB_VERSION . ' — OSH Group' );
    echo '</p></div>';
}

/** Optional summary appears directly below the title in the visitor view. */
function elib_summary_editor(  $post  ) {
    if ( $post->post_type !== 'elib_article' ) {
        return;
    }
    $summary = elib_editor_summary( $post->ID );
    echo '<div class="elib-summary-editor" style="background:#fff;border:1px solid #dcdcde;padding:14px 16px;margin:12px 0 18px">';
    echo '<label for="elib_summary" style="display:block;font-weight:600;margin-bottom:6px">' . esc_html( elib_t( 'Short description (optional)', 'وصف قصير (اختياري)' ) ) . '</label>';
    echo '<textarea id="elib_summary" class="widefat" name="elib_summary" rows="2" placeholder="' . esc_attr( elib_t( 'A brief introduction to this article…', 'نبذة مختصرة عن المقال…' ) ) . '">' . esc_textarea( $summary ) . '</textarea>';
    echo '<p class="description" style="margin-bottom:0">' . esc_html( elib_t( 'Appears below the article title, above the action buttons.', 'يظهر تحت عنوان المقال وفوق أزرار الأدوات.' ) ) . '</p></div>';
}

add_action( 'edit_form_after_title', 'elib_summary_editor' );
function elib_meta_boxes() {
    add_meta_box(
        'elib_content_tabs',
        elib_t( 'Article content and optional tabs', 'محتوى المقال والتبويبات الاختيارية' ),
        'elib_tabs_metabox',
        'elib_article',
        'normal',
        'high'
    );
    add_meta_box(
        'elib_permalink',
        elib_t( 'Article URL', 'رابط المقال' ),
        'elib_permalink_box',
        'elib_article',
        'side',
        'default'
    );
}

add_action( 'add_meta_boxes', 'elib_meta_boxes' );
function elib_permalink_box(  $post  ) {
    echo '<label for="elib_article_slug"><strong>' . esc_html( elib_t( 'URL name (slug)', 'اسم الرابط' ) ) . '</strong></label>';
    echo '<input type="text" id="elib_article_slug" name="elib_article_slug" class="widefat" dir="ltr" value="' . esc_attr( $post->post_name ) . '" placeholder="my-article">';
    echo '<p class="description">' . esc_html( elib_t( 'Edit the final part of this article URL. Leave it empty to use the article title automatically. Language versions keep their /lang/ code.', 'عدّل الجزء الخاص بهذا المقال من الرابط. اتركه فارغًا لإنشائه تلقائيًا من العنوان. وتحتفظ النسخ اللغوية برمز /lang/.' ) ) . '</p>';
    echo '<code style="overflow-wrap:anywhere" dir="ltr">' . esc_html( home_url( '/' . elib_article_base() . '/' ) ) . '<strong>' . esc_html( ( $post->post_name ? $post->post_name : 'my-article' ) ) . '</strong>/</code>';
}

function elib_tabs_metabox(  $post  ) {
    $tabs = elib_editor_tabs( $post->ID );
    elib_recovery_banner( $post->ID );
    wp_nonce_field( 'elib_save_article', 'elib_article_nonce' );
    echo '<div class="elib-editor" data-next="' . esc_attr( count( $tabs ) ) . '" dir="' . (( elib_admin_lang() === 'ar' ? 'rtl' : 'ltr' )) . '">';
    echo '<p class="description">' . esc_html( elib_t( 'Start with one article. Add a tab only for a translation, explanation, sources or any related content.', 'ابدأ بمقال واحد، وأضف تبويبًا فقط للترجمة أو الشرح أو المصادر أو أي محتوى مرتبط.' ) ) . '</p>';
    echo '<div id="elib-recovery-status" class="elib-recovery-status" role="status" aria-live="polite" aria-atomic="true" data-state="idle"><span class="elib-recovery-message">' . esc_html( elib_t( 'Automatic recovery is ready. Changes are saved privately about every 30 seconds.', 'الحفظ التلقائي جاهز. تُحفظ التعديلات في مسودة خاصة كل نحو 30 ثانية.' ) ) . '</span></div>';
    echo '<div class="elib-tab-navigation"><nav class="elib-tab-nav" aria-label="' . esc_attr( elib_t( 'Content tabs', 'تبويبات المحتوى' ) ) . '"></nav><button type="button" class="button button-secondary elib-tab-add-inline" id="elib-add-tab">+ ' . esc_html( elib_t( 'Add a tab', 'إضافة تبويب' ) ) . '</button></div>';
    echo '<div class="elib-tab-panels">';
    foreach ( $tabs as $index => $tab ) {
        elib_render_tab_panel( $index, $tab );
    }
    echo '</div><input type="hidden" name="elib_tab_count" id="elib-tab-count" value="' . esc_attr( count( $tabs ) ) . '"><input type="hidden" name="elib_editor_base" value="' . esc_attr( elib_editor_hash( $post->ID ) ) . '"></div>';
}

// Mirror recovery status next to the standard Publish/Update controls.
add_action( 'post_submitbox_misc_actions', function ( $post ) {
    if ( !$post instanceof WP_Post || $post->post_type !== 'elib_article' ) {
        return;
    }
    echo '<div class="misc-pub-section elib-recovery-publish" id="elib-recovery-publish" data-state="idle"><span class="elib-recovery-message">' . esc_html( elib_t( 'Automatic recovery is ready.', 'الحفظ التلقائي جاهز.' ) ) . '</span></div>';
} );
function elib_render_tab_panel(  $i, $tab  ) {
    $label = ( isset( $tab['label'] ) ? $tab['label'] : '' );
    $kind = ( isset( $tab['kind'] ) && $tab['kind'] === 'translation' ? 'translation' : 'content' );
    $lang = ( isset( $tab['lang'] ) ? $tab['lang'] : '' );
    $body = ( isset( $tab['body'] ) ? $tab['body'] : '' );
    $page_title = ( isset( $tab['page_title'] ) ? $tab['page_title'] : '' );
    $meta_description = ( isset( $tab['meta_description'] ) ? $tab['meta_description'] : '' );
    echo '<section class="elib-tab-panel" data-tab="' . esc_attr( $i ) . '">';
    echo '<div class="elib-field"><label>' . esc_html( elib_t( 'Tab title', 'اسم التبويب' ) ) . '<br><input type="text" class="widefat elib-tab-label" name="elib_tab_label[' . esc_attr( $i ) . ']" value="' . esc_attr( $label ) . '" placeholder="' . esc_attr( elib_t( 'e.g. Explanation, Sources, Nederlands...', 'مثل: الشرح، المصادر، Nederlands...' ) ) . '"></label>';
    echo '<small>' . esc_html( elib_t( 'Only shown as a tab when this article has multiple tabs.', 'يظهر كعنوان تبويب فقط عند وجود أكثر من تبويب.' ) ) . '</small></div>';
    echo '<div class="elib-field"><label>' . esc_html( elib_t( 'Tab type', 'نوع التبويب' ) ) . ': <select class="elib-kind" name="elib_tab_kind[' . esc_attr( $i ) . ']"><option value="content" ' . selected( $kind, 'content', false ) . '>' . esc_html( elib_t( 'General content', 'محتوى عادي' ) ) . '</option><option value="translation" ' . selected( $kind, 'translation', false ) . '>' . esc_html( elib_t( 'Multilingual', 'لغات متعددة' ) ) . '</option></select></label></div>';
    echo '<details class="elib-kind-help"><summary aria-label="' . esc_attr( elib_t( 'What is Multilingual?', 'ما معنى لغات متعددة؟' ) ) . '">ⓘ ' . esc_html( elib_t( 'What is Multilingual?', 'ما معنى لغات متعددة؟' ) ) . '</summary><p>' . esc_html( elib_t( 'Choose Multilingual when tabs contain the same article in different languages. Each language receives its own URL, helping search engines discover the right version.', 'اختر «لغات متعددة» عندما تكون التبويبات نسخًا للمقال بلغات مختلفة. تحصل كل لغة على رابط مستقل يساعد محركات البحث على فهرسة نسختها.' ) ) . '</p></details>';
    echo '<div class="elib-field elib-language-field"><label>' . esc_html( elib_t( 'Language code (e.g. ar, nl, en)', 'رمز اللغة (مثل ar، nl، en)' ) ) . '<br><input type="text" class="elib-language" maxlength="12" name="elib_tab_lang[' . esc_attr( $i ) . ']" value="' . esc_attr( $lang ) . '" placeholder="en"></label></div>';
    echo '<div class="elib-field elib-language-field"><label>' . esc_html( elib_t( 'Search title (optional)', 'عنوان البحث (اختياري)' ) ) . '<br><input type="text" class="widefat" name="elib_tab_page_title[' . esc_attr( $i ) . ']" value="' . esc_attr( $page_title ) . '" placeholder="' . esc_attr( elib_t( 'Example: Getting started', 'مثال: دليل البدء' ) ) . '"></label></div>';
    echo '<div class="elib-field elib-language-field"><label>' . esc_html( elib_t( 'SEO description for this language (optional)', 'وصف SEO لهذه اللغة (اختياري)' ) ) . '<br><textarea class="widefat" rows="2" maxlength="320" name="elib_tab_meta_description[' . esc_attr( $i ) . ']" placeholder="' . esc_attr( elib_t( 'A short description in the language of this tab', 'وصف مختصر بلغة هذا التبويب' ) ) . '">' . esc_textarea( $meta_description ) . '</textarea></label><small>' . esc_html( elib_t( 'If blank, a short excerpt from this language version is used.', 'إذا تركته فارغًا، يُستخدم مقتطف من نص هذه اللغة.' ) ) . '</small></div>';
    echo '<div class="elib-field"><strong>' . esc_html( elib_t( 'Content', 'المحتوى' ) ) . '</strong>';
    wp_editor( $body, 'elibeditor' . $i, array(
        'textarea_name' => 'elib_tab_body[' . $i . ']',
        'textarea_rows' => 12,
        'media_buttons' => true,
        'quicktags'     => true,
        'tinymce'       => array(
            'wpautop' => true,
        ),
    ) );
    echo '</div><div class="elib-field"><label>' . esc_html( elib_t( 'Author / Source (optional)', 'اسم الكاتب / المصدر (اختياري)' ) ) . '<br><input type="text" class="widefat" name="elib_tab_source[' . esc_attr( $i ) . ']" value="' . esc_attr( $tab['source'] ?? '' ) . '" dir="auto"></label><small>' . esc_html( elib_t( 'Shown below this tab only.', 'يظهر أسفل هذا التبويب فقط.' ) ) . '</small></div><p><button type="button" class="button-link-delete elib-remove-tab">' . esc_html( elib_t( 'Remove this tab', 'حذف هذا التبويب' ) ) . '</button></p></section>';
}

function elib_admin_assets(  $hook  ) {
    $screen = get_current_screen();
    if ( !$screen || $screen->post_type !== 'elib_article' ) {
        return;
    }
    if ( $screen->base !== 'post' ) {
        return;
    }
    wp_enqueue_editor();
    wp_enqueue_media();
    wp_enqueue_style(
        'elib-admin',
        ELIB_URL . 'assets/admin.css',
        array(),
        ELIB_VERSION
    );
    wp_enqueue_script(
        'elib-admin',
        ELIB_URL . 'assets/admin.js',
        array('jquery'),
        ELIB_VERSION,
        true
    );
    global $post;
    wp_localize_script( 'elib-admin', 'elibAdmin', array(
        'recoveryUrl'         => admin_url( 'admin-ajax.php' ),
        'recoveryPost'        => (int) ($post->ID ?? 0),
        'recoveryNonce'       => wp_create_nonce( 'elib_recovery_' . (int) ($post->ID ?? 0) ),
        'recoveryBase'        => elib_editor_hash( (int) ($post->ID ?? 0) ),
        'recoveryReady'       => elib_t( 'No new changes to save automatically.', 'لا توجد تعديلات جديدة تحتاج إلى الحفظ التلقائي.' ),
        'recoverySaving'      => elib_t( 'Saving recovery draft…', 'جارٍ حفظ مسودة الاسترداد…' ),
        'recoveryPending'     => elib_t( 'Unsaved changes — recovery draft pending.', 'تعديلات جديدة بانتظار الحفظ التلقائي.' ),
        'recoverySavedAt'     => elib_t( 'Last recovery save:', 'آخر حفظ تلقائي:' ),
        'recoverySaved'       => elib_t( 'Private recovery draft saved. Publish or update to save the article.', 'حُفظت مسودة الاسترداد الخاصة. اضغط نشر أو تحديث لحفظ المقال.' ),
        'recoveryError'       => elib_t( 'Recovery draft could not be saved. Save manually.', 'تعذر حفظ مسودة الاسترداد. احفظ يدويًا.' ),
        'maxTabs'             => elib_t( 'Maximum 100 tabs per article.', 'الحد الأقصى 100 تبويب لكل مقال.' ),
        'add'                 => elib_t( 'New tab', 'تبويب جديد' ),
        'remove'              => elib_t( 'Remove this tab', 'حذف هذا التبويب' ),
        'label'               => elib_t( 'Tab title', 'اسم التبويب' ),
        'labelHint'           => elib_t( 'e.g. Explanation, Sources, Nederlands...', 'مثل: الشرح، المصادر، Nederlands...' ),
        'kind'                => elib_t( 'Tab type', 'نوع التبويب' ),
        'general'             => elib_t( 'General content', 'محتوى عادي' ),
        'translation'         => elib_t( 'Multilingual', 'لغات متعددة' ),
        'translationQuestion' => elib_t( 'What is Multilingual?', 'ما معنى لغات متعددة؟' ),
        'translationHelp'     => elib_t( 'Use for versions of the same article in different languages. Each language has its own URL for search engines.', 'استخدمه عندما تكون التبويبات نسخًا للمقال بلغات مختلفة؛ لكل لغة رابط مستقل يساعد على فهرستها.' ),
        'lang'                => elib_t( 'Language code (e.g. ar, nl, en)', 'رمز اللغة (مثل ar، nl، en)' ),
        'content'             => elib_t( 'Content', 'المحتوى' ),
        'source'              => elib_t( 'Author / Source (optional)', 'اسم الكاتب / المصدر (اختياري)' ),
        'pageTitle'           => elib_t( 'Search title (optional)', 'عنوان البحث (اختياري)' ),
        'metaDescription'     => elib_t( 'SEO description for this language (optional)', 'وصف SEO لهذه اللغة (اختياري)' ),
    ) );
}

add_action( 'admin_enqueue_scripts', 'elib_admin_assets' );
function elib_save_article(  $post_id, $post, $update  ) {
    if ( !isset( $_POST['elib_article_nonce'] ) || !is_string( $_POST['elib_article_nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['elib_article_nonce'] ) ), 'elib_save_article' ) ) {
        return;
    }
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || wp_is_post_revision( $post_id ) || !current_user_can( 'edit_post', $post_id ) ) {
        return;
    }
    if ( !isset( $_POST['elib_tab_count'], $_POST['elib_editor_base'] ) || !is_scalar( $_POST['elib_tab_count'] ) || !is_string( $_POST['elib_editor_base'] ) || !hash_equals( elib_editor_hash( $post_id ), sanitize_text_field( wp_unslash( $_POST['elib_editor_base'] ) ) ) ) {
        elib_editor_notice( $post_id, elib_t( 'Tabs were not saved because the form was incomplete or the article changed elsewhere. Review your recovery draft.', 'لم تُحفظ التبويبات لأن النموذج غير مكتمل أو تغيّر المقال في مكان آخر. راجع مسودة الاسترداد.' ) );
        return;
    }
    $count = absint( $_POST['elib_tab_count'] );
    $fields = elib_tab_fields();
    $columns = array();
    foreach ( $fields as $field ) {
        $name = 'elib_tab_' . $field;
        if ( !isset( $_POST[$name] ) || !is_array( $_POST[$name] ) || count( $_POST[$name] ) !== $count ) {
            elib_editor_notice( $post_id, elib_t( 'Incomplete tab submission; previous content preserved.', 'بيانات التبويبات غير مكتملة؛ تم الاحتفاظ بالمحتوى السابق.' ) );
            return;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The structured tab fields are validated and sanitized by elib_clean_editor_tabs before use; body HTML must be preserved until wp_kses_post.
        $columns[$field] = wp_unslash( $_POST[$name] );
    }
    $rows = array();
    foreach ( $columns['label'] as $key => $label ) {
        $row = array();
        foreach ( $fields as $field ) {
            $row[$field] = $columns[$field][$key] ?? null;
        }
        $rows[] = $row;
    }
    $tabs = elib_clean_editor_tabs( $rows );
    if ( is_wp_error( $tabs ) ) {
        elib_editor_notice( $post_id, $tabs->get_error_message() );
        return;
    }
    if ( !isset( $_POST['elib_summary'] ) || !is_string( $_POST['elib_summary'] ) ) {
        elib_editor_notice( $post_id, elib_t( 'Incomplete article summary; previous tabs preserved.', 'وصف المقال غير مكتمل؛ تم الاحتفاظ بالتبويبات السابقة.' ) );
        return;
    }
    $summary = sanitize_textarea_field( wp_unslash( $_POST['elib_summary'] ) );
    $valid = elib_editor_check_images( $post_id, $tabs );
    if ( is_wp_error( $valid ) ) {
        update_post_meta( $post_id, elib_recovery_key(), wp_slash( array(
            'tabs'    => $tabs,
            'summary' => $summary,
            'time'    => time(),
            'base'    => elib_editor_hash( $post_id ),
        ) ) );
        elib_editor_notice( $post_id, $valid->get_error_message() );
        return;
    }
    update_post_meta( $post_id, '_elib_tabs', wp_slash( $tabs ) );
    update_post_meta( $post_id, '_elib_summary', wp_slash( $summary ) );
    if ( get_post_meta( $post_id, '_elib_tabs', true ) !== $tabs || (string) get_post_meta( $post_id, '_elib_summary', true ) !== $summary ) {
        elib_editor_notice( $post_id, elib_t( 'Some article metadata could not be saved. Review the recovery draft.', 'تعذر حفظ بعض بيانات المقال. راجع مسودة الاسترداد.' ) );
        return;
    }
    // Keep WordPress search and SEO integrations working; also save the user-chosen slug.
    $text = '';
    foreach ( $tabs as $tab ) {
        $text .= '<h2>' . esc_html( $tab['label'] ) . '</h2>' . $tab['body'] . "\n";
    }
    $update_data = array(
        'ID' => $post_id,
    );
    if ( $post->post_content !== $text ) {
        $update_data['post_content'] = wp_slash( $text );
    }
    $summary = (string) get_post_meta( $post_id, '_elib_summary', true );
    if ( $post->post_excerpt !== $summary ) {
        $update_data['post_excerpt'] = wp_slash( $summary );
    }
    if ( isset( $_POST['elib_article_slug'] ) && is_string( $_POST['elib_article_slug'] ) ) {
        $chosen = sanitize_title( wp_unslash( $_POST['elib_article_slug'] ) );
        // Empty means leave the existing URL in place, or let WordPress generate a new slug.
        if ( $chosen !== '' && $chosen !== $post->post_name ) {
            $unique = wp_unique_post_slug(
                $chosen,
                $post_id,
                $post->post_status,
                $post->post_type,
                $post->post_parent
            );
            $update_data['post_name'] = $unique;
            if ( $post->post_name !== '' ) {
                add_post_meta(
                    $post_id,
                    '_elib_old_slug',
                    $post->post_name,
                    false
                );
            }
        }
    }
    if ( count( $update_data ) > 1 ) {
        remove_action( 'save_post_elib_article', 'elib_save_article', 10 );
        $result = wp_update_post( $update_data, true );
        add_action(
            'save_post_elib_article',
            'elib_save_article',
            10,
            3
        );
        if ( is_wp_error( $result ) || !$result ) {
            elib_editor_notice( $post_id, elib_t( 'Article search content could not be updated.', 'تعذر تحديث محتوى البحث للمقال.' ) );
            return;
        }
    }
    delete_post_meta( $post_id, elib_recovery_key() );
}

add_action(
    'save_post_elib_article',
    'elib_save_article',
    10,
    3
);
/** Visible editorial guidance; duplicate or blank language versions are not published as separate URLs. */
add_action( 'admin_notices', function () {
    $screen = get_current_screen();
    if ( !$screen || $screen->post_type !== 'elib_article' || $screen->base !== 'post' ) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/navigation parameter; mutations have separate nonce and capability checks.
    $id = ( isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ? absint( $_GET['post'] ) : 0 );
    if ( !$id ) {
        return;
    }
    $seen = array();
    $duplicates = array();
    $empty = 0;
    foreach ( elib_tabs( $id ) as $tab ) {
        if ( ($tab['kind'] ?? '') !== 'translation' ) {
            continue;
        }
        $code = strtolower( trim( (string) ($tab['lang'] ?? '') ) );
        $plain = trim( wp_strip_all_tags( strip_shortcodes( (string) ($tab['body'] ?? '') ) ) );
        if ( $plain === '' || !preg_match( '/^[a-z]{2,3}(?:-[a-z]{2,4})?$/', $code ) ) {
            $empty++;
            continue;
        }
        if ( isset( $seen[$code] ) ) {
            $duplicates[$code] = true;
        }
        $seen[$code] = true;
    }
    if ( !$duplicates && !$empty ) {
        return;
    }
    $messages = array();
    if ( $duplicates ) {
        $messages[] = elib_t( 'Duplicate language codes: ', 'رموز لغات مكررة: ' ) . implode( ', ', array_keys( $duplicates ) ) . '.';
    }
    if ( $empty ) {
        $messages[] = elib_t( 'Empty language tabs or tabs without a valid language code will not get separate indexed URLs.', 'التبويبات اللغوية الفارغة أو التي ليس لها رمز لغة صالح لن تحصل على روابط مستقلة للفهرسة.' );
    }
    echo '<div class="notice notice-warning"><p>' . esc_html( implode( ' ', $messages ) ) . '</p></div>';
} );
function elib_icon_presets() {
    return array(
        '📁',
        '📚',
        '📖',
        '📜',
        '📝',
        '📰',
        '📌',
        '🔖',
        '🎓',
        '💡',
        '❓',
        '🕌',
        '🏠',
        '🌍',
        '👥',
        '❤️',
        '⚙️',
        '💼',
        '💬',
        '🎨',
        '🧩',
        '🎵',
        '🔬',
        '🗂️'
    );
}

function elib_icon_picker(  $current = ''  ) {
    echo '<div class="elib-icon-picker" dir="ltr"><div class="elib-icon-presets" style="display:flex;flex-wrap:wrap;gap:5px;margin:8px 0">';
    foreach ( elib_icon_presets() as $emoji ) {
        echo '<button type="button" class="button elib-preset" data-emoji="' . esc_attr( $emoji ) . '" aria-label="' . esc_attr( $emoji ) . '" title="' . esc_attr( $emoji ) . '" style="font-size:20px;min-width:38px;min-height:38px">' . esc_html( $emoji ) . '</button>';
    }
    echo '</div><label><span class="screen-reader-text">Custom icon</span><input type="text" name="elib_icon" class="elib-icon-input" maxlength="50" value="' . esc_attr( $current ) . '" placeholder="📁" /></label><p class="description">' . esc_html( elib_t( 'Choose an icon or enter your own.', 'اختر أيقونة أو أضف رمزًا خاصًا بك.' ) ) . '</p></div>';
}

function elib_folder_fields_add() {
    wp_nonce_field( 'elib_save_folder_icon', 'elib_folder_icon_nonce' );
    echo '<div class="form-field"><label>' . esc_html( elib_t( 'Folder icon', 'أيقونة المجلد' ) ) . '</label>';
    elib_icon_picker();
    echo '</div>';
}

add_action( 'elib_folder_add_form_fields', 'elib_folder_fields_add' );
function elib_folder_fields_edit(  $term  ) {
    echo '<tr class="form-field"><th>' . esc_html( elib_t( 'Folder icon', 'أيقونة المجلد' ) ) . '</th><td>';
    wp_nonce_field( 'elib_save_folder_icon', 'elib_folder_icon_nonce' );
    elib_icon_picker( (string) get_term_meta( $term->term_id, '_elib_icon', true ) );
    echo '</td></tr>';
}

add_action( 'elib_folder_edit_form_fields', 'elib_folder_fields_edit' );
function elib_save_folder_icon(  $term_id  ) {
    if ( !current_user_can( 'manage_categories' ) || !isset( $_POST['elib_icon'], $_POST['elib_folder_icon_nonce'] ) || !is_string( $_POST['elib_icon'] ) || !is_string( $_POST['elib_folder_icon_nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['elib_folder_icon_nonce'] ) ), 'elib_save_folder_icon' ) ) {
        return;
    }
    update_term_meta( $term_id, '_elib_icon', sanitize_text_field( wp_unslash( $_POST['elib_icon'] ) ) );
}

add_action( 'created_elib_folder', 'elib_save_folder_icon' );
add_action( 'edited_elib_folder', 'elib_save_folder_icon' );
function elib_folder_admin_assets() {
    $screen = get_current_screen();
    if ( !$screen || $screen->taxonomy !== 'elib_folder' ) {
        return;
    }
    wp_enqueue_script(
        'elib-icons',
        ELIB_URL . 'assets/icons.js',
        array(),
        ELIB_VERSION,
        true
    );
    wp_localize_script( 'elib-icons', 'elibFolderHelp', array(
        'parent' => elib_t( 'Choose a parent folder to place this folder inside it. For example: Stories → Children’s stories or Novels.', 'اختر مجلدًا أب ليظهر هذا المجلد بداخله. مثال: القصص ← قصص الأطفال أو الروايات.' ),
    ) );
}

add_action( 'admin_enqueue_scripts', 'elib_folder_admin_assets' );