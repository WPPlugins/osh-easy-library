<?php
/** Private per-editor recovery drafts. Never publish autosaved tab data. */
if (!defined('ABSPATH')) {exit;}
function elib_tab_fields(){return array('label','kind','lang','body','source','page_title','meta_description');}
function elib_editor_hash($id){return hash('sha256',serialize(array(elib_tabs($id),(string)get_post_meta($id,'_elib_summary',true))));}
function elib_recovery_key(){return '_elib_recovery_'.get_current_user_id();}
function elib_recovery_data($id){
    $data=get_post_meta($id,elib_recovery_key(),true);
    return is_array($data)&&isset($data['tabs'],$data['summary'],$data['time'],$data['base'])&&is_array($data['tabs'])?$data:null;
}
function elib_recovery_requested($id){
    return current_user_can('edit_post',$id)&&isset($_GET['elib_recover'])&&is_string($_GET['elib_recover'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['elib_recover'])),'elib_recover_'.$id);
}
function elib_editor_tabs($id){$draft=elib_recovery_requested($id)?elib_recovery_data($id):null;return $draft?$draft['tabs']:elib_tabs($id);}
function elib_editor_summary($id){$draft=elib_recovery_requested($id)?elib_recovery_data($id):null;return $draft?$draft['summary']:(string)get_post_meta($id,'_elib_summary',true);}
function elib_clean_editor_tabs($rows){
    if(!is_array($rows)||!count($rows)||count($rows)>100){return new WP_Error('elib_tabs',elib_t('Invalid tab data or more than 100 tabs.','بيانات التبويبات غير صالحة أو تتجاوز 100 تبويب.'));}
    $tabs=array();
    foreach($rows as $row){
        if(!is_array($row)){return new WP_Error('elib_tabs','Invalid tab data.');}
        foreach(elib_tab_fields() as $field){if(!isset($row[$field])||!is_string($row[$field])){return new WP_Error('elib_tabs',elib_t('Tab data is incomplete. Your previous tab content has not been replaced.','بيانات التبويبات غير مكتملة. لم يُستبدل محتوى التبويبات السابق.'));}}
        $label=sanitize_text_field($row['label']);$body=wp_kses_post($row['body']);
        $kind=$row['kind']==='translation'?'translation':'content';
        $lang=strtolower(trim(sanitize_text_field($row['lang'])));
        if(!preg_match('/^[a-z]{2,3}(?:-[a-z]{2,4})?$/',$lang)||$kind!=='translation'){$lang='';}
        if($label===''){$names=array('ar'=>'العربية','nl'=>'Nederlands','en'=>'English','de'=>'Deutsch','fr'=>'Français','tr'=>'Türkçe');$label=$kind==='translation'&&isset($names[$lang])?$names[$lang]:elib_t('Tab ','تبويب ').(count($tabs)+1);}
        // Preserve empty, source-only and image-only tabs as intentional user data.
        $tabs[]=array('label'=>$label,'kind'=>$kind,'lang'=>$lang,'body'=>$body,'source'=>sanitize_text_field($row['source']),'page_title'=>sanitize_text_field($row['page_title']),'meta_description'=>sanitize_text_field($row['meta_description']));
    }
    return $tabs;
}
function elib_editor_notice($id,$message){set_transient('elib_editor_notice_'.get_current_user_id().'_'.$id,$message,300);}
function elib_editor_image_urls($tabs){
    $urls=array();foreach($tabs as $tab){$body=(string)($tab['body']??'');preg_match_all('~https?://[^\s"\'<>]+~u',$body,$matches);foreach($matches[0] as $url){$url=html_entity_decode(rtrim($url,'.,);'),ENT_QUOTES,'UTF-8');$url=strtok($url,'?#');if($url){$urls[$url]=true;}}}return $urls;
}
/** Check newly referenced local files only. Existing content is grandfathered. */
function elib_editor_check_images($id,$tabs){
    $old=elib_editor_image_urls(elib_tabs($id));$new=elib_editor_image_urls($tabs);
    foreach(array_diff_key($new,$old) as $url=>$unused){
        $image=elib_backup_find_image($url);if(!$image){continue;}
        $size=filesize($image['path']);if($size!==false&&$size>5*MB_IN_BYTES){return new WP_Error('elib_image',elib_t('A newly selected local image exceeds 5 MB. Compress or replace it, then save again. Your previous tabs are unchanged.','إحدى الصور المحلية الجديدة تتجاوز 5 ميغابايت. اضغطها أو استبدلها ثم احفظ مجددًا. لم تتغير التبويبات السابقة.').' '.basename($image['path']));}
    }return true;
}
add_action('wp_ajax_elib_recovery_save',function(){
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read ID only to construct the post-specific nonce action; permissions and nonce checked before any write.
    $id=isset($_POST['post_id'])&&is_scalar($_POST['post_id'])?absint($_POST['post_id']):0;
    if(!$id||get_post_type($id)!=='elib_article'||!current_user_can('edit_post',$id)){wp_send_json_error(array('message'=>'Not allowed.'),403);}
    check_ajax_referer('elib_recovery_'.$id,'nonce');
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Raw payload length/type check before decoding.
    if(!isset($_POST['payload'],$_POST['base'])||!is_string($_POST['payload'])||!is_string($_POST['base'])||strlen($_POST['payload'])>8*MB_IN_BYTES){wp_send_json_error(array('message'=>elib_t('Recovery draft is too large or invalid. Save manually.','مسودة الاسترداد كبيرة أو غير صالحة. احفظ يدويًا.')),400);}
    $base=sanitize_text_field(wp_unslash($_POST['base']));if(!hash_equals(elib_editor_hash($id),$base)){wp_send_json_error(array('message'=>elib_t('The saved article changed in another session. Copy your edits before reloading.','تغيّر المقال المحفوظ في جلسة أخرى. انسخ تعديلاتك قبل إعادة التحميل.')),409);}
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded then each allowed field is sanitized with the appropriate HTML or text sanitizer.
    $payload=json_decode(wp_unslash($_POST['payload']),true,20);
    if(json_last_error()!==JSON_ERROR_NONE||!is_array($payload)||!isset($payload['summary'],$payload['tabs'])||!is_string($payload['summary'])){wp_send_json_error(array('message'=>'Invalid recovery draft.'),400);}
    $tabs=elib_clean_editor_tabs($payload['tabs']);if(is_wp_error($tabs)){wp_send_json_error(array('message'=>$tabs->get_error_message()),400);}
    $draft=array('tabs'=>$tabs,'summary'=>sanitize_textarea_field($payload['summary']),'time'=>time(),'base'=>$base);
    update_post_meta($id,elib_recovery_key(),wp_slash($draft));
    if(elib_recovery_data($id)!==$draft){wp_send_json_error(array('message'=>elib_t('Recovery draft could not be stored. Save manually.','تعذر تخزين مسودة الاسترداد. احفظ يدويًا.')),500);}
    wp_send_json_success(array('time'=>$draft['time']));
});
function elib_recovery_banner($id){
    $draft=elib_recovery_data($id);if(!$draft){return;}
    if(elib_recovery_requested($id)){echo '<div class="notice notice-warning inline"><p>'.esc_html(elib_t('Recovery draft loaded into the editor. Review it before saving. The published article is unchanged.','تم تحميل مسودة الاسترداد في المحرر. راجعها قبل الحفظ؛ لم يتغير المقال المنشور.')).'</p></div>';return;}
    $url=wp_nonce_url(add_query_arg(array('post'=>$id,'action'=>'edit'),admin_url('post.php')),'elib_recover_'.$id,'elib_recover');
    echo '<div class="notice notice-warning inline"><p>'.esc_html(elib_t('A private recovery draft is available: ','توجد مسودة استرداد خاصة: ').wp_date('Y-m-d H:i',(int)$draft['time'])).' <a href="'.esc_url($url).'">'.esc_html(elib_t('Load recovery draft','تحميل مسودة الاسترداد')).'</a></p>';
    if(!hash_equals(elib_editor_hash($id),(string)$draft['base'])){echo '<p>'.esc_html(elib_t('The saved article has changed since this draft. Compare carefully before saving.','تغيّر المقال المحفوظ منذ إنشاء هذه المسودة. قارن بعناية قبل الحفظ.')).'</p>';}
    echo '</div>';
}
add_action('admin_notices',function(){global $post;if(!($post instanceof WP_Post)||$post->post_type!=='elib_article'||!current_user_can('edit_post',$post->ID)){return;}$key='elib_editor_notice_'.get_current_user_id().'_'.$post->ID;$message=get_transient($key);if(is_string($message)&&$message!==''){delete_transient($key);echo '<div class="notice notice-error"><p>'.esc_html($message).'</p></div>';}});
/** Featured image selected from Media Library: do not modify an existing attachment. */
function elib_featured_image_guard($check,$id,$key,$value){
    if($check!==null||$key!=='_thumbnail_id'||!is_scalar($value)||!is_admin()||get_post_type($id)!=='elib_article'||!current_user_can('edit_post',$id)){return $check;}
    // Do not impose new limits on restoring previously backed-up images.
    if(get_option('elib_restore_lock',false)){return $check;}
    $attachment=absint($value);if(!$attachment||(int)get_post_meta($id,'_thumbnail_id',true)===$attachment){return $check;}
    $file=get_attached_file($attachment);if(!$file||!is_file($file)){return $check;}
    $size=filesize($file);if($size!==false&&$size>5*MB_IN_BYTES){elib_editor_notice($id,elib_t('The selected featured image exceeds 5 MB. Choose a smaller image.','الصورة البارزة المختارة تتجاوز 5 ميغابايت. اختر صورة أصغر.'));return false;}
    return $check;
}
add_filter('add_post_metadata','elib_featured_image_guard',10,4);
add_filter('update_post_metadata','elib_featured_image_guard',10,4);
/** Suggested site privacy disclosure, not a substitute for the site owner's policy. */
add_action('admin_init',function(){
    if(!function_exists('wp_add_privacy_policy_content')){return;}
    $text=elib_t('OSH Easy Library stores articles, translations, folder structure, settings and private editor recovery drafts in the WordPress database. Listening uses voices provided by the visitor’s browser or operating system; availability and processing depend on that provider. Freemius handles license activation, purchases and premium updates; optional usage-data sharing is governed by its consent screen. The nonprofit application link opens Google Forms only when selected. The plugin does not automatically submit the application. Portable backups may contain private content and passwords and must be kept secure.','تخزن OSH Easy Library المقالات والترجمات والمجلدات والإعدادات ومسودات الاسترداد الخاصة في قاعدة بيانات ووردبريس. يعتمد الاستماع على أصوات متصفح الزائر أو نظامه؛ تختلف المعالجة والتوافر بحسب المزود. يدير Freemius تفعيل التراخيص والشراء والتحديثات المدفوعة؛ تخضع مشاركة بيانات الاستخدام الاختيارية لشاشة الموافقة. يفتح رابط المنحة نموذج Google عند اختياره فقط ولا ترسل الإضافة الطلب تلقائيًا. قد تتضمن النسخ الاحتياطية محتوى خاصًا وكلمات مرور ويجب حفظها بأمان.');
    wp_add_privacy_policy_content('OSH Easy Library',wp_kses_post('<p>'.esc_html($text).'</p><p><a href="https://freemius.com/privacy/">Freemius privacy policy</a> · <a href="https://policies.google.com/privacy">Google privacy policy</a></p>'));
});
