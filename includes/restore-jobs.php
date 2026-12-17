<?php
/** Resumable multipart restore with selective V2 record reads. Initial validation remains bounded. */
if (!defined('ABSPATH')) {exit;}
// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
function elib_restore_job_fail($en,$ar){throw new RuntimeException(elib_t($en,$ar));}
// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
function elib_restore_job_check($result){if(is_wp_error($result)){throw new RuntimeException($result->get_error_message());}return $result;}
function elib_restore_job_owned($user){
    $j=get_option('elib_restore_journal',false);
    return get_option('elib_restore_lock',false)&&is_array($j)&&isset($j['job'])&&(int)($j['job']['owner']??0)===(int)$user;
}
function elib_restore_job_folder_order($folders){
    $children=array();$ordered=array();
    foreach($folders as $f){$children[(int)($f['parent']??0)][]=$f;}
    $queue=$children[0]??array();
    for($i=0;$i<count($queue);$i++){
        $f=$queue[$i];$ordered[]=$f;
        foreach($children[(int)$f['id']]??array() as $child){$queue[]=$child;}
    }
    if(count($ordered)!==count($folders)){elib_restore_job_fail('Invalid folder hierarchy.','تسلسل المجلدات غير صالح.');}
    return $ordered;
}
function elib_restore_job_digest($data){return hash('sha256',elib_job_json($data));}
function elib_restore_job_read($dir,$reader){
    if(!$reader->open($dir)){elib_restore_job_fail('Parts are missing, mixed, invalid or exceed the limits.','أجزاء مفقودة أو مختلطة أو غير صالحة أو تتجاوز الحدود.');}
    $data=$reader->data();elib_restore_job_check(elib_backup_validate($data,true));
    elib_restore_job_check(elib_backup_zip_inventory($data,$reader));
    $sources=array();
    foreach($data['media']??array() as $item){
        if(!is_array($item)||!is_string($item['source']??null)||$item['source']===''||isset($sources[$item['source']])||!is_string($item['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$item['sha256'])){elib_restore_job_fail('Invalid or duplicate image mapping or checksum.','سجل صورة أو بصمة رقمية غير صالحة أو مكررة.');}
        $sources[$item['source']]=true;
    }
    return $data;
}
/** Read only the requested V2 record chunks. The complete set is validated before
 * creating the journal. Each chunk is checked against the pinned header before use.
 * Legacy V1 and jobs started before this release retain the original reader. */
class ELIB_Restore_Batch_Reader extends ELIB_Parts_Reader {
    private $dir,$base,$header,$media_entries=array(),$media_indexed=false;
    private function invalid(){elib_restore_job_fail('Backup parts changed, are missing or invalid. Restore stopped.','تغيرت أجزاء النسخة أو فُقدت أو أصبحت غير صالحة. توقفت الاستعادة.');}
    private function part($index){
        $path=$this->dir.DIRECTORY_SEPARATOR.elib_parts_name($index);
        if(!is_file($path)||is_link($path)||filesize($path)>64*MB_IN_BYTES){$this->invalid();}
        $zip=new ZipArchive();if($zip->open($path)!==true){$this->invalid();}
        $ok=false;
        try{$m=elib_parts_inspect($zip);$ok=elib_parts_same_set($this->base,$m)&&$m['index']===$index;if(!$ok){$this->invalid();}return $zip;}
        finally{if(!$ok){$zip->close();}}
    }
    public function open_batch($dir,$set,$digest){
        $this->dir=$dir;$this->base=elib_parts_read_meta($dir.DIRECTORY_SEPARATOR.elib_parts_name(1));
        if(!$this->base||$this->base['index']!==1||$this->base['format']!=='easy-library-parts-v2'||!hash_equals($set,$this->base['set'])||!hash_equals($digest,$this->base['manifest_sha256'])){$this->invalid();}
        $zip=$this->part(1);
        try{$this->header=elib_parts_v2_header($zip->getFromName('library.json'),$this->base['count']);if(!$this->header){$this->invalid();}}
        finally{$zip->close();}
    }
    public function settings_data(){return $this->header['base'];}
    public function records($kind,$offset,$limit){
        if($limit===0){return array();}
        $out=array();$start=0;
        foreach($this->header['chunks'] as $c){
            if($c['kind']!==$kind){continue;}
            $end=$start+$c['count'];
            if($end>$offset&&$start<$offset+$limit){
                $records=$this->chunk($c);
                $first=max(0,$offset-$start);$n=min($c['count']-$first,$offset+$limit-max($start,$offset));
                foreach(array_slice($records,$first,$n) as $record){$out[]=$record;}
                unset($records);
            }
            $start=$end;
            if(count($out)===$limit){break;}
        }
        if(count($out)!==$limit){$this->invalid();}
        return $out;
    }
    private function chunk($c){
        $zip=$this->part($c['index']);
        try{
            $stat=$zip->statName('records.json');
            if(!elib_parts_record_entries($zip)||!$stat||$stat['size']!==$c['bytes']){$this->invalid();}
            elib_parts_require_room(9.0*$c['bytes']+2048.0*$c['count']);
            $records=elib_parts_v2_decode($zip->getFromName('records.json'),$c);
            if($records===false){$this->invalid();}
            return $records;
        }finally{$zip->close();}
    }
    /** Validate every record chunk without assembling article bodies into one array.
     * Folder graph, article IDs and media inventory remain bounded in memory.
     * This is still synchronous preflight, not an unlimited-format reader. */
    public function preflight($verify_images=false){
        $base=$this->settings_data();elib_restore_job_check(elib_backup_validate($base));
        $totals=array('folders'=>0,'tags'=>0,'articles'=>0,'media'=>0);$folder_bytes=0;
        foreach($this->header['chunks'] as $c){$totals[$c['kind']]+=$c['count'];if($c['kind']==='folders'){$folder_bytes+=$c['bytes'];}}
        if(!elib_parts_capacity($totals,$this->base['count'],6.0*$folder_bytes)){elib_parts_resource_fail();}
        $folders=$this->records('folders',0,$totals['folders']);
        $folder_ids=elib_restore_job_check(elib_backup_validate_folders($folders));unset($folders);
        $article_ids=array();$sources=array();$entries=array();$this->index_media();$created=array();
        foreach($this->header['chunks'] as $c){
            if($c['kind']==='folders'){continue;}
            $records=$this->chunk($c);
            if($c['kind']==='articles'){elib_restore_job_check(elib_backup_validate_articles($records,$folder_ids,$article_ids));}
            elseif($c['kind']==='media'){
                foreach($records as $item){
                    $source=$item['source']??null;$entry=$item['entry']??null;
                    if(!is_string($source)||$source===''||isset($sources[$source])||!is_string($entry)||!isset($this->media_entries[$entry])||isset($entries[$entry])||!is_string($item['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$item['sha256'])){$this->invalid();}
                    $sources[$source]=true;$entries[$entry]=true;
                }
                if($verify_images){elib_restore_job_check(elib_backup_restore_media(array('media'=>$records),$this,$created,true,true));}
            }
            unset($records);
        }
        if(count($entries)!==count($this->media_entries)){$this->invalid();}
        return $totals;
    }
    private function index_media(){
        if($this->media_indexed){return;}
        $entries=array();$total=0;
        for($i=count($this->header['chunks'])+2;$i<=$this->base['count'];$i++){
            $zip=$this->part($i);
            try{
                for($j=0;$j<$zip->numFiles;$j++){
                    $stat=$zip->statIndex($j);$name=$stat['name'];if($name==='part.json'||$name==='recovery.json'){continue;}
                    if($name==='records.json'||isset($entries[$name])){$this->invalid();}
                    $entries[$name]=$i;$total+=$stat['size'];
                    if(!elib_parts_capacity(array('media'=>count($entries)))){elib_parts_resource_fail();}
                }
            }finally{$zip->close();}
        }
        $this->media_entries=$entries;$this->media_indexed=true;
    }
    public function statName($name){
        $this->index_media();if(!isset($this->media_entries[$name])){return false;}
        $zip=$this->part($this->media_entries[$name]);try{return $zip->statName($name);}finally{$zip->close();}
    }
    public function getFromName($name){
        $this->index_media();if(!isset($this->media_entries[$name])){return false;}
        $zip=$this->part($this->media_entries[$name]);try{return $zip->getFromName($name);}finally{$zip->close();}
    }
}
/** Caller holds staging directory lock. No content is created in this request. */
function elib_restore_job_begin($dir,$user,$recovery_stage=false){
    if(!elib_restore_mutex()){elib_restore_job_fail('Restore is busy or database lock unavailable.','الاستعادة مشغولة أو قفل قاعدة البيانات غير متاح.');}
    $reader=new ELIB_Parts_Reader();
    try{
        if(get_option('elib_restore_lock',false)||!elib_backup_empty()){elib_restore_job_fail('Restore requires an empty library and no interrupted restore.','الاستعادة تتطلب مكتبة فارغة وعدم وجود استعادة متوقفة.');}
        $info=elib_parts_stage_info($dir);$base=$info['base']??null;
        if(!$base){elib_restore_job_fail('No valid manifest.','لا يوجد فهرس صالح.');}
        if($base['format']==='easy-library-parts-v2'){
            $reader=new ELIB_Restore_Batch_Reader();$reader->open_batch($dir,$base['set'],$base['manifest_sha256']);
            $counts=$reader->preflight();$data=$reader->settings_data();
        }else{
            $data=elib_restore_job_read($dir,$reader);$counts=array();foreach(array('folders','tags','articles','media') as $kind){$counts[$kind]=count((array)($data[$kind]??array()));}
        }
        $totals=array('verify'=>$counts['media'],'media'=>$counts['media'],'folders'=>$counts['folders'],'tags'=>$counts['tags'],'articles'=>$counts['articles'],'settings'=>1);
        foreach(array('folders','tags','articles','media') as $kind){$totals['check_'.$kind]=$totals[$kind];}
        $missing=new stdClass();$previous=array();
        foreach(elib_restore_setting_keys() as $key){$v=get_option($key,$missing);$previous[$key]=array('exists'=>$v!==$missing,'value'=>$v===$missing?null:$v);}
        $job=array('owner'=>(int)$user,'set'=>$base['set'],'digest'=>elib_restore_job_digest($data),'phase'=>'verify','cursor'=>0,'done'=>0,'seq'=>0,'inflight'=>false,'checkpoint_v2'=>true,'totals'=>$totals,'folders'=>array(),'images'=>array(),'verified_report'=>array('articles'=>0,'tabs'=>0,'folders'=>0,'tags'=>0,'media'=>0));
        if($base['format']==='easy-library-parts-v2'){$job['batch_header']=$base['manifest_sha256'];}
        if(($data['recovery_report']['format']??'')==='easy-library-partial-recovery-v1'){$job['partial_recovery']=true;$job['recovery_report']=$data['recovery_report'];}
        if($recovery_stage){$job['recovery_stage']=true;}
        $j=array('version'=>1,'state'=>'running','pending'=>'','created'=>array('media'=>array(),'folders'=>array(),'articles'=>array(),'tags'=>array()),'previous'=>$previous,'job'=>$job);
        delete_option('elib_restore_journal');elib_restore_batch_clear();
        if(get_option('elib_restore_journal',false)!==false||!add_option('elib_restore_lock',time(),'',false)){elib_restore_job_fail('Restore lock unavailable.','قفل الاستعادة غير متاح.');}
        elib_restore_write_journal($j);delete_transient('elib_last_partial_'.$user);delete_transient('elib_last_verified_'.$user);
    }finally{unset($GLOBALS['elib_restore_batch_context']);$reader->close();elib_restore_mutex(true);}
}
function elib_restore_job_status($job){
    $labels=array('verify'=>elib_t('Verify images','التحقق من الصور'),'media'=>elib_t('Restore images','استعادة الصور'),'folders'=>elib_t('Restore folders','استعادة المجلدات'),'tags'=>elib_t('Restore tags','استعادة الوسوم'),'articles'=>elib_t('Restore articles','استعادة المقالات'),'settings'=>elib_t('Restore settings','استعادة الإعدادات'),'check_folders'=>elib_t('Verify restored folders','مطابقة المجلدات المستعادة'),'check_tags'=>elib_t('Verify restored tags','مطابقة الوسوم المستعادة'),'check_articles'=>elib_t('Verify restored articles and tabs','مطابقة المقالات والتبويبات المستعادة'),'check_media'=>elib_t('Verify restored images','مطابقة الصور المستعادة'),'ready'=>!empty($job['partial_recovery'])?elib_t('Partial recovery completed','اكتمل الاسترداد الجزئي'):elib_t('Restore completed','اكتملت الاستعادة'));
    return array('phase'=>$job['phase'],'label'=>$labels[$job['phase']]??'','cursor'=>$job['cursor'],'phase_total'=>$job['totals'][$job['phase']]??0,'done'=>$job['done'],'total'=>array_sum($job['totals']),'seq'=>$job['seq']);
}
/** Detect added/deleted library records between requests. Edits to existing items are not a snapshot. */
function elib_restore_job_check_counts($created){
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
    $articles=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','pending','private','future','trash')",'elib_article'));
    if($articles===null||$wpdb->last_error||(int)$articles!==count($created['articles'])){elib_restore_job_fail('Article count changed during restore.','تغير عدد المقالات أثناء الاستعادة.');}
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded direct query for current source verification, lock or indexed lookup; stale cached results could invalidate the operation.
    $folders=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s",'elib_folder'));
    if($folders===null||$wpdb->last_error||(int)$folders!==count($created['folders'])){elib_restore_job_fail('Folder count changed during restore.','تغير عدد المجلدات أثناء الاستعادة.');}
}
/** Only a fully committed batch can be resumed. An interrupted mutation is never replayed. */
function elib_restore_job_step($dir,$user,$set,$seq){
    if(!elib_restore_mutex()){elib_restore_job_fail('Restore is busy. Retry later.','الاستعادة مشغولة. أعد المحاولة.');}
    $reader=new ELIB_Parts_Reader();
    try{
        $j=elib_restore_read_journal();$job=$j['job']??null;
        if(!get_option('elib_restore_lock',false)||!elib_restore_journal_valid($j)||!is_array($job)||$j['state']!=='running'||$job['owner']!==(int)$user||!hash_equals($job['set'],$set)){elib_restore_job_fail('Restore session is unavailable. Reload the backup page.','جلسة الاستعادة غير متاحة. أعد فتح صفحة النسخ الاحتياطي.');}
        if($job['inflight']||$j['pending']!==''){elib_restore_job_fail('A write batch was interrupted. Do not retry it; use the recovery options.','توقفت دفعة أثناء الكتابة. لا تكررها؛ استخدم خيارات الاسترداد.');}
        if($seq!==$job['seq']){return elib_restore_job_status($job);}
        $stage_dir=$dir;if(!empty($job['recovery_stage'])){$dir=$dir.DIRECTORY_SEPARATOR.'recovery-ready';if(!is_dir($dir)||is_link($dir)){elib_restore_job_fail('Recovery workspace unavailable.','مساحة الاسترداد غير متاحة.');}}
        $selective=isset($job['batch_header']);
        if($selective){
            $reader=new ELIB_Restore_Batch_Reader();$reader->open_batch($dir,$set,$job['batch_header']);$data=$reader->settings_data();
        }else{
            $data=elib_restore_job_read($dir,$reader);
            if(!hash_equals($job['digest'],elib_restore_job_digest($data))){elib_restore_job_fail('Backup data changed. Restore cannot continue.','تغيرت بيانات النسخة. لا يمكن متابعة الاستعادة.');}
        }
        $phase=$job['phase'];$cursor=$job['cursor'];$created=$j['created'];
        elib_restore_job_check_counts($created);
        $phases=array('verify','media','folders','tags','articles','settings','ready');
        $limits=array('verify'=>2,'media'=>1,'folders'=>25,'tags'=>25,'articles'=>10,'settings'=>1);
        if(isset($job['verified_report'])){array_splice($phases,-1,0,array('check_folders','check_tags','check_articles','check_media'));$limits+=array('check_folders'=>25,'check_tags'=>25,'check_articles'=>10,'check_media'=>2);}
        if(!isset($limits[$phase])){throw new RuntimeException('Invalid restore phase.');}
        $n=min($limits[$phase],$job['totals'][$phase]-$cursor);
        // Read and authenticate the next data batch before setting the durable write fence.
        $checking=strpos($phase,'check_')===0;$kind=$phase==='verify'?'media':($checking?substr($phase,6):$phase);$batch=array();
        if($n&&$phase!=='settings'){
            if($phase==='folders'){
                $folders=$selective?$reader->records('folders',0,$job['totals']['folders']):$data['folders'];
                $batch=array_slice(elib_restore_job_folder_order($folders),$cursor,$n);unset($folders);
            }else{$batch=$selective?$reader->records($kind,$cursor,$n):array_slice((array)($data[$kind]??array()),$cursor,$n);}
            if(count($batch)!==$n){elib_restore_job_fail('Incomplete restore batch.','دفعة استعادة غير مكتملة.');}
        }
        // Preflight image reads have no side effects; interrupted verification can simply be retried.
        if($phase==='verify'){
            if(!elib_backup_empty()){elib_restore_job_fail('Library is no longer empty.','لم تعد المكتبة فارغة.');}
            if($n){elib_restore_job_check(elib_backup_restore_media(array('media'=>$batch),$reader,$created,true,true));}
        }elseif($checking){
            if($n){$tabs=elib_restore_job_check(elib_restore_verify_records($kind,$batch,$created,$job['folders'],$job['images'],$cursor));$job['verified_report'][$kind]+=$n;$job['verified_report']['tabs']+=$tabs;}
        }elseif($n){
            // Durable fence before any write, even if a hook fails after inserting an object.
            $job['inflight']=true;$j['job']=$job;
            if(!empty($job['checkpoint_v2'])){elib_restore_batch_clear();}
            elib_restore_write_journal($j);
            if(!empty($job['checkpoint_v2'])){elib_restore_batch_begin($j);}
            list($palettes,$all_palettes,$registry)=elib_restore_registries($data);
            if($phase==='media'){
                $map=elib_restore_job_check(elib_backup_restore_media(array('media'=>$batch),$reader,$created,false,true));
                $job['images']+=$map;
            }elseif($phase==='folders'){
                elib_restore_job_check(elib_restore_folders(array('folders'=>$batch),$created,$job['folders'],$registry));
            }elseif($phase==='tags'){
                elib_restore_job_check(elib_restore_tags(array('tags'=>$batch),$created));
            }elseif($phase==='articles'){
                $count=elib_restore_job_check(elib_restore_articles(array('articles'=>$batch),$created,$job['folders'],$job['images'],$registry));
                if($count!==$n){throw new RuntimeException('Incomplete article batch.');}
            }elseif($phase==='settings'){
                elib_restore_job_check(elib_restore_settings($data,$palettes,$all_palettes,$registry));
            }
        }
        $latest=elib_restore_read_journal();
        if(!elib_restore_journal_valid($latest)||$latest['pending']!==''||$latest['created']!==$created){throw new RuntimeException('Restore journal mismatch.');}
        $job['cursor']+=$n;$job['done']+=$n;$job['seq']++;$job['inflight']=false;
        if($job['cursor']===$job['totals'][$phase]){$job['phase']=$phases[array_search($phase,$phases,true)+1];$job['cursor']=0;}
        $latest['job']=$job;
        if($job['phase']==='ready'){
            elib_restore_job_check_counts($created);
            if(count($created['articles'])!==$job['totals']['articles']||count($created['folders'])!==$job['totals']['folders']){elib_restore_job_fail('Restored record counts do not match the backup.','عدد السجلات المستعادة لا يطابق النسخة الاحتياطية.');}
            if(isset($job['verified_report'])){foreach(array('articles','folders','tags','media') as $kind){if($job['verified_report'][$kind]!==$job['totals'][$kind]){elib_restore_job_fail('Final verification is incomplete.','لم يكتمل التحقق النهائي.');}}}
            if(!empty($job['checkpoint_v2'])){list($palettes,$all_palettes,$registry)=elib_restore_registries($data);elib_restore_job_check(elib_restore_settings($data,$palettes,$all_palettes,$registry,true));$job['verified_report']['settings_checked']=true;$latest['job']=$job;}
            $latest['state']='committed';
        }
        elib_restore_write_journal($latest);
        unset($GLOBALS['elib_restore_batch_context']);
        if(!empty($job['checkpoint_v2'])){elib_restore_batch_clear();}
        if($job['phase']==='ready'){
            if(!elib_restore_finish()){elib_restore_job_fail('Content restored. Finish recovery from the backup page.','استُعيد المحتوى. أنهِ الاستعادة من صفحة النسخ الاحتياطي.');}
            $reader->close();elib_parts_clear($stage_dir);
            if(isset($job['verified_report'])){set_transient('elib_last_verified_'.$user,$job['verified_report'],DAY_IN_SECONDS);}
            if(!empty($job['recovery_report'])){set_transient('elib_last_partial_'.$user,$job['recovery_report'],DAY_IN_SECONDS);}
            set_transient('elib_backup_flash_'.$user,array('message'=>sprintf(!empty($job['partial_recovery'])?elib_t('Partial recovery completed: %d articles restored from the recovery archive, not the complete original. Review missing links and access before publishing.','اكتمل الاسترداد الجزئي: استُعيدت %d مقالة من نسخة الاسترداد، وليس من الأصل الكامل. راجع الروابط المفقودة وصلاحيات الوصول قبل النشر.'):elib_t('Restored %d articles. Review the folders, images and language URLs.','استُعيدت %d مقالة. راجع المجلدات والصور وروابط اللغات.'),$job['totals']['articles']),'error'=>false),90);
        }
        return elib_restore_job_status($job);
    }finally{unset($GLOBALS['elib_restore_batch_context']);$reader->close();elib_restore_mutex(true);}
}
function elib_restore_job_ajax(){
    if(!current_user_can('manage_options')){wp_send_json_error(array('message'=>'Not allowed.'),403);}
    check_ajax_referer('elib_restore_job_step','nonce');
    $user=get_current_user_id();$set=isset($_POST['set'])&&is_string($_POST['set'])?sanitize_text_field(wp_unslash($_POST['set'])):'';
    $raw_seq=isset($_POST['seq'])&&is_string($_POST['seq'])?sanitize_text_field(wp_unslash($_POST['seq'])):'';
    $seq=ctype_digit($raw_seq)?(int)$raw_seq:-1;
    $dir=elib_parts_dir($user);$lock=elib_parts_lock($dir);
    if(!$lock){wp_send_json_error(array('message'=>elib_t('Private staging is unavailable or busy.','مجلد الاستعادة المؤقت غير متاح أو مشغول.')),409);}
    $ok=false;
    try{$result=elib_restore_job_step($dir,$user,$set,$seq);$ok=true;}
    catch(Throwable $e){$result=array('message'=>$e instanceof RuntimeException?$e->getMessage():elib_t('Restore stopped. Review recovery options.','توقفت الاستعادة. راجع خيارات الاسترداد.'));}
    finally{elib_parts_unlock($lock);}
    if($ok){wp_send_json_success($result);}else{wp_send_json_error($result,409);}
}
add_action('wp_ajax_elib_restore_job_step','elib_restore_job_ajax');
function elib_restore_job_ui($j){
    if(!elib_restore_journal_valid($j)||$j['state']!=='running'||!isset($j['job'])){return;}
    $job=$j['job'];
    if($job['inflight']||$j['pending']!==''){echo '<p>'.esc_html(elib_t('A write batch was interrupted. Resume is disabled; use recovery below.','توقفت دفعة أثناء الكتابة. الاستكمال معطل؛ استخدم خيارات الاسترداد أدناه.')).'</p>';return;}
    if($job['owner']!==get_current_user_id()){echo '<p>'.esc_html(elib_t('Only the administrator who started this restore can resume it.','لا يمكن استكمال الاستعادة إلا بواسطة المسؤول الذي بدأها.')).'</p>';return;}
    echo '<div id="elib-restore-job"><h3>'.esc_html(elib_t('Progressive restore','الاستعادة التدريجية')).'</h3><p>'.esc_html(elib_t('Do not leave or close this page until restoration finishes. Leaving stops further batches. Return to resume from the last safe checkpoint if available. Do not edit the library or media until finished.','لا تغادر هذه الصفحة أو تغلقها حتى تكتمل الاستعادة. عند المغادرة يتوقف إرسال الدفعات التالية. يمكنك العودة والاستكمال من آخر نقطة آمنة إن أمكن. لا تعدّل المكتبة أو الوسائط حتى الاكتمال.')).'</p><p id="elib-restore-status" role="status" aria-live="polite"></p><progress id="elib-restore-progress" style="width:100%" max="1" value="0"></progress><p><button type="button" class="button button-primary" id="elib-restore-resume">'.esc_html(elib_t('Start / resume restore','بدء / استكمال الاستعادة')).'</button> <button type="button" class="button" id="elib-restore-pause" disabled>'.esc_html(elib_t('Pause','إيقاف مؤقت')).'</button></p><p id="elib-restore-message" role="alert"></p></div>';
    wp_enqueue_script('elib-restore-job',ELIB_URL.'assets/restore-job.js',array(),ELIB_VERSION,true);
    $auto=(bool)get_transient('elib_restore_auto_'.get_current_user_id());delete_transient('elib_restore_auto_'.get_current_user_id());
    wp_localize_script('elib-restore-job','elibRestoreJob',array('auto'=>$auto,'url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('elib_restore_job_step'),'set'=>$job['set'],'status'=>elib_restore_job_status($job),'paused'=>elib_t('Paused after the current request.','يتوقف العمل بعد انتهاء الطلب الحالي.'),'error'=>elib_t('Connection failed. Reload the page to check the saved state.','تعذر الاتصال. أعد فتح الصفحة للتحقق من الحالة المحفوظة.')));
}
