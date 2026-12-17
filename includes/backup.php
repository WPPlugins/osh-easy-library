<?php
/**
 * OSH Easy Library portable backups.
 * Restore is intentionally limited to an empty OSH Easy Library: never overwrite user content.
 * All operations require manage_options and a one-time nonce.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function elib_backup_settings_keys() {
    return array( 'elib_admin_language', 'elib_display_language', 'elib_sidebar_mode',
        'elib_show_credit', 'elib_saved_palettes', 'elib_free_palette', 'elib_appearance', 'elib_enable_listening', 'elib_show_featured', 'elib_article_base', 'elib_legacy_bases', 'elib_libraries', 'elib_page_profiles' );
}
function elib_backup_url() {
    return admin_url( 'edit.php?post_type=elib_article&page=elib-backup' );
}
function elib_backup_empty() {
    $posts = get_posts( array( 'post_type' => 'elib_article', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ), 'fields' => 'ids', 'numberposts' => 1 ) );
    $terms = get_terms( array( 'taxonomy' => 'elib_folder', 'hide_empty' => false, 'number' => 1, 'fields' => 'ids' ) );
    return empty( $posts ) && ! is_wp_error( $terms ) && empty( $terms );
}
function elib_backup_flash( $message, $error = false ) {
    set_transient( 'elib_backup_flash_' . get_current_user_id(), array( 'message' => $message, 'error' => $error ), 90 );
    wp_safe_redirect( elib_backup_url() );
    exit;
}
function elib_backup_admin_menu() {
    add_submenu_page( 'edit.php?post_type=elib_article', elib_t( 'Backup & Restore', 'النسخ الاحتياطي والاستعادة' ),
        elib_t( 'Backup & Restore', 'النسخ الاحتياطي والاستعادة' ), 'manage_options', 'elib-backup', 'elib_backup_page' );
}
add_action( 'admin_menu', 'elib_backup_admin_menu' );

function elib_backup_page() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $is_ar = elib_admin_lang() === 'ar';
    echo '<div class="wrap" dir="' . ( $is_ar ? 'rtl' : 'ltr' ) . '"><h1>OSH Easy Library — ' . esc_html( elib_t( 'Backup & Restore', 'النسخ الاحتياطي والاستعادة' ) ) . '</h1>';
    $flash = get_transient( 'elib_backup_flash_' . get_current_user_id() );
    if ( is_array( $flash ) ) {
        echo '<div class="notice ' . ( ! empty( $flash['error'] ) ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( (string) $flash['message'] ) . '</p></div>';
        delete_transient( 'elib_backup_flash_' . get_current_user_id() );
    }
    echo '<p>'.esc_html(elib_t('Keep a private copy of your library outside your hosting account. Do not edit the library while copying or restoring.','احتفظ بنسخة خاصة من مكتبتك خارج الاستضافة. لا تعدّل المكتبة أثناء النسخ أو الاستعادة.')).'</p>';
    echo '<div class="card" style="max-width:760px;padding:12px 20px;margin-top:20px"><h2>'.esc_html(elib_t('Backup','النسخ الاحتياطي')).'</h2>';
    elib_job_expire_for_page(get_current_user_id());$active=elib_job_dir(get_current_user_id());$active=$active&&is_file(elib_job_path($active,'state.json'));
    if(!$active&&!get_option('elib_restore_lock',false)){
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="elib_backup_export"><input type="hidden" name="automatic" value="1">';wp_nonce_field('elib_backup_export');
        $zip=class_exists('ZipArchive')&&elib_parts_temp_root();
        if($zip){echo '<p><label><input type="checkbox" name="include_media" value="1" checked> '.esc_html(elib_t('Include local images','تضمين الصور المحلية')).'</label></p>';}
        else{echo '<p>'.esc_html(elib_t('ZIP or private temporary storage is unavailable. Only a text/settings JSON backup is available.','دعم ZIP أو التخزين المؤقت الخاص غير متاح. يمكن تنزيل نسخة JSON للنصوص والإعدادات فقط.')).'</p>';}
        submit_button($zip?elib_t('Analyze library contents','تحليل محتويات المكتبة'):elib_t('Download JSON backup','تنزيل نسخة JSON'),'primary','submit',false);echo '</form>';
    }
    elib_job_ui();echo '</div>';
    echo '<div class="card" style="max-width:760px;padding:12px 20px;margin-top:20px"><h2>' . esc_html( elib_t( 'Restore a backup', 'استعادة نسخة احتياطية' ) ) . '</h2>';
    elib_restore_report_ui(get_transient('elib_last_verified_'.get_current_user_id()));
    $last_partial=get_transient('elib_last_partial_'.get_current_user_id());
    if(is_array($last_partial)){echo '<div class="notice notice-warning inline"><p><strong>'.esc_html(elib_t('Last partial recovery — recovered / original counts','آخر استرداد جزئي — العدد المستعاد / الأصلي')).'</strong></p><p>';foreach(array('articles'=>elib_t('Articles','المقالات'),'folders'=>elib_t('Folders','المجلدات'),'tags'=>elib_t('Tags','الوسوم'),'media'=>elib_t('Images','الصور')) as $kind=>$label){echo esc_html($label).': <bdi dir="ltr">'.esc_html((int)($last_partial['recovered'][$kind]??0).' / '.(int)($last_partial['expected'][$kind]??0)).'</bdi> &nbsp; ';}echo '</p>';foreach(array('missing_parts'=>elib_t('Missing parts','الأجزاء المفقودة'),'invalid_parts'=>elib_t('Damaged parts','الأجزاء التالفة')) as $kind=>$label){$names=array();foreach((array)($last_partial[$kind]??array()) as $index){if(is_int($index)&&$index>0){$names[]=elib_parts_name($index);}}if($names){echo '<p><strong>'.esc_html($label).': </strong><bdi dir="ltr">'.esc_html(implode(', ',$names)).'</bdi></p>';}}if(!empty($last_partial['drafted_articles'])){echo '<p>'.esc_html(sprintf(elib_t('%d published or scheduled articles recovered as drafts for review.','استُرد %d مقال منشور أو مجدول كمسودة للمراجعة.'),(int)$last_partial['drafted_articles'])).'</p>';}echo '</div>';}

    echo '<p>' . esc_html( elib_t( 'For safety, restore works only when this site has no OSH Easy Library articles or folders. It never replaces existing content. Test on a staging site first. Do not edit the library or media while restoring. This is a backup of OSH Easy Library only, not a full WordPress site backup.', 'للحماية من فقدان البيانات، لا تعمل الاستعادة إلا إذا لم تكن هناك مقالات أو مجلدات في OSH Easy Library. لا تستبدل المحتوى الموجود. اختبر على موقع تجريبي أولًا. لا تعدّل المكتبة أو الوسائط أثناء الاستعادة. هذه الأداة ليست نسخة احتياطية كاملة لووردبريس، بل نسخة احتياطية لمكتبة OSH Easy Library فقط.' ) ) . '</p>';
    echo '<p class="description">'.esc_html(elib_t('Keep this page open until upload and restoration finish. Leaving interrupts further steps; progressive restores may resume from the last safe checkpoint.','لا تغادر هذه الصفحة أو تغلقها حتى يكتمل رفع الملفات والاستعادة. تتوقف الخطوات التالية عند المغادرة؛ ويمكن استكمال الاستعادة التدريجية من آخر نقطة آمنة.')).'</p>';
    if ( get_option('elib_restore_lock',false) ) {
        echo '<div class="notice notice-warning inline"><p>'.esc_html(elib_t('A restore is running or a previous restore did not finish. Do not retry or edit library content until recovery is complete.','هناك استعادة قيد التنفيذ أو استعادة سابقة لم تكتمل. لا تُعد المحاولة ولا تعدّل محتوى المكتبة قبل إكمال الاسترداد.')).'</p></div>';
        $journal = elib_restore_read_journal();
        elib_restore_job_ui($journal);
        if (elib_restore_journal_valid($journal) && empty($journal['pending']) && $journal['state'] !== 'committed') {
            echo '<p>'.esc_html(elib_t('If the restore was interrupted, you can roll back the recorded changes. Do not edit imported items or use imported images elsewhere before rollback. Only the recorded items and previous library settings will be affected.','إذا توقفت الاستعادة، يمكنك التراجع عن التغييرات المسجلة. لا تعدّل العناصر المستعادة أو تستخدم صورها في مواضع أخرى قبل التراجع. يقتصر التراجع على العناصر المسجلة وإعدادات المكتبة السابقة.')).'</p>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="elib_restore_rollback">';
            wp_nonce_field('elib_restore_rollback');
            echo '<p><label><input type="checkbox" required name="confirm_rollback" value="1"> '.esc_html(elib_t('I have checked the site and want to remove the recorded imported items.','راجعت الموقع وأريد إزالة العناصر المستعادة المسجلة.')).'</label></p>';
            submit_button(elib_t('Roll back interrupted restore','التراجع عن الاستعادة المتوقفة'),'secondary','submit',false);
            echo '</form>';
        } elseif (elib_restore_journal_valid($journal) && $journal['state'] === 'committed') {
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="elib_restore_finalize">';
            wp_nonce_field('elib_restore_finalize');
            submit_button(elib_t('Finish completed restore','إنهاء الاستعادة المكتملة'),'secondary','submit',false);
            echo '</form>';
        } else {
            echo '<p>'.esc_html(elib_t('Automatic rollback is unavailable because a creation step may have been interrupted or no reliable journal exists. Use a known-good full-site backup; do not remove the lock manually.','لا يتوفر التراجع الآمن لأن خطوة إنشاء قد تكون توقفت أو لا يوجد سجل موثوق. استخدم نسخة كاملة سليمة من الموقع، ولا تحذف القفل يدويًا.')).'</p>';
        }
    } elseif ( ! elib_backup_empty() ) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html( elib_t( 'Restore is disabled: this library already contains articles or folders.', 'الاستعادة معطلة: تحتوي هذه المكتبة بالفعل على مقالات أو مجلدات.' ) ) . '</p></div>';
    } else {
        elib_restore_unified_ui();
    }
    echo '</div><details style="max-width:760px;margin-top:20px"><summary>'.esc_html(elib_t('Backup and restore information','معلومات وتعليمات النسخ والاستعادة')).'</summary><p>'.esc_html(elib_t('Progressive multipart backups use available PHP memory and private storage instead of fixed total item or part counts. Each part is limited to 64 MB and each JSON part or manifest to 30 MB. Large recovery jobs still need sufficient memory; legacy single-file backups retain their limits. A single ZIP supports up to 2,000 images / 95 MB and 120 MB archive; hosting limits may be lower. JSON does not contain image files. Older images: up to 32 MB; new images: 5 MB. MB here means 1,048,576 bytes. Unfinished exports and staged uploads normally expire after about 24 hours of inactivity; active restores are excluded. Completed exports expire 3 days after creation or the last download request. Cleanup depends on WordPress scheduled tasks and is also checked when opening the backup page. Keep a full WordPress database and uploads backup. External images and older revisions are not included.','تعتمد النسخ التدريجية متعددة الأجزاء على ذاكرة PHP والتخزين الخاص المتاح بدل الحدود الإجمالية الثابتة لعدد العناصر والأجزاء. الحد لكل جزء 64 ميغابايت ولكل ملف بيانات JSON أو فهرس 30 ميغابايت. تحتاج عمليات الاسترداد الكبيرة إلى ذاكرة كافية؛ وتبقى حدود النسخ القديمة ذات الملف الواحد سارية. ملف ZIP واحد يدعم حتى 2000 صورة بإجمالي 95 ميغابايت وأرشيف 120 ميغابايت؛ قد تكون حدود الاستضافة أقل. لا تتضمن JSON ملفات الصور. الصور القديمة حتى 32 ميغابايت والجديدة حتى 5 ميغابايت. الميغابايت هنا 1,048,576 بايت. تُحذف ملفات التصدير غير المكتمل والرفع المؤقت عادة بعد نحو 24 ساعة من عدم النشاط باستثناء الاستعادة النشطة. تُحذف النسخ الجاهزة بعد 3 أيام من إنشائها أو آخر طلب تنزيل. يعتمد التنظيف على مهام ووردبريس المجدولة ويُفحص أيضًا عند فتح صفحة النسخ. احتفظ بنسخة كاملة من قاعدة بيانات ووردبريس والوسائط. لا تُضمّن الصور الخارجية والمراجعات القديمة.')).'</p></details></div>';

}

/** A portable, versioned data shape with explicit allowlists (never export arbitrary options or users). */
/** Shared record serializer: retains the existing portable schema. */
function elib_backup_article_record($post) {
    $term_ids = wp_get_object_terms( $post->ID, 'elib_folder', array( 'fields' => 'ids' ) );
    if (is_wp_error($term_ids)) {return $term_ids;}
    $article_tags=elib_backup_article_tags($post->ID);if(is_wp_error($article_tags)){return $article_tags;}
    $image_id = (int) get_post_thumbnail_id( $post->ID );
    $featured_url=$image_id?wp_get_attachment_url($image_id):'';
    if($image_id&&!$featured_url){return new WP_Error('elib_featured_missing',elib_t('A featured image reference is missing for article ID ','مرجع الصورة البارزة مفقود للمقال رقم ').$post->ID);}
    return array( 'id' => $post->ID, 'title' => $post->post_title,
        'slug' => $post->post_name, 'content' => $post->post_content,
        'excerpt' => $post->post_excerpt, 'summary' => (string) get_post_meta( $post->ID, '_elib_summary', true ),
        'tabs' => elib_tabs( $post->ID ), 'status' => $post->post_status, 'date' => $post->post_date, 'password' => $post->post_password,
        'order' => (int) $post->menu_order, 'folders' => is_wp_error( $term_ids ) ? array() : array_map( 'intval', $term_ids ),
        'tags' => $article_tags,
        'unfiled_library' => (string) get_post_meta( $post->ID, '_elib_unfiled_library', true ),
        'old_slugs' => get_post_meta( $post->ID, '_elib_old_slug', false ),
        'featured_url' => $featured_url,
        'seo' => array(
            'title' => (string) get_post_meta( $post->ID, 'rank_math_title', true ),
            'description' => (string) get_post_meta( $post->ID, 'rank_math_description', true ),
            'robots' => get_post_meta( $post->ID, 'rank_math_robots', true ),
        ),
    );
}
/** Read a bounded ID page rather than a growing SQL OFFSET. No writes or new tables. */
function elib_backup_article_ids_after($after, $high, $limit=150) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
    $ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','pending','private','future','trash') AND ID > %d AND ID <= %d ORDER BY ID ASC LIMIT %d",'elib_article',$after,$high,$limit));
    if($wpdb->last_error||!is_array($ids)){return new WP_Error('elib_backup_query',elib_t('Could not read the article list. No backup was created.','تعذرت قراءة قائمة المقالات. لم تُنشأ نسخة احتياطية.'));}
    return array_map('intval',$ids);
}
function elib_backup_limit_error(){
    return new WP_Error('elib_limit',elib_t('This backup format supports up to 10,000 articles and 2,000 folders in total. No incomplete backup was created. For larger libraries use a full WordPress database and uploads backup.','يدعم تنسيق النسخة الحالي حتى 10000 مقال و2000 مجلد إجمالًا. لم تُنشأ نسخة ناقصة. للمكتبات الأكبر استخدم نسخة كاملة لقاعدة بيانات ووردبريس وملفات الوسائط.'));
}
function elib_backup_size_error(){
    return new WP_Error('elib_size',elib_t('Library data exceeds the limit of this backup format. No incomplete backup was created. Use a full WordPress database and uploads backup.','تجاوزت بيانات المكتبة حد هذا التنسيق. لم تُنشأ نسخة ناقصة. استخدم نسخة كاملة لقاعدة بيانات ووردبريس وملفات الوسائط.'));
}
function elib_backup_payload($json_limit=30*MB_IN_BYTES) {
    global $wpdb;
    // Fail early on unsupported legacy sizes, before loading article bodies.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
    $counts=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS total, COALESCE(MAX(ID),0) AS high FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','pending','private','future','trash')",'elib_article'));
    if(!$counts||$wpdb->last_error){return new WP_Error('elib_backup_query',elib_t('Could not count articles. No backup was created.','تعذر إحصاء المقالات. لم تُنشأ نسخة احتياطية.'));}
    if((int)$counts->total>10000){return elib_backup_limit_error();}
    $folders = get_terms( array( 'taxonomy' => 'elib_folder', 'hide_empty' => false, 'hierarchical'=>false, 'number'=>2001 ) );
    if ( is_wp_error( $folders ) ) { return $folders; }
    if(count($folders)>2000){return elib_backup_limit_error();}
    $data = array( 'format' => 'easy-library-backup-v1', 'created_utc' => gmdate( 'c' ), 'origin' => home_url( '/' ),
        'settings' => array(), 'folders' => array(), 'articles' => array(), 'media' => array() );
    foreach ( elib_backup_settings_keys() as $key ) { $data['settings'][$key] = get_option( $key, null ); }
    $page_id=absint(get_option('elib_library_page',0));
    $data['settings']['library_page_path']=$page_id && get_post_type($page_id)==='page' ? get_page_uri($page_id) : '';
    $all_tags = get_terms( array( 'taxonomy' => 'elib_tag', 'hide_empty' => false ) );
    if ( is_wp_error( $all_tags ) ) { return $all_tags; }
    $data['tags'] = array_map( static function( $term ) { return array( 'name' => $term->name, 'slug' => $term->slug ); }, $all_tags );
    foreach ( $folders as $term ) {
        $data['folders'][] = array( 'id' => (int) $term->term_id, 'parent' => (int) $term->parent,
            'name' => $term->name, 'slug' => $term->slug, 'description' => $term->description,
            'icon' => (string) get_term_meta( $term->term_id, '_elib_icon', true ),
            'order' => (int) get_term_meta( $term->term_id, '_elib_order', true ),
            'library' => (string) get_term_meta( $term->term_id, '_elib_library', true ) );
    }
    $flags=JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES;
    $base=wp_json_encode($data,$flags);
    if(!is_string($base)||strlen($base)>$json_limit){return elib_backup_size_error();}
    $bytes=strlen($base);unset($base);
    $after=0;$high=(int)$counts->high;
    do {
        $ids=elib_backup_article_ids_after($after,$high);
        if(is_wp_error($ids)){return $ids;}
        foreach($ids as $id){
            $after=$id;
            $post=get_post($id);
            if(!$post||$post->post_type!=='elib_article'||!in_array($post->post_status,array('publish','draft','pending','private','future','trash'),true)){
                return new WP_Error('elib_backup_changed',elib_t('The library changed during export. Try again without editing the library.','تغيرت المكتبة أثناء التصدير. أعد المحاولة دون تعديل المكتبة.'));
            }
            $record=elib_backup_article_record($post);
            if(is_wp_error($record)){return $record;}
            $encoded=wp_json_encode($record,$flags);
            if(!is_string($encoded)){return elib_backup_size_error();}
            $bytes+=strlen($encoded)+(empty($data['articles'])?0:1);unset($encoded);
            if($bytes>$json_limit){return elib_backup_size_error();}
            if(count($data['articles'])>=10000){return elib_backup_limit_error();}
            $data['articles'][]=$record;
        }
        // Clear only the local runtime cache when WordPress explicitly supports it.
        if(function_exists('wp_cache_supports')&&wp_cache_supports('flush_runtime')&&function_exists('wp_cache_flush_runtime')){wp_cache_flush_runtime();}
    }while(count($ids)===150);
    if(count($data['articles'])!==(int)$counts->total){return new WP_Error('elib_backup_changed',elib_t('The library changed during export. No backup was created.','تغيرت المكتبة أثناء التصدير. لم تُنشأ نسخة احتياطية.'));}
    // Independent second ID walk, including any new high-water mark, before returning legacy data.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
    $end=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS total, COALESCE(MAX(ID),0) AS high FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','pending','private','future','trash')",'elib_article'));
    if(!$end||$wpdb->last_error||(int)$end->total!==(int)$counts->total||(int)$end->high!==$high){return new WP_Error('elib_backup_changed',elib_t('Article list changed during export. No backup was created.','تغيرت قائمة المقالات أثناء التصدير. لم تُنشأ نسخة احتياطية.'));}
    $after=0;$offset=0;
    do{
        $ids=elib_backup_article_ids_after($after,$high);if(is_wp_error($ids)){return $ids;}
        foreach($ids as $id){if((int)($data['articles'][$offset]['id']??0)!==$id||$id<=$after){return new WP_Error('elib_backup_changed',elib_t('Article identities do not match. No backup was created.','لم تتطابق معرّفات المقالات. لم تُنشأ نسخة احتياطية.'));}$after=$id;$offset++;}
    }while(count($ids)===150);
    if($offset!==count($data['articles'])){return new WP_Error('elib_backup_changed',elib_t('Incomplete article list. No backup was created.','قائمة المقالات غير مكتملة. لم تُنشأ نسخة احتياطية.'));}
    return $data;
}
function elib_backup_article_tags( $id ) {
    $terms = wp_get_post_terms( $id, 'elib_tag' );
    if ( is_wp_error( $terms ) ) { return $terms; }
    return array_map( static function( $term ) { return array( 'name' => $term->name, 'slug' => $term->slug ); }, $terms );
}
/** Identify ONLY existing image files under this site's WordPress uploads folder. */
function elib_backup_find_image( $url ) {
    $uploads = wp_get_upload_dir();
    if ( empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) { return false; }
    $url = html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' );
    $url = strtok( $url, '?#' );
    $base = rtrim( $uploads['baseurl'], '/' ) . '/';
    if ( strpos( $url, $base ) !== 0 ) { return false; }
    $relative = rawurldecode( substr( $url, strlen( $base ) ) );
    if ( strpos( $relative, "\0" ) !== false ) { return false; }
    $root = realpath( $uploads['basedir'] );
    $path = realpath( trailingslashit( $uploads['basedir'] ) . $relative );
    if ( ! $root || ! $path || strpos( $path, $root . DIRECTORY_SEPARATOR ) !== 0 || ! is_file( $path ) || ! is_readable( $path ) ) { return false; }
    $mime = wp_check_filetype( $path )['type'];
    if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), true ) ) { return false; }
    return array( 'path' => $path, 'name' => sanitize_file_name( basename( $relative ) ), 'type' => $mime );
}
function elib_backup_media_map( &$data, $multipart = false ) {
    $urls = array();
    foreach ( $data['articles'] as $article ) {
        $texts = array( $article['content'], $article['featured_url'] );
        foreach ( $article['tabs'] as $tab ) { $texts[] = (string) ( $tab['body'] ?? '' ); }
        foreach ( $texts as $html ) {
            preg_match_all( '~https?://[^\s"\'<>]+~u', (string) $html, $matches );
            foreach ( $matches[0] as $url ) {
                $url = html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );
                $url = rtrim( $url, '.,);' );
                $urls[ $url ] = true;
            }
        }
    }
    $total = 0; $uploads = wp_get_upload_dir();
    foreach ( array_keys( $urls ) as $url ) {
        $image = elib_backup_find_image( $url );
        if ( ! $image ) {
            $path = wp_parse_url( $url, PHP_URL_PATH );
            if ( ! empty( $uploads['baseurl'] ) && strpos( $url, trailingslashit( $uploads['baseurl'] ) ) === 0 && preg_match( '/\.(jpe?g|png|gif|webp|avif|svg|bmp|tiff?)$/i', (string) $path ) ) {
                return new WP_Error( 'elib_missing_image', elib_t( 'Local image missing or unsupported: ', 'صورة محلية مفقودة أو غير مدعومة: ' ) . $url );
            }
            continue;
        }
        $size = filesize( $image['path'] );
        if ( $size === false || $size > 32 * MB_IN_BYTES || (!$multipart && ($total + $size > 95 * MB_IN_BYTES || count($data['media'])>=2000)) || ($multipart && !elib_parts_capacity(array('media'=>count($data['media'])+1))) ) {
            return new WP_Error( 'elib_media_limit', elib_t( 'Media limit exceeded. No incomplete backup was created. If using a single ZIP, try multipart; otherwise keep a full WordPress backup. Image: ', 'تجاوز حد الوسائط. لم تُنشأ نسخة ناقصة. إذا اخترت ZIP واحدًا فجرّب النسخة متعددة الأجزاء؛ وإلا فاحتفظ بنسخة كاملة لووردبريس. الصورة: ' ) . $url );
        }
        $total += $size;
        $safe_name = preg_replace( '/[^a-zA-Z0-9._-]/', '-', $image['name'] );
        if ( strlen( $safe_name ) > 160 || ! preg_match( '/[a-zA-Z0-9]/', pathinfo( $safe_name, PATHINFO_FILENAME ) ) ) { $safe_name = 'image.' . strtolower( pathinfo( $image['path'], PATHINFO_EXTENSION ) ); }
        $filename = 'media/' . sha1( $url ) . '-' . $safe_name;
        $sha=hash_file('sha256',$image['path']);
        if(!$sha){return new WP_Error('elib_media_hash','Could not verify local image.');}
        $data['media'][] = array( 'source' => $url, 'entry' => $filename, 'type' => $image['type'], 'sha256'=>$sha, 'file' => $image['path'] );
    }
}

add_action( 'admin_post_elib_backup_export', 'elib_backup_export' );
function elib_backup_export() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed.', '', array( 'response' => 403 ) ); }
    check_admin_referer( 'elib_backup_export' );
    if(get_option('elib_restore_lock',false)){elib_backup_flash(elib_t('Finish restore or recovery before exporting.','أكمل الاستعادة أو الاسترداد قبل التصدير.'),true);}
    $include_media = ! empty( $_POST['include_media'] );
    $automatic = !empty($_POST['automatic']);
    $multipart = !empty($_POST['multipart']) || ($automatic && class_exists('ZipArchive') && elib_parts_temp_root());
    if($automatic&&!$multipart&&$include_media){elib_backup_flash(elib_t('Images require ZIP and private storage.','تتطلب الصور دعم ZIP وتخزينًا خاصًا.'),true);}
    if(($include_media||$multipart) && !class_exists('ZipArchive')){elib_backup_flash(elib_t('ZIP is unavailable. Uncheck images to export JSON only.','ZIP غير متاح. ألغِ اختيار الصور لتصدير JSON فقط.'),true);}
    if(($include_media||$multipart) && !elib_parts_temp_root()){elib_backup_flash(elib_parts_temp_message(),true);}
    if ($multipart) { elib_job_start($include_media,$automatic); }
    $data = elib_backup_payload(($include_media?30:120)*MB_IN_BYTES);
    if ( is_wp_error( $data ) ) { elib_backup_flash( $data->get_error_message(), true ); }
    $valid = elib_backup_validate( $data );
    if ( is_wp_error( $valid ) ) { elib_backup_flash( $valid->get_error_message(), true ); }
    if ( $include_media && ! class_exists( 'ZipArchive' ) ) { elib_backup_flash( elib_t( 'ZIP is unavailable. Uncheck images to export JSON only.', 'ZIP غير متاح. ألغِ اختيار الصور لتصدير JSON فقط.' ), true ); }
    if ( $include_media ) { $media_result = elib_backup_media_map( $data ); if ( is_wp_error( $media_result ) ) { elib_backup_flash( $media_result->get_error_message(), true ); } }
    $name = 'easy-library-' . gmdate( 'Y-m-d-His' );
    if ( $include_media ) {
        $root=elib_parts_temp_root();
        if(!$root){elib_backup_flash(elib_parts_temp_message(),true);}
        $dir=$root.DIRECTORY_SEPARATOR.'elib-export-'.bin2hex(random_bytes(16));
        if(!elib_parts_make_dir($dir)){elib_backup_flash(elib_parts_temp_message(),true);}
        $tmp=$dir.DIRECTORY_SEPARATOR.'collection.zip';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        register_shutdown_function(static function()use($dir,$tmp){@unlink($tmp);@rmdir($dir);});
        $zip = new ZipArchive();
        if ( ! $tmp || $zip->open( $tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) !== true ) { elib_backup_flash( elib_t( 'Could not create ZIP backup.', 'تعذر إنشاء النسخة ZIP.' ), true ); }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        foreach ( $data['media'] as $media ) { if ( ! $zip->addFile( $media['file'], $media['entry'] ) ) { $zip->close(); @unlink( $tmp ); elib_backup_flash( 'Could not add all images to ZIP.', true ); } }
        // Never leak source server file paths into the portable backup.
        foreach ( $data['media'] as &$media ) { unset( $media['file'] ); } unset( $media );
        $json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        if ( ! is_string( $json ) || strlen( $json ) > 30 * MB_IN_BYTES || ! $zip->addFromString( 'library.json', $json ) ) { $zip->close(); @unlink( $tmp ); elib_backup_flash( 'Backup manifest is too large or could not be written.', true ); }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        if ( ! $zip->close() ) { @unlink( $tmp ); elib_backup_flash( 'Could not finish ZIP.', true ); }
        clearstatcache(true,$tmp);
        $archive_size=filesize($tmp);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        if ($archive_size===false||$archive_size>120*MB_IN_BYTES) { @unlink($tmp); elib_backup_flash(elib_t('ZIP exceeds the restore size limit or could not be read. No incomplete backup was downloaded.','تجاوزت النسخة حد الاستعادة أو تعذرت قراءتها. لم تُنزّل نسخة ناقصة.'),true); }
        $verified=elib_backup_verify_export($tmp,$data,$json);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        if(is_wp_error($verified)){@unlink($tmp);elib_backup_flash($verified->get_error_message(),true);}
        nocache_headers(); header( 'X-Content-Type-Options: nosniff' ); header( 'Content-Type: application/zip' );
        header( 'Content-Disposition: attachment; filename="' . $name . '.zip"' ); header( 'Content-Length: ' . filesize( $tmp ) );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile, WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        readfile( $tmp ); @unlink( $tmp ); exit;
    }
    // JSON fallback includes all text and settings but not embedded media files.
    $data['media'] = array();
    $json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    if ( ! is_string($json) || strlen($json)>120*MB_IN_BYTES ) { elib_backup_flash(elib_t('JSON exceeds the restore limit or could not be encoded.','تجاوز JSON حد الاستعادة أو تعذر ترميزه.'), true); }
    nocache_headers(); header( 'X-Content-Type-Options: nosniff' ); header( 'Content-Type: application/json; charset=UTF-8' );
    header( 'Content-Disposition: attachment; filename="' . $name . '.json"' );
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, already encoded by wp_json_encode; HTML escaping would corrupt the backup.
    echo $json; exit;
}

/** Validate structure BEFORE modifying the WordPress database. */
function elib_backup_validate( $data, $multipart = false ) {
    if ( ! is_array( $data ) || ( $data['format'] ?? '' ) !== 'easy-library-backup-v1' || ! isset( $data['folders'], $data['articles'], $data['settings'] ) || ! is_array( $data['folders'] ) || ! is_array( $data['articles'] ) || ! is_array( $data['settings'] ) ) { return new WP_Error( 'elib_format', 'Invalid OSH Easy Library backup format.' ); }
    if ( !$multipart && (count( $data['folders'] ) > 2000 || count( $data['articles'] ) > 10000) ) { return new WP_Error( 'elib_limit', 'Backup contains too many items.' ); }
    if($multipart&&!elib_parts_capacity(array('articles'=>count($data['articles']),'folders'=>count($data['folders']),'media'=>count((array)($data['media']??array()))))){return elib_parts_resource_error();}
    $ids=elib_backup_validate_folders($data['folders']);if(is_wp_error($ids)){return $ids;}
    $article_ids=array();return elib_backup_validate_articles($data['articles'],$ids,$article_ids);
}
function elib_backup_validate_folders($folders){
    $ids = array(); $parent_map = array();
    foreach ( $folders as $term ) {
        if ( ! is_array( $term ) || empty( $term['id'] ) || ! isset( $term['name'] ) || ! is_string( $term['name'] ) || ! is_numeric( $term['id'] ) ) { return new WP_Error( 'elib_folder', 'Invalid folder entry.' ); }
        $id = (int) $term['id']; if ( $id < 1 || isset( $ids[$id] ) ) { return new WP_Error( 'elib_folder', 'Invalid or duplicate folder IDs.' ); } $ids[$id] = true; $parent_map[$id] = (int) ( $term['parent'] ?? 0 );
    }
    foreach ( $folders as $term ) { if ( ! empty( $term['parent'] ) && ! isset( $ids[ (int) $term['parent'] ] ) ) { return new WP_Error( 'elib_parent', 'Folder parent is missing.' ); } }
    // Mark already validated paths to avoid walking a deep hierarchy repeatedly.
    $done=array();
    foreach($parent_map as $id=>$parent){
        $visited=array();$current=$id;
        while($current&&!isset($done[$current])){
            if(isset($visited[$current])){return new WP_Error('elib_cycle','Invalid cyclic folder hierarchy.');}
            $visited[$current]=true;$current=$parent_map[$current]??0;
        }
        foreach($visited as $node=>$unused){$done[$node]=true;}
    }
    return $ids;
}
/** Caller retains IDs across chunks to catch duplicates spanning different ZIP parts. */
function elib_backup_validate_articles($articles,$ids,&$article_ids){
    foreach ( $articles as $article ) {
        if(is_array($article)&&array_key_exists('id',$article)){
            $id=filter_var($article['id'],FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));
            if($id===false||isset($article_ids[$id])){return new WP_Error('elib_article_id',elib_t('Invalid or duplicate article ID in backup.','معرّف مقال غير صالح أو مكرر في النسخة الاحتياطية.'));}$article_ids[$id]=true;
        }
        if ( ! is_array( $article ) || ! isset( $article['title'], $article['tabs'] ) || ! is_string( $article['title'] ) || ! is_array( $article['tabs'] ) || count( $article['tabs'] ) > 100 ) { return new WP_Error( 'elib_article', 'Invalid article entry.' ); }
        foreach ($article['tabs'] as $tab) {
            if(!is_array($tab)){return new WP_Error('elib_tab','Invalid tab entry.');}
            foreach(array('label','kind','lang','body','source','page_title','meta_description') as $field){if(isset($tab[$field])&&!is_string($tab[$field])){return new WP_Error('elib_tab','Invalid tab field: '.$field);}}
        }
        foreach(array('slug','content','excerpt','summary','status','date','password','featured_url','unfiled_library') as $field){if(isset($article[$field])&&!is_string($article[$field])){return new WP_Error('elib_article','Invalid article field: '.$field);}}
        foreach ( (array) ( $article['folders'] ?? array() ) as $id ) { if ( ! is_numeric($id) || ! isset( $ids[ (int) $id ] ) ) { return new WP_Error( 'elib_parent', 'Article folder is missing.' ); } }
    }
    return true;
}
/** Never extract paths from a ZIP onto the server: read specifically named media entries only. */
function elib_backup_load( $filepath, $name ) {
    if ( preg_match( '/\.json$/i', $name ) ) {
        $json = file_get_contents( $filepath );
        return array( 'data' => json_decode( $json, true, 50 ), 'zip' => null );
    }
    if ( ! preg_match( '/\.zip$/i', $name ) || ! class_exists( 'ZipArchive' ) ) { return new WP_Error( 'elib_file', 'Use a JSON file or a ZIP file (ZIP support is required).' ); }
    $zip = new ZipArchive();
    if ( $zip->open( $filepath ) !== true ) { return new WP_Error( 'elib_zip', 'Cannot open ZIP backup.' ); }
    if ( $zip->numFiles > 2001 ) { $zip->close(); return new WP_Error( 'elib_zip', 'Too many ZIP entries.' ); }
    $seen=array();
    for($i=0;$i<$zip->numFiles;$i++){
        $entry=$zip->getNameIndex($i);
        if(!is_string($entry)||isset($seen[$entry])||($entry!=='library.json'&&!preg_match('~^media/[a-f0-9]{40}-[a-zA-Z0-9._-]{1,160}$~',$entry))){$zip->close();return new WP_Error('elib_zip','Invalid or duplicate ZIP entry.');}
        $seen[$entry]=true;
    }
    $json_stat = $zip->statName( 'library.json' );
    if ( ! $json_stat || $json_stat['size'] > 30 * MB_IN_BYTES ) { $zip->close(); return new WP_Error( 'elib_zip', 'Backup manifest is too large.' ); }
    $json = $zip->getFromName( 'library.json' );
    if ( ! is_string( $json ) ) { $zip->close(); return new WP_Error( 'elib_zip', 'Missing library.json.' ); }
    return array( 'data' => json_decode( $json, true, 50 ), 'zip' => $zip );
}
/** Reject extra or missing ZIP members before any restore writes. */
function elib_backup_zip_inventory($data, $zip) {
    $media = $data['media'] ?? array();
    if (!is_array($media) || ($zip instanceof ELIB_Parts_Reader ? !elib_parts_capacity(array('media'=>count($media))) : count($media)>2000)) {return new WP_Error('elib_media',elib_t('Invalid media manifest.','قائمة ملفات الوسائط غير صالحة.'));}
    $expected=array('library.json'=>true);
    foreach($media as $item){
        $entry=is_array($item)?($item['entry']??null):null;
        if(!is_string($entry)||!preg_match('~^media/[a-f0-9]{40}-[a-zA-Z0-9._-]{1,160}$~',$entry)||isset($expected[$entry])){return new WP_Error('elib_media',elib_t('Invalid or duplicate media entry.','ملف وسائط غير صالح أو مكرر.'));}
        $expected[$entry]=true;
    }
    if($zip->numFiles!==count($expected)){return new WP_Error('elib_media',elib_t('The ZIP and its media manifest do not match.','ملفات ZIP لا تتطابق مع قائمة الوسائط.'));}
    for($i=0;$i<$zip->numFiles;$i++){
        $entry=$zip->getNameIndex($i);
        if(!is_string($entry)||!isset($expected[$entry])){return new WP_Error('elib_media',elib_t('Unexpected or duplicate file in the ZIP.','ملف غير متوقع أو مكرر داخل ZIP.'));}
        unset($expected[$entry]);
    }
    return !$expected?true:new WP_Error('elib_media',elib_t('A file is missing from the ZIP.','يوجد ملف مفقود من ZIP.'));
}
/** Check the completed archive, not just the original source images. */
function elib_backup_verify_export($path, $data, $json){
    $zip=new ZipArchive();
    if($zip->open($path)!==true){return new WP_Error('elib_zip',elib_t('Cannot reopen the completed ZIP.','تعذر فتح النسخة المضغوطة بعد إنشائها.'));}
    try{
        $inventory=elib_backup_zip_inventory($data,$zip);
        if(is_wp_error($inventory)){return $inventory;}
        $manifest=$zip->getFromName('library.json');
        if(!is_string($manifest)||!hash_equals(hash('sha256',$json),hash('sha256',$manifest))){return new WP_Error('elib_zip',elib_t('Backup manifest verification failed.','فشل التحقق من ملف بيانات النسخة الاحتياطية.'));}
        foreach($data['media'] as $item){
            $stream=$zip->getStream($item['entry']);
            if(!is_resource($stream)){return new WP_Error('elib_media',elib_t('Could not read an archived image.','تعذرت قراءة صورة داخل النسخة المضغوطة.'));}
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
            $ctx=hash_init('sha256');$bytes=hash_update_stream($ctx,$stream);fclose($stream);
            $stat=$zip->statName($item['entry']);
            if(!$stat||$bytes!==(int)$stat['size']||!hash_equals($item['sha256'],hash_final($ctx))){return new WP_Error('elib_media',elib_t('An image changed or was damaged while creating the backup. Try again.','تغيّرت صورة أو تلفت أثناء إنشاء النسخة الاحتياطية. حاول مرة أخرى.'));}
        }
        return true;
    }finally{$zip->close();}
}
function elib_backup_restore_media( $data, $zip, &$created, $validate_only = false, $inventory_checked = false ) {
    $replacements = array();
    if ($zip && !$inventory_checked) {
        $inventory = elib_backup_zip_inventory($data, $zip);
        if (is_wp_error($inventory)) { return $inventory; }
    }
    if (isset($data['media']) && !is_array($data['media'])) {return new WP_Error('elib_media','Invalid media manifest.');}
    if ( empty( $data['media'] ) ) { return $replacements; }
    if ( ! $zip || ! is_array( $data['media'] ) ) { return new WP_Error( 'elib_media', 'Media manifest requires a ZIP archive.' ); }
    if ( ($zip instanceof ELIB_Parts_Reader ? !elib_parts_capacity(array('media'=>count($data['media']))) : count($data['media'])>2000) ) { return new WP_Error( 'elib_limit', 'Too many media entries.' ); }
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $total = 0; $seen_sources=array(); $seen_entries=array();
    foreach ( $data['media'] as $item ) {
        if ( ! is_array( $item ) || empty( $item['source'] ) || !is_string($item['source']) || empty( $item['entry'] ) || !is_string($item['entry']) || !isset($item['type']) || !is_string($item['type']) || ! preg_match( '~^media/[a-f0-9]{40}-[a-zA-Z0-9._-]{1,160}$~', $item['entry'] ) ) { return new WP_Error( 'elib_media', 'Invalid media entry.' ); }
        if(isset($seen_sources[$item['source']])||isset($seen_entries[$item['entry']])){return new WP_Error('elib_media','Duplicate media mapping.');}
        $seen_sources[$item['source']]=true;$seen_entries[$item['entry']]=true;
        if($zip instanceof ELIB_Parts_Reader && !isset($item['sha256'])){return new WP_Error('elib_media','Missing image checksum.');}
        if(isset($item['sha256'])&&(!is_string($item['sha256'])||!preg_match('/^[a-f0-9]{64}$/',$item['sha256']))){return new WP_Error('elib_media','Invalid image checksum.');}
        $stat = $zip->statName( $item['entry'] );
        if ( ! $stat || $stat['size'] < 1 || $stat['size'] > 32 * MB_IN_BYTES ) { return new WP_Error( 'elib_media', 'Missing or oversized media file.' ); }
        $total += $stat['size']; if ( !($zip instanceof ELIB_Parts_Reader) && $total > 95 * MB_IN_BYTES ) { return new WP_Error( 'elib_media', 'Media archive is too large.' ); }
        if(!elib_parts_room(4.0*$stat['size'])){if($zip instanceof ELIB_Parts_Reader){elib_parts_resource_fail();}return elib_parts_resource_error();}
        $content = $zip->getFromName( $item['entry'] );
        if ( ! is_string( $content ) || strlen($content)!==(int)$stat['size'] ) { return new WP_Error( 'elib_media', 'Media could not be read completely.' ); }
        if(isset($item['sha256'])&&!hash_equals($item['sha256'],hash('sha256',$content))){return new WP_Error('elib_media','Image checksum mismatch. The backup may be damaged.');}
        $image_info = function_exists( 'getimagesizefromstring' ) ? @getimagesizefromstring( $content ) : false;
        if ( ! $image_info || empty( $image_info['mime'] ) || $image_info['mime'] !== $item['type'] ) { return new WP_Error( 'elib_media', 'Image file contents do not match the declared format.' ); }
        $ext = strtolower( pathinfo( $item['entry'], PATHINFO_EXTENSION ) );
        $mime = wp_check_filetype( 'sample.' . $ext )['type'];
        if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), true ) || $mime !== ( $item['type'] ?? '' ) ) { return new WP_Error( 'elib_media', 'Unsupported image type.' ); }
        if ( $validate_only ) { continue; }
        $filename = sanitize_file_name( substr( basename( $item['entry'] ), 41 ) );
        elib_restore_checkpoint($created, 'media');
        $upload = wp_upload_bits( $filename, null, $content );
        if ( ! empty( $upload['error'] ) ) { return new WP_Error( 'elib_media', $upload['error'] ); }
        $attachment = wp_insert_attachment( array( 'post_title' => sanitize_text_field( pathinfo( $filename, PATHINFO_FILENAME ) ), 'post_mime_type' => $mime, 'post_status' => 'inherit' ), $upload['file'], 0, true );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        if ( is_wp_error( $attachment ) || ! $attachment ) { @unlink( $upload['file'] ); return new WP_Error( 'elib_media', 'Failed to register image.' ); }
        $created['media'][] = (int) $attachment;
        elib_restore_checkpoint($created, '');
        $metadata = wp_generate_attachment_metadata( $attachment, $upload['file'] );
        if ( $metadata ) { wp_update_attachment_metadata( $attachment, $metadata ); }
        $replacements[(string) $item['source']] = array( 'url' => wp_get_attachment_url( $attachment ), 'id' => $attachment );
    }
    return $replacements;
}
function elib_restore_registries($data) {
    $saved_palettes = elib_clean_saved_palettes($data['settings']['elib_saved_palettes'] ?? array());
    $restore_palettes=elib_builtin_palettes()+$saved_palettes;
    $library_registry = elib_clean_library_registry( $data['settings']['elib_libraries'] ?? array(), $restore_palettes );
    return array($saved_palettes,$restore_palettes,$library_registry);
}
function elib_restore_folders($data,&$created,&$old_to_new,$library_registry) {
    $pending = $data['folders'];
    // Build hierarchy in parent-before-child order, including when input is unordered.
    while ( $pending ) {
        $progress = false;
        foreach ( $pending as $index => $item ) {
            $parent_id = (int) ( $item['parent'] ?? 0 );
            if ( $parent_id && ! isset( $old_to_new[$parent_id] ) ) { continue; }
            elib_restore_checkpoint($created, 'folders');
            $result = wp_insert_term( sanitize_text_field( $item['name'] ), 'elib_folder', array(
                'parent' => $parent_id ? $old_to_new[$parent_id] : 0,
                'slug' => sanitize_title( $item['slug'] ?? $item['name'] ),
                'description' => sanitize_textarea_field( $item['description'] ?? '' ) ) );
            if ( is_wp_error( $result ) ) { return $result; }
            $new_id = (int) $result['term_id']; $created['folders'][] = $new_id; elib_restore_checkpoint($created, ''); $old_to_new[ (int) $item['id'] ] = $new_id;
            update_term_meta( $new_id, '_elib_icon', sanitize_text_field( $item['icon'] ?? '' ) );
            update_term_meta( $new_id, '_elib_order', (int) ( $item['order'] ?? 0 ) );
            $lib = $item['library'] ?? '';
            if ( is_string($lib) && ( $lib === 'default' || isset( $library_registry[$lib] ) ) ) { update_term_meta( $new_id, '_elib_library', $lib ); }
            unset( $pending[$index] ); $progress = true;
        }
        if ( ! $progress ) { return new WP_Error( 'elib_cycle', 'Invalid cyclic folder hierarchy.' ); }
    }
    return true;
}
function elib_restore_tags($data,&$created) {
    foreach ( (array) ( $data['tags'] ?? array() ) as $tag ) {
        if ( ! is_array( $tag ) || empty( $tag['name'] ) ) { continue; }
        $name = sanitize_text_field( $tag['name'] ); $slug = sanitize_title( $tag['slug'] ?? $name );
        if ( get_term_by( 'slug', $slug, 'elib_tag' ) ) { continue; }
        elib_restore_checkpoint($created, 'tags');
        $result = wp_insert_term( $name, 'elib_tag', array( 'slug' => $slug ) );
        if ( is_wp_error( $result ) ) { return $result; }
        $created['tags'][] = (int) $result['term_id'];
        elib_restore_checkpoint($created, '');
    }
    return true;
}
/** Normalize portable content exactly as the restore writer does. */
function elib_restore_article_content($article,$url_pairs){
    $tabs = array();
    foreach ( $article['tabs'] as $tab ) {
        if ( ! is_array( $tab ) ) { continue; }
        $tabs[] = array( 'label' => sanitize_text_field( $tab['label'] ?? '' ),
            'kind' => ( $tab['kind'] ?? '' ) === 'translation' ? 'translation' : 'content',
            'lang' => sanitize_text_field( $tab['lang'] ?? '' ),
            'body' => wp_kses_post( strtr( (string) ( $tab['body'] ?? '' ), $url_pairs ) ),
            'source' => sanitize_text_field( $tab['source'] ?? '' ),
            'page_title' => sanitize_text_field( $tab['page_title'] ?? '' ),
            'meta_description' => sanitize_text_field( $tab['meta_description'] ?? '' ) );
    }
    if (array_key_exists('content',$article)) { $body = wp_kses_post(strtr((string)$article['content'],$url_pairs)); } else { $body = ''; foreach ( $tabs as $tab ) { $body .= '<h2>' . esc_html( $tab['label'] ) . '</h2>' . $tab['body'] . "\n"; } }
    $summary = sanitize_textarea_field( $article['summary'] ?? '' );
    return array($tabs,$body,$summary);
}
function elib_restore_articles($data,&$created,$old_to_new,$image_map,$library_registry) {
    $url_pairs=array(); foreach($image_map as $old=>$media){$url_pairs[$old]=$media['url'];}
    $count = 0;
    foreach ( $data['articles'] as $article ) {
        $status = sanitize_key( $article['status'] ?? 'draft' );
        if ( ! in_array( $status, array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ), true ) ) { $status = 'draft'; }
        list($tabs,$body,$summary)=elib_restore_article_content($article,$url_pairs);
        elib_restore_checkpoint($created, 'articles');
        $id = wp_insert_post( array( 'post_type' => 'elib_article', 'post_status' => $status,
            'post_password' => is_string($article['password'] ?? null) ? wp_slash($article['password']) : '',
            'post_author' => get_current_user_id(), 'post_title' => wp_slash(sanitize_text_field( $article['title'] )),
            'post_name' => sanitize_title( $article['slug'] ?? $article['title'] ),
            'post_content' => wp_slash( $body ), 'post_excerpt' => wp_slash( wp_kses_post(strtr($article['excerpt'] ?? $summary,$url_pairs)) ),
            'post_date' => sanitize_text_field( $article['date'] ?? current_time( 'mysql' ) ),
            'menu_order' => (int) ( $article['order'] ?? 0 ) ), true );
        if ( is_wp_error( $id ) ) { return $id; }
        if ( ! $id ) { return new WP_Error( 'elib_article', 'Article could not be created.' ); }
        $created['articles'][] = (int) $id;
        elib_restore_checkpoint($created, '');
        update_post_meta( $id, '_elib_tabs', wp_slash( $tabs ) );
        update_post_meta( $id, '_elib_summary', wp_slash($summary) );
        if(get_post_meta($id,'_elib_tabs',true)!==$tabs||(string)get_post_meta($id,'_elib_summary',true)!==$summary){return new WP_Error('elib_restore_meta','Could not store all restored article metadata.');}
        $lib = $article['unfiled_library'] ?? '';
        if ( is_string($lib) && ( $lib === 'default' || isset($library_registry[$lib]) ) ) { update_post_meta($id,'_elib_unfiled_library',$lib); }
        if ( ! empty( $article['seo'] ) && is_array( $article['seo'] ) ) {
            $seo = $article['seo'];
            if ( ! empty( $seo['title'] ) ) { update_post_meta( $id, 'rank_math_title', wp_slash(sanitize_text_field( $seo['title'] )) ); }
            if ( ! empty( $seo['description'] ) ) { update_post_meta( $id, 'rank_math_description', wp_slash(sanitize_text_field( $seo['description'] )) ); }
            if ( ! empty( $seo['robots'] ) && is_array( $seo['robots'] ) ) {
                $allowed = array( 'index', 'noindex', 'follow', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' );
                update_post_meta( $id, 'rank_math_robots', array_values( array_intersect( array_map( 'sanitize_key', $seo['robots'] ), $allowed ) ) );
            }
        }
        $ids = array(); foreach ( (array) ( $article['folders'] ?? array() ) as $old ) { if ( isset( $old_to_new[(int) $old] ) ) { $ids[] = $old_to_new[(int) $old]; } }
        if ( $ids ) { $result = wp_set_object_terms( $id, $ids, 'elib_folder' ); if ( is_wp_error( $result ) ) { return $result; } }
        foreach ( (array) ( $article['old_slugs'] ?? array() ) as $old_slug ) { if ( is_string( $old_slug ) && sanitize_title( $old_slug ) !== '' ) { add_post_meta( $id, '_elib_old_slug', sanitize_title( $old_slug ) ); } }
        $tag_ids = array();
        foreach ( (array) ( $article['tags'] ?? array() ) as $tag ) {
            if ( ! is_array( $tag ) || empty( $tag['name'] ) ) { continue; }
            $name = sanitize_text_field( $tag['name'] ); $slug = sanitize_title( $tag['slug'] ?? $name );
            $existing = get_term_by( 'slug', $slug, 'elib_tag' );
            if ( $existing ) { $tag_ids[] = (int) $existing->term_id; continue; }
            elib_restore_checkpoint($created, 'tags');
            $tag_result = wp_insert_term( $name, 'elib_tag', array( 'slug' => $slug ) );
            if ( is_wp_error( $tag_result ) ) { return $tag_result; }
            $tag_ids[] = (int) $tag_result['term_id']; $created['tags'][] = (int) $tag_result['term_id']; elib_restore_checkpoint($created, '');
        }
        if ( $tag_ids ) { $result = wp_set_object_terms( $id, $tag_ids, 'elib_tag' ); if ( is_wp_error( $result ) ) { return $result; } }
        $featured = (string) ( $article['featured_url'] ?? '' );
        if ( isset( $image_map[$featured] ) ) { set_post_thumbnail( $id, $image_map[$featured]['id'] ); if((int)get_post_thumbnail_id($id)!==(int)$image_map[$featured]['id']){return new WP_Error('elib_restore_image','Could not restore featured image.');} }
        if ( function_exists( 'elib_search_index_article' ) ) { elib_search_index_article( $id ); }
        ++$count;
    }
    return $count;
}
/** Post-restore readback. Compare normalized content and remapped relationships,
 * not raw source IDs/URLs. A discrepancy prevents a success result. */
function elib_restore_verify_error($kind,$id,$field){
    return new WP_Error('elib_restore_verify',sprintf(elib_t('Restore verification failed: %1$s %2$s (%3$s).','فشل التحقق من الاستعادة: %1$s %2$s (%3$s).'),$kind,$id,$field));
}
function elib_restore_verify_records($kind,$records,$created,$folders,$images,$offset=0){
    $pairs=array();foreach($images as $old=>$item){$pairs[$old]=$item['url'];}
    $tabs_count=0;$registry=null;
    foreach($records as $i=>$r){
        $source=(string)($r['id']??$r['slug']??$r['entry']??($offset+$i+1));
        if($kind==='articles'){
            $id=$created['articles'][$offset+$i]??0;$post=$id?get_post($id):null;
            if(!$post||$post->post_type!=='elib_article'){return elib_restore_verify_error($kind,$source,'record');}
            list($tabs,$body,$summary)=elib_restore_article_content($r,$pairs);
            $expected=array('title'=>sanitize_text_field($r['title']),'content'=>$body,'excerpt'=>wp_kses_post(strtr($r['excerpt']??$summary,$pairs)),'summary'=>$summary,'tabs'=>$tabs,'order'=>(int)($r['order']??0),'password'=>(string)($r['password']??''));
            $actual=array('title'=>$post->post_title,'content'=>$post->post_content,'excerpt'=>$post->post_excerpt,'summary'=>(string)get_post_meta($id,'_elib_summary',true),'tabs'=>get_post_meta($id,'_elib_tabs',true),'order'=>(int)$post->menu_order,'password'=>$post->post_password);
            foreach($expected as $field=>$value){if($actual[$field]!==$value){return elib_restore_verify_error($kind,$source,$field);}}
            // WordPress may transition publish/future based on the destination clock.
            $status=sanitize_key($r['status']??'draft');if(!in_array($status,array('publish','draft','pending','private','future','trash'),true)){$status='draft';}
            if($post->post_status!==$status&&!(in_array($status,array('publish','future'),true)&&in_array($post->post_status,array('publish','future'),true))){return elib_restore_verify_error($kind,$source,'status');}
            $expected_ids=array();foreach((array)($r['folders']??array()) as $old){if(!isset($folders[(int)$old])){return elib_restore_verify_error($kind,$source,'folder mapping');}$expected_ids[]=(int)$folders[(int)$old];}
            $actual_ids=wp_get_object_terms($id,'elib_folder',array('fields'=>'ids'));if(is_wp_error($actual_ids)){return $actual_ids;}
            $expected_ids=array_values(array_unique($expected_ids));$actual_ids=array_values(array_unique(array_map('intval',$actual_ids)));sort($expected_ids);sort($actual_ids);
            if($expected_ids!==$actual_ids){return elib_restore_verify_error($kind,$source,'folders');}
            $expected_tags=array();foreach((array)($r['tags']??array()) as $tag){if(is_array($tag)&&!empty($tag['name'])){$expected_tags[]=sanitize_title($tag['slug']??$tag['name']);}}
            $actual_tags=wp_get_object_terms($id,'elib_tag',array('fields'=>'slugs'));if(is_wp_error($actual_tags)){return $actual_tags;}
            $expected_tags=array_values(array_unique($expected_tags));$actual_tags=array_values(array_unique($actual_tags));sort($expected_tags);sort($actual_tags);
            if($expected_tags!==$actual_tags){return elib_restore_verify_error($kind,$source,'tags');}
            $featured=(string)($r['featured_url']??'');if(isset($images[$featured])&&(int)get_post_thumbnail_id($id)!==(int)$images[$featured]['id']){return elib_restore_verify_error($kind,$source,'featured image');}
            if(array_key_exists('old_slugs',$r)){
                $expected_slugs=array();foreach((array)$r['old_slugs'] as $slug){if(is_string($slug)&&sanitize_title($slug)!==''){$expected_slugs[]=sanitize_title($slug);}}
                $actual_slugs=get_post_meta($id,'_elib_old_slug',false);if($expected_slugs!==$actual_slugs){return elib_restore_verify_error($kind,$source,'old URLs');}
            }
            if(isset($r['seo'])&&is_array($r['seo'])){
                foreach(array('title'=>'rank_math_title','description'=>'rank_math_description') as $field=>$meta_key){
                    if(!empty($r['seo'][$field])&&(string)get_post_meta($id,$meta_key,true)!==sanitize_text_field($r['seo'][$field])){return elib_restore_verify_error($kind,$source,'SEO '.$field);}
                }
                if(!empty($r['seo']['robots'])&&is_array($r['seo']['robots'])){
                    $expected_robots=array_values(array_intersect(array_map('sanitize_key',$r['seo']['robots']),array('index','noindex','follow','nofollow','noarchive','nosnippet','noimageindex')));
                    if(get_post_meta($id,'rank_math_robots',true)!==$expected_robots){return elib_restore_verify_error($kind,$source,'SEO robots');}
                }
            }
            if(!empty($r['unfiled_library'])&&$registry===null){$registry=(array)get_option('elib_libraries',array());}
            if(array_key_exists('unfiled_library',$r)&&is_string($r['unfiled_library'])&&$r['unfiled_library']!==''&&($r['unfiled_library']==='default'||isset($registry[$r['unfiled_library']]))&&(string)get_post_meta($id,'_elib_unfiled_library',true)!==$r['unfiled_library']){return elib_restore_verify_error($kind,$source,'library assignment');}
            $tabs_count+=count($tabs);
        }elseif($kind==='folders'){
            $id=$folders[(int)$r['id']]??0;$term=$id?get_term($id,'elib_folder'):null;$parent=(int)($r['parent']??0);
            if(!$term||is_wp_error($term)||($parent&&!isset($folders[$parent]))||(int)$term->parent!==($parent?(int)$folders[$parent]:0)||$term->name!==sanitize_text_field($r['name'])||(int)get_term_meta($id,'_elib_order',true)!==(int)($r['order']??0)||(string)get_term_meta($id,'_elib_icon',true)!==sanitize_text_field($r['icon']??'')){return elib_restore_verify_error($kind,$source,'record / hierarchy');}
            if(array_key_exists('description',$r)&&$term->description!==sanitize_textarea_field($r['description']??'')){return elib_restore_verify_error($kind,$source,'description');}
            if(!empty($r['library'])&&$registry===null){$registry=(array)get_option('elib_libraries',array());}
            if(!empty($r['library'])&&is_string($r['library'])&&($r['library']==='default'||isset($registry[$r['library']]))&&(string)get_term_meta($id,'_elib_library',true)!==$r['library']){return elib_restore_verify_error($kind,$source,'library assignment');}
        }elseif($kind==='tags'){
            if(!is_array($r)||empty($r['name'])){return elib_restore_verify_error($kind,$source,'record');}
            $term=get_term_by('slug',sanitize_title($r['slug']??$r['name']),'elib_tag');if(!$term||is_wp_error($term)||$term->name!==sanitize_text_field($r['name'])){return elib_restore_verify_error($kind,$source,'record');}
        }elseif($kind==='media'){
            $id=$images[$r['source']]['id']??0;
            $path=$id?(function_exists('wp_get_original_image_path')?wp_get_original_image_path($id):get_attached_file($id)):false;
            if(!$path||!is_file($path)||!is_readable($path)||(!empty($r['sha256'])&&!hash_equals($r['sha256'],(string)hash_file('sha256',$path)))){return elib_restore_verify_error($kind,$source,'image file');}
        }else{return elib_restore_verify_error($kind,$source,'unknown type');}
    }
    return $tabs_count;
}
function elib_restore_report_ui($report){
    if(!is_array($report)){return;}
    echo '<div class="notice notice-success inline"><p><strong>'.esc_html(elib_t('Post-restore content checks passed','نجحت مطابقة المحتوى بعد الاستعادة')).'</strong></p><p>'.esc_html(sprintf(elib_t('Checked: %1$d articles, %2$d tabs, %3$d folders, %4$d tags and %5$d archived images.','تم التحقق من: %1$d مقال، و%2$d تبويب، و%3$d مجلد، و%4$d وسم، و%5$d صورة مضمنة في النسخة.'),$report['articles'],$report['tabs'],$report['folders'],$report['tags'],$report['media'])).'</p><p>'.esc_html(elib_t('Checks cover normalized text, tabs, relationships, and archived image files; settings, URL conflicts, and external media still require review. For partial recovery these counts refer only to the recovered archive.','تشمل المطابقة النصوص والتبويبات بعد التنقية والعلاقات وملفات الصور المضمنة؛ راجع الإعدادات وتعارض الروابط والوسائط الخارجية. في الاسترداد الجزئي تخص الأعداد النسخة المستردة فقط.')).'</p>';
    if(!empty($report['settings_checked'])){echo '<p>'.esc_html(elib_t('Restored portable setting values were checked again before completion. Destination conflicts and missing linked pages are excluded.','تمت مطابقة قيم الإعدادات القابلة للاستعادة مرة أخرى قبل الاكتمال. لا تشمل المطابقة تعارضات الموقع الجديد والصفحات المرتبطة المفقودة.')).'</p>';}
    echo '</div>';
}
/** WP options can round-trip scalar types as strings. Compare their stored
 * representation, while arrays must match exactly. */
function elib_restore_option_equal($actual,$expected){
    if($actual===$expected){return true;}
    if(is_scalar($actual)&&is_scalar($expected)){return (string)$actual===(string)$expected;}
    return false;
}
function elib_restore_store_setting($key,$value,$verify_only=false){
    if(!$verify_only){update_option($key,$value);}
    $actual=get_option($key,new stdClass());
    if(!elib_restore_option_equal($actual,$value)){return elib_restore_verify_error('settings',$key,'stored value');}
    return true;
}
/** Sanitize all portable appearance fields; never execute imported markup or CSS. */
function elib_clean_backup_appearance($raw,$palettes,$legacy_settings=array()){
    $raw=is_array($raw)?$raw:array();
    $raw_colors=is_array($raw['colors']??null)?$raw['colors']:array();
    $raw_tools=is_array($raw['tools']??null)?$raw['tools']:array();
    $out=array('mode'=>($raw['mode']??'')==='custom'?'custom':'preset','palette'=>'classic','colors'=>array(),'tools'=>array());
    $palette=$raw['palette']??null;
    if(is_string($palette)&&isset($palettes[$palette])){$out['palette']=$palette;}
    foreach(elib_appearance_keys() as $key=>$unused){
        $candidate=$raw_colors[$key]??null;
        $out['colors'][$key]=is_string($candidate)&&sanitize_hex_color($candidate)?sanitize_hex_color($candidate):elib_builtin_palettes()['classic'][$key];
    }
    foreach(elib_tool_defaults() as $key=>$default){
        $legacy_key=array('listening'=>'elib_enable_listening','featured'=>'elib_show_featured')[$key]??null;
        if($legacy_key && isset($legacy_settings[$legacy_key])){$default=$legacy_settings[$legacy_key];}
        $v=$raw_tools[$key]??$default;
        $out['tools'][$key]=in_array($v,array(1,'1',true),true)?1:0;
    }
    return $out;
}
function elib_restore_settings($data,$saved_palettes,$restore_palettes,$library_registry,$verify_only=false) {
    foreach ( elib_backup_settings_keys() as $key ) {
        if ( ! array_key_exists( $key, $data['settings'] ) ) { continue; }
        $value = $data['settings'][$key];
        if($value===null){continue;}
        if ( $key === 'elib_article_base' ) {
            $base = is_string($value)?sanitize_title($value):'';
            if ( ! preg_match( '/^[a-z0-9-]{2,60}$/', $base ) || in_array( $base, array( 'wp-admin', 'wp-json', 'wp-content', 'feed', 'page', 'category', 'tag', 'author' ), true ) || get_page_by_path( $base ) ) { continue; }
            $r=elib_restore_store_setting($key,$base,$verify_only);if(is_wp_error($r)){return $r;}continue;
        }
        if ( $key === 'elib_legacy_bases' ) { $value = array_values( array_unique( array_filter( array_map( 'sanitize_title', array_filter((array)$value,'is_string') ), static function( $base ) { return preg_match( '/^[a-z0-9-]{2,60}$/', $base ) && ! in_array( $base, array( 'wp-admin','wp-json','wp-content','feed','page','category','tag','author' ), true ) && ! get_page_by_path( $base ); } ) ) ); }
        if ( $key === 'elib_admin_language' ) { $value = $value === 'ar' ? 'ar' : 'en'; }
        if ( $key === 'elib_display_language' ) { $value = is_string($value) && isset( elib_public_languages()[$value] ) ? $value : 'en'; }
        if ( $key === 'elib_sidebar_mode' ) { $value = $value === 'current' ? 'current' : 'all'; }
        if ( $key === 'elib_appearance' ) {
            if(!is_array($value)){continue;}
            $value=elib_clean_backup_appearance($value,$restore_palettes,$data['settings']);
        }
        if (in_array($key,array('elib_show_credit','elib_enable_listening','elib_show_featured'),true) && $value!==null) {
            $value=in_array($value,array(1,'1',true),true)?1:0;
        }
        if ( $key === 'elib_free_palette' ) { $value=is_string($value)&&isset(elib_builtin_palettes()[$value])?$value:''; }
        if ( $key === 'elib_saved_palettes' ) { $value=$saved_palettes; }
        if ( $key === 'elib_libraries' ) { $value = $library_registry; }
        if ( $key === 'elib_page_profiles' ) { $value = elib_clean_page_profiles( $value, $library_registry, $restore_palettes ); }
        // A null source option denotes an absent setting; retain destination defaults.
        if($value===null){continue;}
        $r=elib_restore_store_setting($key,$value,$verify_only);if(is_wp_error($r)){return $r;}
    }
    if ( isset($data['settings']['library_page_path']) && is_string($data['settings']['library_page_path']) ) {
        $path=$data['settings']['library_page_path']; $page=$path ? get_page_by_path($path,OBJECT,'page') : null;
        if (!$path || $page instanceof WP_Post) { $r=elib_restore_store_setting('elib_library_page',$page ? $page->ID : 0,$verify_only);if(is_wp_error($r)){return $r;} }
    }
    if(!$verify_only){elib_register_content(); flush_rewrite_rules( false );}
    return elib_restore_store_setting('elib_rewrite_version',ELIB_VERSION,$verify_only);
}
function elib_backup_import_payload_inner($data,$zip,&$created) {
    $valid=elib_backup_validate($data); if(is_wp_error($valid)){return $valid;}
    if(!elib_backup_empty()){return new WP_Error('elib_not_empty','Restore requires an empty library.');}
    $image_map=elib_backup_restore_media($data,$zip,$created); if(is_wp_error($image_map)){return $image_map;}
    list($saved_palettes,$restore_palettes,$library_registry)=elib_restore_registries($data);
    $old_to_new=array();
    $r=elib_restore_folders($data,$created,$old_to_new,$library_registry);if(is_wp_error($r)){return $r;}
    $r=elib_restore_tags($data,$created);if(is_wp_error($r)){return $r;}
    $count=elib_restore_articles($data,$created,$old_to_new,$image_map,$library_registry);if(is_wp_error($count)){return $count;}
    $r=elib_restore_settings($data,$saved_palettes,$restore_palettes,$library_registry);if(is_wp_error($r)){return $r;}
    $report=array('tabs'=>0);foreach(array('folders','tags','articles','media') as $kind){$records=(array)($data[$kind]??array());$r=elib_restore_verify_records($kind,$records,$created,$old_to_new,$image_map);if(is_wp_error($r)){return $r;}$report[$kind]=count($records);$report['tabs']+=$r;}
    elib_restore_job_check_counts($created);
    $r=elib_restore_settings($data,$saved_palettes,$restore_palettes,$library_registry,true);if(is_wp_error($r)){return $r;}$report['settings_checked']=true;
    // Kept until the outer restore commits; never show a success report on rollback.
    $j=get_option('elib_restore_journal',false);$j['verified_report']=$report;elib_restore_write_journal($j);
    return $count;
}
/** A durable journal with conservative recovery. Never guess which objects to delete. */
function elib_restore_setting_keys() {
    return array_merge(elib_backup_settings_keys(),array('elib_library_page','elib_rewrite_version'));
}
function elib_restore_journal_valid($j) {
    if (!is_array($j) || ($j['version'] ?? 0)!==1 || !in_array($j['state'] ?? '',array('running','rollback','committed'),true) || !in_array($j['pending'] ?? null,array('','media','articles','folders','tags'),true) || !is_array($j['created'] ?? null) || !is_array($j['previous'] ?? null)) {return false;}
    foreach(array('articles','folders','tags','media') as $type){
        if(!isset($j['created'][$type]) || !is_array($j['created'][$type])){return false;}
        foreach($j['created'][$type] as $id){if(!is_int($id)||$id<1){return false;}}
    }
    foreach(elib_restore_setting_keys() as $key){
        if(!isset($j['previous'][$key])||!is_array($j['previous'][$key])||!is_bool($j['previous'][$key]['exists'] ?? null)||!array_key_exists('value',$j['previous'][$key])){return false;}
    }
    return true;
}
function elib_restore_write_journal($j) {
    update_option('elib_restore_journal',$j,false);
    if(get_option('elib_restore_journal',false)!==$j){throw new RuntimeException('Restore journal could not be saved.');}
}
/** Progressive writes keep only the current batch's appended IDs in a separate
 * non-autoloaded option. The main journal is consolidated at batch commit.
 * Missing/mismatched checkpoints fail closed; never guess IDs for rollback. */
function elib_restore_batch_option(){return 'elib_restore_batch_checkpoint';}
function elib_restore_batch_clear(){
    delete_option(elib_restore_batch_option());
    if(get_option(elib_restore_batch_option(),false)!==false){throw new RuntimeException('Restore batch checkpoint could not be cleared.');}
}
function elib_restore_batch_write($b){
    update_option(elib_restore_batch_option(),$b,false);
    if(get_option(elib_restore_batch_option(),false)!==$b){throw new RuntimeException('Restore batch checkpoint could not be saved.');}
}
function elib_restore_batch_begin($j){
    $b=array('version'=>1,'set'=>$j['job']['set'],'seq'=>$j['job']['seq'],'pending'=>'','base_counts'=>array(),'delta'=>array());
    foreach($j['created'] as $kind=>$ids){$b['base_counts'][$kind]=count($ids);$b['delta'][$kind]=array();}
    elib_restore_batch_write($b);
    $GLOBALS['elib_restore_batch_context']=$b;
}
function elib_restore_read_journal(){
    $j=get_option('elib_restore_journal',false);
    if(!elib_restore_journal_valid($j)){return false;}
    if($j['state']!=='running'||empty($j['job']['checkpoint_v2'])||empty($j['job']['inflight'])){return $j;}
    $b=get_option(elib_restore_batch_option(),false);
    if(!is_array($b)||($b['version']??0)!==1||($b['set']??null)!==$j['job']['set']||($b['seq']??null)!==$j['job']['seq']||!in_array($b['pending']??null,array('','media','articles','folders','tags'),true)||!is_array($b['base_counts']??null)||!is_array($b['delta']??null)){return false;}
    foreach(array('articles','folders','tags','media') as $kind){
        if(($b['base_counts'][$kind]??null)!==count($j['created'][$kind])||!is_array($b['delta'][$kind]??null)){return false;}
        foreach($b['delta'][$kind] as $id){if(!is_int($id)||$id<1){return false;}$j['created'][$kind][]=$id;}
    }
    $j['pending']=$b['pending'];return $j;
}
function elib_restore_batch_checkpoint($created,$pending){
    $b=$GLOBALS['elib_restore_batch_context'];
    if(!in_array($pending,array('','media','articles','folders','tags'),true)){throw new RuntimeException('Invalid restore checkpoint.');}
    $previous_pending=$b['pending'];$added=array();
    foreach($b['base_counts'] as $kind=>$count){
        if(!isset($created[$kind])||count($created[$kind])<$count){throw new RuntimeException('Restore checkpoint count mismatch.');}
        $delta=array_slice($created[$kind],$count);
        foreach($delta as $id){if(!is_int($id)||$id<1){throw new RuntimeException('Invalid restore checkpoint ID.');}}
        $old=$b['delta'][$kind];if(array_slice($delta,0,count($old))!==$old){throw new RuntimeException('Restore checkpoint changed previously recorded IDs.');}
        $added[$kind]=count($delta)-count($old);$b['delta'][$kind]=$delta;
    }
    if($pending!==''){if($previous_pending!==''||array_sum($added)!==0){throw new RuntimeException('Invalid pre-write checkpoint transition.');}}
    elseif($previous_pending===''||array_sum($added)!==1||($added[$previous_pending]??0)!==1){throw new RuntimeException('Cannot clear a write fence without recording its new ID.');}
    $b['pending']=$pending;elib_restore_batch_write($b);$GLOBALS['elib_restore_batch_context']=$b;
}
function elib_restore_checkpoint($created,$pending) {
    if(isset($GLOBALS['elib_restore_batch_context'])){elib_restore_batch_checkpoint($created,$pending);return;}

    $j=get_option('elib_restore_journal',false);
    if(!elib_restore_journal_valid($j)||$j['state']!=='running'){throw new RuntimeException('Restore journal is unavailable.');}
    $j['created']=$created; $j['pending']=$pending;
    elib_restore_write_journal($j);
}
/** Database connection lock prevents a rollback while a live request is restoring. */
function elib_restore_mutex($release=false) {
    global $wpdb;
    $name='elib_restore_'.substr(hash('sha256',DB_NAME.'|'.$wpdb->prefix),0,40);
    if ($release) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-specific lock must not be cached.
        return (string)$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$name))==='1';
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic connection-specific lock; no WordPress API equivalent.
    return (string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)',$name))==='1';
}
function elib_restore_finish() {
    // Remove the lock first. A committed journal can safely remain after a crash here.
    delete_option('elib_restore_lock');
    if(get_option('elib_restore_lock',false)!==false){return false;}
    delete_option('elib_restore_journal');
    delete_option(elib_restore_batch_option());
    return true;
}
function elib_restore_rollback_recorded($j) {
    if(!elib_restore_journal_valid($j)||$j['pending']!==''||$j['state']==='committed'){return false;}
    $j['state']='rollback'; elib_restore_write_journal($j);
    elib_restore_batch_clear();
    // Check types before deleting; already-absent IDs are safe on a retried rollback.
    foreach(array('articles'=>'elib_article','media'=>'attachment') as $type=>$expected){
        foreach($j['created'][$type] as $id){$post=get_post($id);if($post&&$post->post_type!==$expected){return false;}}
    }
    foreach(array('folders'=>'elib_folder','tags'=>'elib_tag') as $type=>$taxonomy){
        foreach($j['created'][$type] as $id){if(is_wp_error(get_term($id,$taxonomy))){return false;}}
    }
    foreach(array_reverse($j['created']['articles']) as $id){if(get_post($id)&&!wp_delete_post($id,true)){return false;}}
    foreach(array('folders'=>'elib_folder','tags'=>'elib_tag') as $type=>$taxonomy){
        foreach(array_reverse($j['created'][$type]) as $id){if(get_term($id,$taxonomy)){ $r=wp_delete_term($id,$taxonomy);if(is_wp_error($r)||!$r){return false;}}}
    }
    foreach(array_reverse($j['created']['media']) as $id){if(get_post($id)&&!wp_delete_attachment($id,true)){return false;}}
    $missing=new stdClass();
    foreach(elib_restore_setting_keys() as $key){
        $entry=$j['previous'][$key];
        if($entry['exists']){update_option($key,$entry['value']);if(get_option($key,$missing)!==$entry['value']){return false;}}
        else{delete_option($key);if(get_option($key,$missing)!==$missing){return false;}}
    }
    elib_register_content();flush_rewrite_rules(false);
    return elib_restore_finish();
}
function elib_backup_import_payload( $data, $zip ) {
    if(!elib_restore_mutex()){return new WP_Error('elib_locked',elib_t('Restore is busy or the database lock is unavailable.','الاستعادة مشغولة أو قفل قاعدة البيانات غير متاح.'));}
    try {
        if(get_option('elib_restore_lock',false)){return new WP_Error('elib_locked',elib_t('Another restore is running or a previous restore was interrupted.','استعادة أخرى قيد التنفيذ أو توقفت استعادة سابقة.'));}
        if(!elib_backup_empty()){return new WP_Error('elib_not_empty','Restore requires an empty library.');}
        // Preflight before taking a persistent lock or changing any content.
        $valid=elib_backup_validate($data);if(is_wp_error($valid)){return $valid;}
        $created=array('media'=>array(),'folders'=>array(),'articles'=>array(),'tags'=>array());
        $preflight=elib_backup_restore_media($data,$zip,$created,true);if(is_wp_error($preflight)){return $preflight;}
        $missing=new stdClass();$previous=array();
        foreach(elib_restore_setting_keys() as $key){$v=get_option($key,$missing);$previous[$key]=array('exists'=>$v!==$missing,'value'=>$v===$missing?null:$v);}
        // Discard a journal left after a successfully released lock, before creating a new lock.
        delete_option('elib_restore_journal');elib_restore_batch_clear();
        if(get_option('elib_restore_journal',false)!==false){return new WP_Error('elib_restore_journal','Old restore journal could not be cleared.');}
        if(!add_option('elib_restore_lock',time(),'',false)){return new WP_Error('elib_locked','Restore lock unavailable.');}
        elib_restore_write_journal(array('version'=>1,'state'=>'running','pending'=>'','created'=>$created,'previous'=>$previous));
        delete_transient('elib_last_verified_'.get_current_user_id());delete_transient('elib_last_partial_'.get_current_user_id());
        try{$result=elib_backup_import_payload_inner($data,$zip,$created);}
        catch(Throwable $error){$result=new WP_Error('elib_restore',elib_t('Restore failed unexpectedly.','توقفت الاستعادة بصورة غير متوقعة.'));}
        $j=get_option('elib_restore_journal',false);
        if(is_wp_error($result)){
            if(!elib_restore_rollback_recorded($j)){return new WP_Error('elib_restore_cleanup',$result->get_error_message().' '.elib_t('The restore lock was retained for safety. Review recovery options before retrying.','تم الاحتفاظ بقفل الاستعادة للحماية. راجع خيارات الاسترداد قبل إعادة المحاولة.'));}
            return $result;
        }
        if(!elib_restore_journal_valid($j)||$j['pending']!==''){throw new RuntimeException('Invalid restore journal.');}
        $j['state']='committed';elib_restore_write_journal($j);
        if(!elib_restore_finish()){return new WP_Error('elib_restore_finalize',elib_t('Content restored; finish the completed restore from the backup page.','استُعيد المحتوى؛ أنهِ الاستعادة المكتملة من صفحة النسخ الاحتياطي.'));}
        if(isset($j['verified_report'])){set_transient('elib_last_verified_'.get_current_user_id(),$j['verified_report'],DAY_IN_SECONDS);}
        return $result;
    } catch(Throwable $error){return new WP_Error('elib_restore_journal',elib_t('Restore stopped safely. Check the recovery options and keep your full-site backup.','توقفت الاستعادة. راجع خيارات الاسترداد واحتفظ بنسخة الموقع الكاملة.'));}
    finally{elib_restore_mutex(true);}
}
function elib_restore_admin_recover($finalize=false){
    if(!current_user_can('manage_options')){wp_die('Not allowed.','',array('response'=>403));}
    check_admin_referer($finalize?'elib_restore_finalize':'elib_restore_rollback');
    if(!$finalize&&empty($_POST['confirm_rollback'])){elib_backup_flash(elib_t('Confirmation required.','يلزم تأكيد التراجع.'),true);}
    if(!elib_restore_mutex()){elib_backup_flash(elib_t('Restore is still running or database lock is unavailable.','الاستعادة قيد التنفيذ أو قفل قاعدة البيانات غير متاح.'),true);}
    $ok=false;
    try{
        $j=elib_restore_read_journal();
        if(get_option('elib_restore_lock',false)&&elib_restore_journal_valid($j)){
            $ok=$finalize?($j['state']==='committed'&&elib_restore_finish()):elib_restore_rollback_recorded($j);
        }
    }catch(Throwable $error){$ok=false;}
    finally{elib_restore_mutex(true);}
    elib_backup_flash($ok?elib_t('Recovery completed. Review the library before continuing.','اكتمل الاسترداد. راجع المكتبة قبل المتابعة.'):elib_t('Recovery could not be completed safely. The lock remains; use a known-good full-site backup.','تعذر إكمال الاسترداد بأمان. بقي القفل؛ استخدم نسخة كاملة سليمة من الموقع.'),!$ok);
}
add_action('admin_post_elib_restore_rollback',function(){elib_restore_admin_recover(false);});
add_action('admin_post_elib_restore_finalize',function(){elib_restore_admin_recover(true);});
add_action( 'admin_post_elib_backup_import', 'elib_backup_import' );
function elib_backup_import() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed.', '', array( 'response' => 403 ) ); }
    check_admin_referer( 'elib_backup_import' );
    if ( ! elib_backup_empty() ) { elib_backup_flash( elib_t( 'Restore is only allowed into an empty library.', 'الاستعادة متاحة فقط لمكتبة فارغة.' ), true ); }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PHP upload metadata is type-checked; temp path is verified with is_uploaded_file before access.
    $upload = $_FILES['elib_backup_file'] ?? array();
    if ( !is_array($upload) || !is_string($upload['tmp_name']??null) || !is_string($upload['name']??null) || ($upload['error']??null)!==UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name']) ) { elib_backup_flash( 'Upload failed.', true ); }
    $size=filesize($upload['tmp_name']);
    if ( $size===false || $size>120*MB_IN_BYTES || $size<10 ) { elib_backup_flash( 'Invalid file size.', true ); }
    $result = elib_backup_load( $upload['tmp_name'], sanitize_file_name( $upload['name'] ) );
    if ( is_wp_error( $result ) ) { elib_backup_flash( $result->get_error_message(), true ); }
    $valid = elib_backup_validate( $result['data'] );
    if ( is_wp_error( $valid ) ) { if ( $result['zip'] ) { $result['zip']->close(); } elib_backup_flash( $valid->get_error_message(), true ); }
    $count = elib_backup_import_payload( $result['data'], $result['zip'] );
    if ( $result['zip'] ) { $result['zip']->close(); }
    if ( is_wp_error( $count ) ) { elib_backup_flash( $count->get_error_message() . ' ' . elib_t( 'Restore did not complete. Review the library and media before retrying.', 'لم تكتمل الاستعادة. راجع المكتبة والوسائط قبل إعادة المحاولة.' ), true ); }
    elib_backup_flash( sprintf( elib_t( 'Restored %d articles. Review the folders, images and language URLs.', 'استُعيدت %d مقالة. راجع المجلدات والصور وروابط اللغات.' ), $count ) );
}
