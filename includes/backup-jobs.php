<?php
/** Resumable V2 exports with resource-based aggregate checks. */
if (!defined('ABSPATH')) {exit;}
// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
function elib_job_error($en,$ar){throw new RuntimeException(elib_t($en,$ar));}
function elib_job_dir($user,$create=false){
    global $wpdb;
    $name='elib-job-'.hash_hmac('sha256',DB_NAME.'|'.$wpdb->prefix.'|'.(int)$user,wp_salt('nonce'));
    foreach(elib_parts_temp_roots() as $root){
        $dir=$root.DIRECTORY_SEPARATOR.$name;
        if(is_dir($dir)&&!is_link($dir)&&elib_parts_make_dir($dir)){return $dir;}
    }
    if(!$create){return false;}
    $root=elib_parts_temp_root();
    return $root?$root.DIRECTORY_SEPARATOR.$name:false;
}
function elib_job_path($dir,$name){return $dir.DIRECTORY_SEPARATOR.$name;}
function elib_job_json($value){
    $raw=wp_json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if(!is_string($raw)){elib_job_error('Could not encode backup data.','تعذر ترميز بيانات النسخة.');}
    return $raw;
}
/** Write then rename in the same private directory. The old checkpoint survives a failed write. */
function elib_job_write($path,$raw){
    $tmp=$path.'.tmp';
    // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    if(is_link($path)||is_link($tmp)||file_put_contents($tmp,$raw)!==strlen($raw)||!@rename($tmp,$path)){
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        @unlink($tmp);elib_job_error('Could not save the export checkpoint. Check available disk space.','تعذر حفظ تقدم التصدير. تحقق من مساحة التخزين.');
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    @chmod($path,0600);
}
function elib_job_load($dir){
    if(!$dir){return null;}$path=elib_job_path($dir,'state.json');
    if(!is_file($path)){return null;}
    if(is_link($path)||!elib_parts_room(8.0*filesize($path))){elib_job_error('Invalid export checkpoint. Clear the export before retrying.','سجل التصدير غير صالح. امسح النسخة المؤقتة قبل إعادة المحاولة.');}
    $s=json_decode(file_get_contents($path),true,50);
    if(!is_array($s)||($s['version']??0)!==1||!preg_match('/^[a-f0-9]{32}$/D',$s['set']??'')||!in_array($s['phase']??'',array('tags','articles','media','prepare','review','pack','verify','ready'),true)){
        elib_job_error('Invalid export checkpoint. Clear the export before retrying.','سجل التصدير غير صالح. امسح النسخة المؤقتة قبل إعادة المحاولة.');
    }
    if($s['phase']==='ready'){
        $marker=elib_job_path($dir,'downloaded-at');clearstatcache(true,$marker);
        if(!is_link($marker)&&is_file($marker)){$s['last_download_at']=max((int)($s['last_download_at']??0),(int)filemtime($marker));}
        elseif(empty($s['ready_at'])){clearstatcache(true,$path);$mtime=(int)filemtime($path);if($mtime>(int)($s['updated']??0)){$s['last_download_at']=$mtime;}}
    }
    return $s;
}
// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
function elib_job_save($dir,$s){$s['updated']=time();if($s['phase']==='ready'&&empty($s['ready_at'])){$s['ready_at']=$s['updated'];}$raw=elib_job_json($s);if(!elib_parts_room(4.0*strlen($raw))||!elib_parts_disk_room($dir,strlen($raw))){throw new RuntimeException(elib_parts_resource_error()->get_error_message());}elib_job_write(elib_job_path($dir,'state.json'),$raw);}
function elib_job_clear($dir){
    if(!$dir||!elib_parts_make_dir($dir)){return;}
    foreach(scandir($dir)?:array() as $n){
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        if(preg_match('/^(?:state\.json|header\.json|single\.zip|downloaded-at|records-[0-9]{3,}\.json|part-[0-9]{3,}\.zip)(?:\.tmp)?$/D',$n)){@unlink(elib_job_path($dir,$n));}
    }
}
function elib_job_schedule($user){
    if(!wp_next_scheduled('elib_job_cleanup',array($user))){wp_schedule_single_event(time()+DAY_IN_SECONDS+60,'elib_job_cleanup',array($user));}
}
/** Expiry is separate from the backup timestamp. A download request is not proof of receipt. */
function elib_job_expiry($dir,$s){
    $path=elib_job_path($dir,'state.json');clearstatcache(true,$path);$mtime=(int)@filemtime($path);
    if(is_array($s)&&$s['phase']==='ready'){
        $ready=(int)($s['ready_at']??$s['updated']??$mtime);
        $last=(int)($s['last_download_at']??(empty($s['ready_at'])?$mtime:0));
        return max($ready,$last)+3*DAY_IN_SECONDS;
    }
    return $mtime+DAY_IN_SECONDS;
}
function elib_job_expire_locked($dir,$s){
    if(is_file(elib_job_path($dir,'state.json'))&&elib_job_expiry($dir,$s)<=time()){elib_job_clear($dir);return true;}return false;
}
/** On-demand expiry also works when WP-Cron is delayed. Never clear a busy export. */
function elib_job_expire_for_page($user){
    $dir=elib_job_dir($user);if(!$dir||!is_file(elib_job_path($dir,'state.json'))){return;}
    $lock=elib_parts_lock($dir);if(!$lock){return;}
    try{try{$s=elib_job_load($dir);}catch(Throwable $e){return;}
        if(!elib_job_expire_locked($dir,$s)){elib_job_schedule($user);}
    }finally{elib_parts_unlock($lock);}
}
function elib_job_cleanup($user){
    $dir=elib_job_dir($user);if(!$dir){return;}$lock=elib_parts_lock($dir);
    if(!$lock){elib_job_schedule($user);return;}
    try{
        $path=elib_job_path($dir,'state.json');
        if(!is_file($path)){elib_job_clear($dir);return;}
        try{$s=elib_job_load($dir);}catch(Throwable $e){/* Do not delete an unreadable checkpoint automatically. Retry on a later cleanup. */elib_job_schedule($user);return;}
        if(!elib_job_expire_locked($dir,$s)){wp_schedule_single_event(elib_job_expiry($dir,$s)+60,'elib_job_cleanup',array($user));}
    }finally{elib_parts_unlock($lock);}
}
add_action('elib_job_cleanup','elib_job_cleanup');
function elib_job_counts($kind){
    global $wpdb;
    if($kind==='articles'){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
        $row=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS total, COALESCE(MAX(ID),0) AS high FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','pending','private','future','trash')",'elib_article'));
    }else{
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
        $row=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS total, COALESCE(MAX(term_id),0) AS high FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s",($kind==='folders'?'elib_folder':'elib_tag')));
    }
    if(!$row||$wpdb->last_error){elib_job_error('Could not count library records.','تعذر إحصاء سجلات المكتبة.');}
    return array('total'=>(int)$row->total,'high'=>(int)$row->high);
}
function elib_job_settings(){
    $settings=array();foreach(elib_backup_settings_keys() as $key){$settings[$key]=get_option($key,null);}
    $id=absint(get_option('elib_library_page',0));$settings['library_page_path']=$id&&get_post_type($id)==='page'?get_page_uri($id):'';
    return $settings;
}
function elib_job_folders(){
    global $wpdb;
    $counts=elib_job_counts('folders');$folders=array();$after=0;
    if(!elib_parts_capacity(array('folders'=>$counts['total']))){elib_parts_resource_fail();}
    do{
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
        $terms=$wpdb->get_results($wpdb->prepare("SELECT t.term_id,t.name,t.slug,x.parent,x.description FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id=t.term_id WHERE x.taxonomy=%s AND t.term_id>%d AND t.term_id<=%d ORDER BY t.term_id ASC LIMIT 150",'elib_folder',$after,$counts['high']));
        if(!is_array($terms)||$wpdb->last_error){elib_job_error('Could not read folders.','تعذرت قراءة المجلدات.');}
        foreach($terms as $term){
            $after=(int)$term->term_id;$folders[]=array('id'=>$after,'parent'=>(int)$term->parent,'name'=>$term->name,'slug'=>$term->slug,'description'=>$term->description,'icon'=>(string)get_term_meta($after,'_elib_icon',true),'order'=>(int)get_term_meta($after,'_elib_order',true),'library'=>(string)get_term_meta($after,'_elib_library',true));
        }
        elib_parts_require_room(2*MB_IN_BYTES);
    }while(count($terms)===150);
    if(count($folders)!==$counts['total']||$after!==$counts['high']||elib_job_counts('folders')!==$counts){elib_job_changed();}
    return $folders;
}
// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
function elib_job_check($result){if(is_wp_error($result)){throw new RuntimeException($result->get_error_message());}return $result;}
// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
function elib_job_limit(){throw new RuntimeException(elib_backup_size_error()->get_error_message());}
/** Append a bounded chunk to disk, not to an in-memory article collection. */
function elib_job_chunk($dir,&$s,$kind,$records){
    if(!$records){return;}
    $raw=elib_job_json($records);$bytes=strlen($raw);
    if(count($records)>500||$bytes>30*MB_IN_BYTES){elib_job_limit();}
    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
    if(!elib_parts_capacity(array(),count($s['chunks'])+1)||!elib_parts_disk_room($dir,$bytes)){throw new RuntimeException(elib_parts_resource_error()->get_error_message());}
    $index=count($s['chunks'])+2;
    elib_job_write(elib_job_path($dir,sprintf('records-%03d.json',$index)),$raw);
    $s['chunks'][]=array('index'=>$index,'kind'=>$kind,'count'=>count($records),'bytes'=>$bytes,'sha256'=>hash('sha256',$raw));$s['bytes']+=$bytes;
}
function elib_job_chunks($dir,&$s,$kind,$records){
    $batch=array();$bytes=2;
    foreach($records as $record){
        $size=strlen(elib_job_json($record))+1;
        if($batch&&(count($batch)>=500||$bytes+$size>8*MB_IN_BYTES)){elib_job_chunk($dir,$s,$kind,$batch);$batch=array();$bytes=2;}
        $batch[]=$record;$bytes+=$size;
    }
    elib_job_chunk($dir,$s,$kind,$batch);
}
function elib_job_new($dir,$include){
    $counts=elib_job_counts('articles');$folder_counts=elib_job_counts('folders');$tag_counts=elib_job_counts('tags');
    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
    if(!elib_parts_capacity(array('articles'=>$counts['total'],'folders'=>$folder_counts['total'],'tags'=>$tag_counts['total']))){throw new RuntimeException(elib_parts_resource_error()->get_error_message());}
    $base=array('format'=>'easy-library-backup-v1','created_utc'=>gmdate('c'),'origin'=>home_url('/'),'settings'=>elib_job_settings());
    $folders=elib_job_folders();if($folder_counts['total']!==count($folders)||$folder_counts['high']!==(int)($folders?end($folders)['id']:0)){elib_job_changed();}elib_job_check(elib_backup_validate($base+array('folders'=>$folders,'articles'=>array()),true));
    $s=array('version'=>1,'set'=>bin2hex(random_bytes(16)),'phase'=>'tags','base'=>$base,'folders'=>$folders,'include'=>(bool)$include,'counts'=>array('articles'=>$counts,'tags'=>$tag_counts,'folders'=>$folder_counts),'after'=>0,'done'=>array('articles'=>0,'tags'=>0),'bytes'=>0,'chunks'=>array(),'media'=>array(),'media_bytes'=>0,'media_cursor'=>0,'groups'=>array(),'packed'=>0,'total_parts'=>0,'part_hashes'=>array(),'audit'=>null);
    elib_job_chunks($dir,$s,'folders',$folders);return $s;
}
function elib_job_start($include,$automatic=false){
    $user=get_current_user_id();$dir=elib_job_dir($user,true);$lock=elib_parts_lock($dir);
    if(!$lock){elib_backup_flash(!$dir?elib_parts_temp_message():elib_t('The export directory is busy.','مجلد التصدير مشغول.'),true);}
    $error=null;
    try{
        if(get_option('elib_restore_lock',false)){elib_job_error('Finish recovery before starting an export.','أكمل استرداد الاستعادة قبل بدء التصدير.');}
        $existing=elib_job_load($dir);if($existing&&!elib_job_expire_locked($dir,$existing)){elib_job_error('An export already exists. Resume, download or clear it first.','توجد نسخة قيد الإنشاء أو جاهزة. استكملها أو نزّلها أو امسحها أولًا.');}
        elib_job_clear($dir);elib_job_schedule($user);$s=elib_job_new($dir,$include);$s['automatic']=(bool)$automatic;elib_job_save($dir,$s);
    }catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():elib_t('Could not start export.','تعذر بدء التصدير.');}
    finally{elib_parts_unlock($lock);}
    if($error!==null){elib_backup_flash($error,true);}
    wp_safe_redirect(add_query_arg('elib_job_run','1',elib_backup_url()).'#elib-export-job');exit;
}
function elib_job_tags_after($after,$high){
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
    $rows=$wpdb->get_results($wpdb->prepare("SELECT t.term_id,t.name,t.slug FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id=t.term_id WHERE x.taxonomy=%s AND t.term_id>%d AND t.term_id<=%d ORDER BY t.term_id ASC LIMIT 150",'elib_tag',$after,$high));
    if(!is_array($rows)||$wpdb->last_error){elib_job_error('Could not read tags.','تعذرت قراءة الوسوم.');}return $rows;
}
function elib_job_read_chunk($dir,$c){
    $path=elib_job_path($dir,sprintf('records-%03d.json',$c['index']));
    if(!is_file($path)||is_link($path)||filesize($path)!==$c['bytes']){elib_job_error('A saved data batch is missing or damaged.','دفعة بيانات محفوظة مفقودة أو تالفة.');}
    elib_parts_require_room(9.0*$c['bytes']+2048.0*$c['count']);$records=elib_parts_v2_decode(file_get_contents($path),$c);
    if($records===false){elib_job_error('A saved data batch failed its checksum.','فشل التحقق من بصمة دفعة بيانات محفوظة.');}return $records;
}
/** A second independent walk of the source, after packing, checks identity and content.
 * This is not a transaction/snapshot: the administrator must keep the source unchanged. */
function elib_job_audit_source($s){
    if(elib_job_counts('articles')!==$s['counts']['articles']||elib_job_counts('tags')!==$s['counts']['tags']||elib_job_counts('folders')!==($s['counts']['folders']??array('total'=>count($s['folders']),'high'=>(int)($s['folders']?max(array_column($s['folders'],'id')):0)))||elib_job_json(elib_job_settings())!==elib_job_json($s['base']['settings'])||elib_job_json(elib_job_folders())!==elib_job_json($s['folders'])){elib_job_changed();}
}
function elib_job_audit_step($dir,&$s){
    $a=$s['audit'];
    if($a['part']>=$s['total_parts']){
        elib_job_audit_source($s);
        if($a['articles']!==$s['counts']['articles']['total']||$a['tags']!==$s['counts']['tags']['total']||$a['folders']!==count($s['folders'])||$a['media']!==count($s['media'])){elib_job_changed();}
        if(!empty($s['single_candidate']))for($i=1;$i<=$s['total_parts'];$i++){
            $path=elib_job_path($dir,elib_parts_name($i));if(!is_file($path)||is_link($path)||!hash_equals($s['part_hashes'][$i],(string)hash_file('sha256',$path))){elib_job_error('A packed backup part is missing or damaged.','أحد أجزاء النسخة المضغوطة مفقود أو تالف.');}
        }
        $a['complete']=true;$s['audit']=$a;
        if(!empty($s['single_candidate'])){try{$s['single_hash']=elib_job_single($dir,$s);}catch(Throwable $e){$s['single_hash']=false;}}
        $s['phase']='ready';$s['ready_at']=time();return;
    }
    $index=$a['part']+1;
    // Recheck every numbered ZIP, including the header and media-only parts.
    $path=elib_job_path($dir,elib_parts_name($index));
    if(!is_file($path)||is_link($path)||!isset($s['part_hashes'][$index])||!hash_equals($s['part_hashes'][$index],(string)hash_file('sha256',$path))){elib_job_error('A packed backup part is missing or damaged.','أحد أجزاء النسخة المضغوطة مفقود أو تالف.');}
    $c=$s['chunks'][$index-2]??null;
    if(!$c){$a['part']++;$s['audit']=$a;return;}
    $records=elib_job_read_chunk($dir,$c);$kind=$c['kind'];
    if($kind==='articles'){
        $ids=elib_job_check(elib_backup_article_ids_after($a['article_after'],$s['counts']['articles']['high'],count($records)));
        if(count($ids)!==count($records)){elib_job_changed();}
        foreach($records as $i=>$record){
            $id=$ids[$i];if((int)($record['id']??0)!==$id||$id<=$a['article_after']){elib_job_changed();}
            $post=get_post($id);if(!$post||$post->post_type!=='elib_article'||!in_array($post->post_status,array('publish','draft','pending','private','future','trash'),true)){elib_job_changed();}
            $current=elib_job_check(elib_backup_article_record($post));
            if(elib_job_json($current)!==elib_job_json($record)){elib_job_changed();}
            $a['article_after']=$id;$a['tabs']+=count($record['tabs']);
        }
    }elseif($kind==='tags'){
        $rows=elib_job_tags_after($a['tag_after'],$s['counts']['tags']['high']);
        if(count($rows)<count($records)){elib_job_changed();}
        foreach($records as $i=>$record){$row=$rows[$i];if((int)$row->term_id<=$a['tag_after']||elib_job_json(array('name'=>$row->name,'slug'=>$row->slug))!==elib_job_json($record)){elib_job_changed();}$a['tag_after']=(int)$row->term_id;}
    }elseif($kind==='folders'){
        if(elib_job_json(array_slice($s['folders'],$a['folders'],count($records)))!==elib_job_json($records)){elib_job_changed();}
    }elseif($kind==='media'){
        foreach($records as $record){$item=$s['media'][sha1($record['source'])]??null;if(!$item){elib_job_changed();}unset($item['file']);if(elib_job_json($item)!==elib_job_json($record)){elib_job_changed();}}
    }else{elib_job_changed();}
    $a[$kind]+=count($records);$a['part']++;$s['audit']=$a;
}
function elib_job_changed(){elib_job_error('The library changed during export. Clear this job and retry without editing the library or media.','تغيرت المكتبة أثناء التصدير. امسح العملية وأعد المحاولة دون تعديل المكتبة أو الوسائط.');}
/** One bounded unit per HTTP request. No database content is written. */
function elib_job_step($dir,&$s){
    if(get_option('elib_restore_lock',false)){elib_job_changed();}
    switch($s['phase']){
    case 'tags':
        $rows=elib_job_tags_after($s['after'],$s['counts']['tags']['high']);$records=array();
        foreach($rows as $row){$s['after']=(int)$row->term_id;$records[]=array('name'=>$row->name,'slug'=>$row->slug);}
        elib_job_chunks($dir,$s,'tags',$records);$s['done']['tags']+=count($records);
        if(count($rows)<150){if($s['done']['tags']!==$s['counts']['tags']['total']){elib_job_changed();}$s['phase']='articles';$s['after']=0;}
        break;
    case 'articles':
        $ids=elib_job_check(elib_backup_article_ids_after($s['after'],$s['counts']['articles']['high'],150));$records=array();$bytes=0;
        foreach($ids as $id){
            $p=get_post($id);if(!$p||$p->post_type!=='elib_article'||!in_array($p->post_status,array('publish','draft','pending','private','future','trash'),true)){elib_job_changed();}
            $r=elib_job_check(elib_backup_article_record($p));$size=strlen(elib_job_json($r))+1;
            if($records&&$bytes+$size>8*MB_IN_BYTES){break;}
            if($size>30*MB_IN_BYTES){elib_job_limit();}
            $records[]=$r;$bytes+=$size;$s['after']=$id;$s['analysis_tabs']=($s['analysis_tabs']??0)+count($r['tabs']);
        }
        elib_job_check(elib_backup_validate($s['base']+array('folders'=>$s['folders'],'articles'=>$records),true));
        elib_job_chunks($dir,$s,'articles',$records);$s['done']['articles']+=count($records);
        if($s['done']['articles']>$s['counts']['articles']['total']){elib_job_changed();}
        if(count($records)===count($ids)&&count($ids)<150){if($s['done']['articles']!==$s['counts']['articles']['total']){elib_job_changed();}$s['phase']=$s['include']?'media':'prepare';}
        break;
    case 'media':
        // Scan one saved article chunk at a time; retain only bounded unique media metadata.
        $chunks=array_values(array_filter($s['chunks'],static function($c){return $c['kind']==='articles';}));
        if($s['media_cursor']>=count($chunks)){$s['phase']='prepare';break;}
        $data=array('articles'=>elib_job_read_chunk($dir,$chunks[$s['media_cursor']]),'media'=>array());
        elib_job_check(elib_backup_media_map($data,true));
        foreach($data['media'] as $item){
            $key=sha1($item['source']);
            if(isset($s['media'][$key])){if($s['media'][$key]!==$item){elib_job_changed();}continue;}
            $size=filesize($item['file']);if(!$size||$size>32*MB_IN_BYTES){elib_job_limit();}
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
            if(!elib_parts_capacity(array('media'=>count($s['media'])+1))||!elib_parts_disk_room($dir,$s['media_bytes']+$size)){throw new RuntimeException(elib_parts_resource_error()->get_error_message());}
            $s['media'][$key]=$item;$s['media_bytes']+=$size;
        }
        $s['media_cursor']++;break;
    case 'prepare':
        if(elib_job_counts('articles')!==$s['counts']['articles']||elib_job_counts('tags')!==$s['counts']['tags']||elib_job_json(elib_job_settings())!==elib_job_json($s['base']['settings'])||elib_job_json(elib_job_folders())!==elib_job_json($s['folders'])){elib_job_changed();}
        $groups=elib_parts_group($s['media']);if($groups===false){elib_job_limit();}
        $records=array();foreach($s['media'] as $item){unset($item['file']);$records[]=$item;}
        elib_job_chunks($dir,$s,'media',$records);
        $s['groups']=array();foreach(array_slice($groups,1) as $group){$s['groups'][]=array_map(static function($item){return sha1($item['source']);},$group);}
        $s['total_parts']=1+count($s['chunks'])+count($s['groups']);
        $header=elib_job_json(array('format'=>'easy-library-records-v2','base'=>$s['base'],'chunks'=>$s['chunks'],'source_totals'=>array('folders'=>count($s['folders']),'tags'=>$s['counts']['tags']['total'],'articles'=>$s['counts']['articles']['total'],'media'=>count($s['media']))));
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
        if(!elib_parts_capacity(array('articles'=>$s['counts']['articles']['total'],'folders'=>count($s['folders']),'tags'=>$s['counts']['tags']['total'],'media'=>count($s['media'])),$s['total_parts'])||!elib_parts_v2_header($header,$s['total_parts'])){throw new RuntimeException(elib_parts_resource_error()->get_error_message());}
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
        if(!elib_parts_disk_room($dir,$s['bytes']+$s['media_bytes']+strlen($header)*2)){throw new RuntimeException(elib_parts_resource_error()->get_error_message());}
        elib_job_write(elib_job_path($dir,'header.json'),$header);$s['manifest_sha256']=hash('sha256',$header);
        if(!empty($s['automatic'])){$s['single_candidate']=elib_job_single_candidate($s);$s['phase']='review';}else{$s['phase']='pack';}break;
    case 'review':
        elib_job_audit_source($s);$s['phase']='pack';break;
    case 'pack':
        $index=$s['packed']+1;elib_job_pack($dir,$s,$index);
        $digest=hash_file('sha256',elib_job_path($dir,elib_parts_name($index)));if(!$digest){elib_job_error('Could not verify completed part.','تعذر التحقق من الجزء المكتمل.');}
        $s['part_hashes'][$index]=$digest;$s['packed']++;
        if($s['packed']===$s['total_parts']){$s['audit']=array('part'=>0,'articles'=>0,'tabs'=>0,'tags'=>0,'folders'=>0,'media'=>0,'article_after'=>0,'tag_after'=>0,'complete'=>false);$s['phase']='verify';}
        break;
    case 'verify':
        elib_job_audit_step($dir,$s);break;
    }
}
function elib_job_pack($dir,$s,$index){
    $path=elib_job_path($dir,elib_parts_name($index));$tmp=$path.'.tmp';
    if(is_link($tmp)||is_link($path)){elib_job_error('Invalid private export path.','مسار التصدير الخاص غير صالح.');}
    $m=array('format'=>'easy-library-parts-v2','set'=>$s['set'],'manifest_sha256'=>$s['manifest_sha256'],'count'=>$s['total_parts'],'index'=>$index);
    $chunk=$s['chunks'][$index-2]??null;$needed=filesize(elib_job_path($dir,'header.json'))+($chunk['bytes']??0);
    if($index>count($s['chunks'])+1){foreach($s['groups'][$index-2-count($s['chunks'])]??array() as $key){$needed+=filesize($s['media'][$key]['file']);}}
    if(!elib_parts_disk_room($dir,$needed+MB_IN_BYTES)){elib_parts_resource_fail();}
    $z=new ZipArchive();if($z->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){elib_job_error('Could not create ZIP part.','تعذر إنشاء جزء ZIP.');}
    $group=array();$c=null;
    try{
        $ok=$z->addFromString('part.json',elib_job_json($m));
        if($index>1){$raw=file_get_contents(elib_job_path($dir,'header.json'));if(!is_string($raw)||!hash_equals($m['manifest_sha256'],hash('sha256',$raw))){elib_job_changed();}if(elib_parts_replica_needed($index,$s['total_parts'],strlen($raw))){$ok=$ok&&$z->addFromString('recovery.json',$raw);}unset($raw);}
        if($index===1){$raw=file_get_contents(elib_job_path($dir,'header.json'));$ok=$ok&&is_string($raw)&&hash_equals($m['manifest_sha256'],hash('sha256',$raw))&&$z->addFromString('library.json',$raw);}
        elseif(isset($s['chunks'][$index-2])){$c=$s['chunks'][$index-2];elib_job_read_chunk($dir,$c);$ok=$ok&&$z->addFile(elib_job_path($dir,sprintf('records-%03d.json',$index)),'records.json');}
        else{
            $group=$s['groups'][$index-2-count($s['chunks'])]??array();
            foreach($group as $key){$item=$s['media'][$key];$found=elib_backup_find_image($item['source']);if(!$found||$found['path']!==$item['file']||!hash_equals($item['sha256'],(string)hash_file('sha256',$item['file']))){elib_job_changed();}$ok=$ok&&$z->addFile($item['file'],$item['entry']);}
        }
    }finally{$closed=$z->close();}
    if(!$ok||!$closed||!elib_parts_read_meta($tmp)){elib_job_error('Could not create or verify ZIP part.','تعذر إنشاء جزء ZIP أو التحقق منه.');}
    if($z->open($tmp)!==true){elib_job_error('Could not reopen ZIP part.','تعذرت إعادة فتح جزء ZIP.');}
    try{
        if($c&&elib_parts_v2_decode($z->getFromName('records.json'),$c)===false){elib_job_error('Data part checksum failed.','فشل التحقق من بصمة جزء البيانات.');}
        foreach($group as $key){$item=$s['media'][$key];$raw=$z->getFromName($item['entry']);$info=is_string($raw)?@getimagesizefromstring($raw):false;if(!$info||($info['mime']??'')!==$item['type']||!hash_equals($item['sha256'],hash('sha256',$raw))){elib_job_error('Image checksum or format failed.','فشل التحقق من بصمة الصورة أو تنسيقها.');}unset($raw);}
    }finally{$z->close();}
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.WP.AlternativeFunctions.rename_rename -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    if(!@rename($tmp,$path)){elib_job_error('Could not save verified ZIP part.','تعذر حفظ جزء ZIP بعد التحقق.');}@chmod($path,0600);
}
/** Show the actual creation time, not the most recent page refresh. */
function elib_job_ready_note($s){
    $ready=(int)($s['ready_at']??$s['updated']??0);
    $date=$ready>0?wp_date(get_option('date_format').' '.get_option('time_format'),$ready):elib_t('Unknown','غير معروف');
    $note=sprintf(elib_t('Backup created: %s. This is a saved copy, not a live copy of your current library. Temporary files expire after 3 days from creation or the last download request. Save all files on your device.','تاريخ إنشاء النسخة: %s. هذه نسخة محفوظة وليست نسخة مباشرة من محتويات المكتبة الحالية. تُحذف الملفات المؤقتة بعد 3 أيام من الإنشاء أو آخر طلب تنزيل. احفظ جميع الملفات على جهازك.'),$date);
    if(!empty($s['last_download_at'])){$note.=' '.sprintf(elib_t('Last download requested: %s (check that the files reached your device).','آخر طلب تنزيل: %s (تحقق من وصول الملفات إلى جهازك).'),wp_date(get_option('date_format').' '.get_option('time_format'),(int)$s['last_download_at']));}
    return $note;
}
/** Server-generated, session-bound download links are exposed only after the ready checkpoint. */
function elib_job_ready_info($s){
    if($s['phase']!=='ready'){return null;}
    $single=!empty($s['single_hash']);$files=array();
    foreach($single?array(0):range(1,$s['total_parts']) as $i){
        $files[]=array('name'=>$i===0?elib_t('Download backup','تنزيل النسخة الاحتياطية'):elib_parts_name($i),'url'=>esc_url_raw(add_query_arg(array('action'=>'elib_job_download','part'=>$i,'set'=>$s['set'],'_wpnonce'=>wp_create_nonce('elib_job_download_'.$i)),admin_url('admin-post.php'))));
    }
    $a=$s['audit']??array();
    return array('single'=>$single,'files'=>$files,'retention'=>elib_job_ready_note($s),'label'=>$single?elib_t('Backup ready — one ZIP file.','النسخة جاهزة — ملف ZIP واحد.'):elib_t('Backup ready — download all numbered files.','النسخة جاهزة — نزّل جميع الملفات المرقمة.'),'fallback'=>!empty($s['single_candidate'])&&!$single?elib_t('The single ZIP could not be prepared safely; the verified multipart files are available instead.','تعذر تجهيز الملف الواحد بأمان؛ تتوفر الأجزاء المتحقق منها بدلًا منه.'): '', 'audit'=>!empty($a['complete'])?sprintf(elib_t('Source records checked: %1$d articles, %2$d folders, %3$d tags; %4$d local image records and %5$d article tabs.','تمت مطابقة سجلات المصدر: %1$d مقال، و%2$d مجلد، و%3$d وسم، و%4$d سجل صورة محلية، و%5$d تبويب مقال.'),$a['articles'],$a['folders'],$a['tags'],$a['media'],$a['tabs']):'');
}
function elib_job_status($s){
    $labels=array('tags'=>elib_t('Reading tags','قراءة الوسوم'),'articles'=>elib_t('Reading articles','قراءة المقالات'),'media'=>elib_t('Checking images','فحص الصور'),'prepare'=>elib_t('Preparing the manifest','تجهيز فهرس النسخة'),'review'=>elib_t('Analysis complete','اكتمل التحليل'),'pack'=>elib_t('Creating and checking ZIP parts','إنشاء أجزاء ZIP والتحقق منها'),'verify'=>elib_t('Checking backup against source records','مطابقة النسخة مع سجلات المكتبة'),'ready'=>elib_t('Backup ready to download','النسخة جاهزة للتنزيل'));
    return array('phase'=>$s['phase'],'downloads'=>elib_job_ready_info($s),'label'=>$labels[$s['phase']],'articles'=>$s['done']['articles'],'articles_total'=>$s['counts']['articles']['total'],'tags'=>$s['done']['tags'],'tags_total'=>$s['counts']['tags']['total'],'media'=>count($s['media']),'packed'=>$s['packed'],'total_parts'=>$s['total_parts'],'verified'=>$s['audit']['articles']??0,'verify_chunks'=>$s['audit']['part']??0,'verify_total'=>$s['total_parts'],'single'=>!empty($s['single_candidate']),'folders'=>$s['counts']['folders']['total']??count($s['folders']),'tabs'=>$s['analysis_tabs']??null,'estimated_bytes'=>$s['bytes']+$s['media_bytes']+strlen(elib_job_json($s['base'])));
}
function elib_job_ajax(){
    if(!current_user_can('manage_options')){wp_send_json_error(array('message'=>'Not allowed.'),403);}
    check_ajax_referer('elib_job_step','nonce');
    $dir=elib_job_dir(get_current_user_id());$lock=elib_parts_lock($dir);
    if(!$lock){wp_send_json_error(array('message'=>elib_t('Export unavailable or busy. Resume again.','التصدير غير متاح أو مشغول. حاول الاستكمال مجددًا.')),409);}
    $error=null;$status=null;
    try{$s=elib_job_load($dir);if(!$s||elib_job_expire_locked($dir,$s)||$s['set']!==(isset($_POST['set'])&&is_string($_POST['set'])?sanitize_text_field(wp_unslash($_POST['set'])):'')){elib_job_error('Export session changed or expired. Reload the page.','تغيرت جلسة التصدير أو انتهت. أعد تحميل الصفحة.');}if($s['phase']==='review'&&(isset($_POST['approve'])&&is_string($_POST['approve'])?sanitize_text_field(wp_unslash($_POST['approve'])):'')!=='1'){ $status=elib_job_status($s); }elseif($s['phase']!=='ready'){elib_job_step($dir,$s);elib_job_save($dir,$s);}$status=elib_job_status($s);elib_job_schedule(get_current_user_id());}
    catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():elib_t('Export step failed. The last saved checkpoint was kept.','تعذرت خطوة التصدير. احتُفظ بآخر تقدم محفوظ.');}
    finally{elib_parts_unlock($lock);}
    if($error!==null){wp_send_json_error(array('message'=>$error));}wp_send_json_success($status);
}
add_action('wp_ajax_elib_job_step','elib_job_ajax');
function elib_job_cancel(){
    if(!current_user_can('manage_options')){wp_die('Not allowed.','',array('response'=>403));}check_admin_referer('elib_job_cancel');
    $dir=elib_job_dir(get_current_user_id());$lock=elib_parts_lock($dir);
    if(!$lock){elib_backup_flash(elib_t('Export unavailable or busy.','التصدير غير متاح أو مشغول.'),true);}
    $error=false;try{
        try{$s=elib_job_load($dir);}catch(Throwable $e){$s=null;}
        if($s&&$s['set']!==(isset($_POST['set'])&&is_string($_POST['set'])?sanitize_text_field(wp_unslash($_POST['set'])):'')){$error=true;}else{elib_job_clear($dir);}
    }finally{elib_parts_unlock($lock);}
    if($error){elib_backup_flash(elib_t('Export session changed. Reload the page.','تغيرت جلسة التصدير. أعد تحميل الصفحة.'),true);}
    elib_backup_flash(elib_t('Temporary export cleared. Library content was not changed.','مُسحت ملفات التصدير المؤقتة دون تعديل محتوى المكتبة.'));
}
add_action('admin_post_elib_job_cancel','elib_job_cancel');
function elib_job_download(){
    if(!current_user_can('manage_options')){wp_die('Not allowed.','',array('response'=>403));}
    $raw_index=isset($_GET['part'])&&is_string($_GET['part'])?sanitize_text_field(wp_unslash($_GET['part'])):null;if(!is_string($raw_index)||!preg_match('/^(?:0|[1-9][0-9]{0,17})$/D',$raw_index)){wp_die(esc_html(elib_t('Invalid export part.','رقم جزء النسخة غير صالح.')),'',array('response'=>400));}$index=(int)$raw_index;check_admin_referer('elib_job_download_'.$index);
    $dir=elib_job_dir(get_current_user_id());$lock=elib_parts_lock($dir);
    if(!$lock){wp_die(esc_html(elib_t('Export unavailable or busy.','التصدير غير متاح أو مشغول.')));}
    try{
        $s=elib_job_load($dir);
        if(!$s||elib_job_expire_locked($dir,$s)||$s['phase']!=='ready'||$index>$s['total_parts']||($index===0&&empty($s['single_hash']))||$s['set']!==(isset($_GET['set'])&&is_string($_GET['set'])?sanitize_text_field(wp_unslash($_GET['set'])):'')){elib_job_error('Export part is unavailable.','جزء النسخة غير متاح.');}
        if($index===0){$name='easy-library-backup.zip';$path=elib_job_path($dir,'single.zip');if(!is_file($path)||is_link($path)||!hash_equals($s['single_hash'],(string)hash_file('sha256',$path))){elib_job_error('Backup file is missing or invalid.','ملف النسخة مفقود أو غير صالح.');}}else{
        $name=elib_parts_name($index);$path=elib_job_path($dir,$name);$meta=elib_parts_read_meta($path);
        if(!$meta||$meta['set']!==$s['set']||$meta['index']!==$index||!hash_equals($s['manifest_sha256'],$meta['manifest_sha256'])||!isset($s['part_hashes'][$index])||!hash_equals($s['part_hashes'][$index],(string)hash_file('sha256',$path))){elib_job_error('Export part is missing or invalid.','جزء النسخة مفقود أو غير صالح.');}}
        // Use a small timestamp file, not a rewrite of the potentially large export checkpoint.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        $marker=elib_job_path($dir,'downloaded-at');if(is_link($marker)||!@touch($marker)){elib_job_error('Could not retain the download session. Check private storage.','تعذر حفظ جلسة التنزيل. تحقق من التخزين الخاص.');}@chmod($marker,0600);elib_job_schedule(get_current_user_id());
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        nocache_headers();header('X-Content-Type-Options: nosniff');header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="'.$name.'"');header('Content-Length: '.filesize($path));readfile($path);
    }catch(Throwable $e){wp_die(esc_html(elib_t('Could not download the export part.','تعذر تنزيل جزء النسخة.')));}
    finally{elib_parts_unlock($lock);}exit;
}
add_action('admin_post_elib_job_download','elib_job_download');
function elib_job_ui(){
    $dir=elib_job_dir(get_current_user_id());if(!$dir){return;}
    $invalid=false;try{$s=elib_job_load($dir);}catch(Throwable $e){$s=null;$invalid=true;}
    if(!$s&&!$invalid){return;}
    echo '<div id="elib-export-job" style="margin-top:16px"><h3>'.esc_html(elib_t('Backup progress','تقدم النسخ الاحتياطي')).'</h3>';
    if($invalid){echo '<p>'.esc_html(elib_t('The export checkpoint could not be read. Clear it to start again.','تعذرت قراءة سجل التصدير. امسحه لبدء نسخة جديدة.')).'</p>';}
    elseif($s['phase']==='ready'){
        $single=!empty($s['single_hash']);
        echo '<p><strong>'.esc_html($single?elib_t('Backup ready — one ZIP file.','النسخة جاهزة — ملف ZIP واحد.'):elib_t('Backup ready — download all numbered files.','النسخة جاهزة — نزّل جميع الملفات المرقمة.')).'</strong></p><ul style="max-height:300px;overflow:auto">';
        if(!empty($s['single_candidate'])&&!$single){echo '<li>'.esc_html(elib_t('The single ZIP could not be prepared safely; the verified multipart files are available instead.','تعذر تجهيز الملف الواحد بأمان؛ تتوفر الأجزاء المتحقق منها بدلًا منه.')).'</li>';}
        if(!empty($s['audit']['complete'])){echo '<li><strong>'.esc_html(sprintf(elib_t('Source records checked: %1$d articles, %2$d folders, %3$d tags; %4$d local image records and %5$d article tabs.','تمت مطابقة سجلات المصدر: %1$d مقال، و%2$d مجلد، و%3$d وسم، و%4$d سجل صورة محلية، و%5$d تبويب مقال.'),$s['audit']['articles'],$s['audit']['folders'],$s['audit']['tags'],$s['audit']['media'],$s['audit']['tabs'])).'</strong></li>';}
        if($single){$url=wp_nonce_url(add_query_arg(array('action'=>'elib_job_download','part'=>0,'set'=>$s['set']),admin_url('admin-post.php')),'elib_job_download_0');echo '<li><a class="button button-primary" href="'.esc_url($url).'">'.esc_html(elib_t('Download backup','تنزيل النسخة الاحتياطية')).'</a></li>';}else for($i=1;$i<=$s['total_parts'];$i++){$url=wp_nonce_url(add_query_arg(array('action'=>'elib_job_download','part'=>$i,'set'=>$s['set']),admin_url('admin-post.php')),'elib_job_download_'.$i);echo '<li><a href="'.esc_url($url).'">'.esc_html(elib_parts_name($i)).'</a>'.(is_file(elib_job_path($dir,elib_parts_name($i)))&&filesize(elib_job_path($dir,elib_parts_name($i)))>wp_max_upload_size()?' — '.esc_html(elib_t('Exceeds this site’s upload limit; raise the hosting limit before restoring.','يتجاوز حد الرفع على هذا الموقع؛ ارفع حد الاستضافة قبل الاستعادة.')):'').'</li>';}
        echo '</ul><p class="description" id="elib-job-retention">'.esc_html(elib_job_ready_note($s)).'</p>';
    }else{
        $status=elib_job_status($s);echo '<p id="elib-job-keep-open" class="notice notice-warning inline" style="padding:10px">'.esc_html(elib_t('Do not leave or close this page until backup creation finishes. Leaving stops further batches; return to resume from the last saved step. Do not edit the library or media until finished.','لا تغادر هذه الصفحة أو تغلقها حتى يكتمل النسخ الاحتياطي. عند المغادرة يتوقف إرسال الدفعات التالية، ويمكنك العودة والاستكمال من آخر خطوة محفوظة. لا تعدّل المكتبة أو الوسائط حتى الانتهاء.')).'</p>';
        echo '<div id="elib-job-status" role="status" aria-live="polite"></div><progress id="elib-job-progress" style="width:100%" max="1" value="0"></progress><p><button type="button" class="button button-primary" id="elib-job-resume">'.esc_html(elib_t('Start / resume','بدء / استكمال')).'</button> <button type="button" class="button" id="elib-job-pause" disabled>'.esc_html(elib_t('Pause','إيقاف مؤقت')).'</button></p><p id="elib-job-message" role="alert"></p><div id="elib-job-downloads" aria-live="polite" hidden></div>';
        wp_enqueue_script('elib-backup-job',ELIB_URL.'assets/backup-job.js',array(),ELIB_VERSION,true);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/navigation parameter; mutations have separate nonce and capability checks.
        wp_localize_script('elib-backup-job','elibBackupJob',array('url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('elib_job_step'),'set'=>$s['set'],'status'=>$status,'auto'=>isset($_GET['elib_job_run'])&&$s['phase']!=='review','labels'=>array('create'=>elib_t('Create backup','إنشاء نسخة احتياطية'),'newBackup'=>elib_t('Start a new backup (clear temporary copy)','إنشاء نسخة جديدة (مسح النسخة المؤقتة)'),'resume'=>elib_t('Start / resume','بدء / استكمال'),'single'=>elib_t('One ZIP file (estimated)','ملف ZIP واحد (تقديريًا)'),'multi'=>elib_t('Multiple numbered files','ملفات متعددة مرقمة'),'folders'=>elib_t('Folders','المجلدات'),'tabs'=>elib_t('Tabs and translations','التبويبات والترجمات'),'size'=>elib_t('Estimated uncompressed size','الحجم التقديري قبل الضغط'),'articles'=>elib_t('Articles','المقالات'),'tags'=>elib_t('Tags','الوسوم'),'media'=>elib_t('Images','الصور'),'parts'=>elib_t('ZIP parts','أجزاء ZIP'),'verified'=>elib_t('Articles verified','المقالات التي تمت مطابقتها'),'paused'=>elib_t('Paused. You can resume.','توقف مؤقتًا. يمكنك الاستكمال.'),'error'=>elib_t('Connection failed. Resume to retry the saved step.','تعذر الاتصال. اضغط استكمال لإعادة المحاولة.'))));
    }
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="elib_job_cancel">';wp_nonce_field('elib_job_cancel');if($s){echo '<input type="hidden" name="set" value="'.esc_attr($s['set']).'">';}submit_button($s&&$s['phase']==='ready'?elib_t('Start a new backup (clear temporary copy)','إنشاء نسخة جديدة (مسح النسخة المؤقتة)'):elib_t('Clear temporary export','مسح النسخة المؤقتة'),'secondary','submit',false,array('id'=>'elib-job-clear'));echo '</form></div>';
}
/** Conservative single-file budget: leave room for PHP arrays and ZIP assembly. */
function elib_job_single_candidate($s){
    $data=(int)$s['bytes']+strlen(elib_job_json($s['base']));$media=(int)$s['media_bytes'];
    $upload=min(120*MB_IN_BYTES,(int)wp_max_upload_size());
    $memory=ini_get('memory_limit');$limit=wp_convert_hr_to_bytes($memory);
    $need=6*$data+2*$media+24*MB_IN_BYTES;
    return $s['counts']['articles']['total']<=10000 && ($s['counts']['folders']['total']??count($s['folders']))<=2000 && $data<=8*MB_IN_BYTES && $media<=32*MB_IN_BYTES && count($s['media'])<=2000 && $data+$media+MB_IN_BYTES<=$upload && ($memory==='-1'||$limit-memory_get_usage(true)>$need);
}
/** Convert already audited parts, never reread mutable source image files. */
function elib_job_single($dir,$s){
    if(!elib_job_single_candidate($s)){return false;}
    $reader=new ELIB_Parts_Reader();$zip=new ZipArchive();$path=elib_job_path($dir,'single.zip');$tmp=$path.'.tmp';$opened=false;
    if(is_link($path)||is_link($tmp)){return false;}
    try{
        for($i=1;$i<=$s['total_parts'];$i++){if(!hash_equals($s['part_hashes'][$i],(string)hash_file('sha256',elib_job_path($dir,elib_parts_name($i))))){return false;}}
        $data=elib_restore_job_read($dir,$reader);$json=elib_job_json($data);
        if(strlen($json)>30*MB_IN_BYTES||$zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){return false;}$opened=true;
        if(!$zip->addFromString('library.json',$json)){return false;}
        foreach($data['media']??array() as $item){$raw=$reader->getFromName($item['entry']);if(!is_string($raw)||!hash_equals($item['sha256'],hash('sha256',$raw))||!$zip->addFromString($item['entry'],$raw)){return false;}unset($raw);}
        $closed=$zip->close();$opened=false;clearstatcache(true,$tmp);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        if(!$closed||filesize($tmp)>min(120*MB_IN_BYTES,wp_max_upload_size())||is_wp_error(elib_backup_verify_export($tmp,$data,$json))||!@rename($tmp,$path)){return false;}
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        @chmod($path,0600);return hash_file('sha256',$path);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    }finally{if($opened){$zip->close();}$reader->close();@unlink($tmp);}
}
