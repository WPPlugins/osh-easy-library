<?php
/** Explicit disaster recovery: derive a new, labelled archive without writing to the library. */
if (!defined('ABSPATH')) {exit;}
// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
function elib_recovery_fail($en,$ar){throw new RuntimeException(elib_t($en,$ar));}
function elib_recovery_part($dir,$base,$i){
    $path=$dir.DIRECTORY_SEPARATOR.elib_parts_name($i);
    if(!is_file($path)||is_link($path)||filesize($path)>64*MB_IN_BYTES){return false;}
    $z=new ZipArchive();if($z->open($path)!==true){return false;}
    $ok=false;try{$m=elib_parts_inspect($z);$ok=elib_parts_same_set($base,$m)&&$m['index']===$i;return $ok?$z:false;}finally{if(!$ok){$z->close();}}
}
function elib_recovery_manifest($dir,$base){
    $z=elib_recovery_part($dir,$base,1);
    if($z){try{$raw=$z->getFromName('library.json');return $base['format']==='easy-library-parts-v2'?elib_parts_v2_header($raw,$base['count']):array('base'=>json_decode($raw,true,50),'chunks'=>array());}finally{$z->close();}}
    if($base['format']!=='easy-library-parts-v2'){return false;}
    foreach(elib_parts_staged_paths($dir) as $path){$raw=elib_parts_manifest_path($path,$base);if($raw){return elib_parts_v2_header($raw,$base['count']);}}
    return false;
}
/** Caller holds the staging lock. Only manifest-authenticated records and images are copied.
 * Work directory is private, newly created, and is never the original staging directory. */
function elib_recovery_collect($dir,$work){
    $info=elib_parts_stage_info($dir);$base=$info['base']??false;
    $h=$base?elib_recovery_manifest($dir,$base):false;
    if(!$h||!is_array($h['base']??null)||($h['base']['format']??'')!=='easy-library-backup-v1'||!is_array($h['base']['settings']??null)){
        elib_recovery_fail('A verified manifest is required for safe recovery (part-001.zip or a redundant copy).','يلزم فهرس سليم للتحقق من البيانات، من الجزء الأول أو نسخة مكررة منه.');
    }
    $data=$h['base'];$kinds=array('folders','tags','articles','media');$expected=array();
    foreach($kinds as $kind){if(!isset($data[$kind])){$data[$kind]=array();}if(!is_array($data[$kind])){elib_recovery_fail('Invalid record inventory.','فهرس السجلات غير صالح.');}$expected[$kind]=count($data[$kind]);}
    foreach($h['chunks'] as $c){$expected[$c['kind']]+=$c['count'];}
    if($base['format']==='easy-library-parts-v1'&&($expected['articles']>10000||$expected['folders']>2000||$expected['media']>elib_parts_media_limit())){elib_recovery_fail('Backup exceeds the current recovery limits.','النسخة تتجاوز حدود الاسترداد الحالية.');}
    $report=array('format'=>'easy-library-partial-recovery-v1','source_set'=>$base['set'],'source_parts'=>$base['count'],'created_utc'=>gmdate('c'),'expected'=>$expected,'missing_parts'=>array(),'invalid_parts'=>array(),'reparented_folders'=>0,'articles_with_missing_folders'=>0,'omitted_images'=>0,'prior_recovery'=>isset($data['recovery_report']));
    if(!in_array(1,$info['received'],true)){if(is_file($dir.DIRECTORY_SEPARATOR.elib_parts_name(1))){$report['invalid_parts'][]=1;}else{$report['missing_parts'][]=1;}}
    // Index paths only, not uncompressed media content. Ambiguous names are never chosen arbitrarily.
    $entries=array();$ambiguous=array();
    for($i=2;$i<=$base['count'];$i++){
        $path=$dir.DIRECTORY_SEPARATOR.elib_parts_name($i);
        if(!is_file($path)){$report['missing_parts'][]=$i;continue;}
        $z=elib_recovery_part($dir,$base,$i);if(!$z){$report['invalid_parts'][]=$i;continue;}
        try{
            $c=$h['chunks'][$i-2]??null;
            if($c){
                elib_parts_require_room(9.0*$c['bytes']+2048.0*$c['count']);
                $records=elib_parts_record_entries($z)?elib_parts_v2_decode($z->getFromName('records.json'),$c):false;
                if($records===false){$report['invalid_parts'][]=$i;continue;}
                elib_parts_require_room(8.0*$c['bytes']+2048.0*$c['count']);foreach($records as $record){$data[$c['kind']][]=$record;}
                unset($records);continue;
            }
            if($z->statName('records.json')){$report['invalid_parts'][]=$i;continue;}
            for($j=0;$j<$z->numFiles;$j++){
                $s=$z->statIndex($j);$n=$s['name'];if($n==='part.json'||$n==='recovery.json'){continue;}
                if(isset($entries[$n])){$ambiguous[$n]=true;continue;}
                $entries[$n]=$i;
                if(!elib_parts_capacity(array('media'=>count($entries)))){throw new RuntimeException(elib_parts_resource_error()->get_error_message());}
            }
        }finally{$z->close();}
    }
    // Missing folders must not cause loss of healthy articles or child folders.
    $folder_ids=array();foreach($data['folders'] as $f){if(!is_array($f)||!isset($f['id'])||!is_numeric($f['id'])||(int)$f['id']<1||isset($folder_ids[(int)$f['id']])){elib_recovery_fail('Invalid or duplicate folder record.','سجل مجلد غير صالح أو مكرر.');}$folder_ids[(int)$f['id']]=true;}
    foreach($data['folders'] as &$f){if(!empty($f['parent'])&&!isset($folder_ids[(int)$f['parent']])){$f['parent']=0;$report['reparented_folders']++;}}unset($f);
    foreach($data['articles'] as &$a){
        if(!is_array($a)){elib_recovery_fail('Invalid article record.','سجل مقال غير صالح.');}
        $original=(array)($a['folders']??array());$kept=array();
        foreach($original as $id){if(is_numeric($id)&&isset($folder_ids[(int)$id])){$kept[]=(int)$id;}}
        if(count($kept)!==count($original)){$report['articles_with_missing_folders']++;$a['folders']=$kept;}
    }unset($a);
    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
    $valid=elib_backup_validate($data,$base['format']==='easy-library-parts-v2');if(is_wp_error($valid)){throw new RuntimeException($valid->get_error_message());}
    // Validate every surviving image individually, not just its ZIP structure. The original URLs remain in article text when a binary is missing.
    $items=$data['media'];$data['media']=array();$seen_sources=array();$seen_entries=array();$bytes=0;
    foreach($items as $item){
        if(!is_array($item)||!is_string($item['source']??null)||$item['source']===''||!is_string($item['entry']??null)||!preg_match('~^media/[a-f0-9]{40}-[a-zA-Z0-9._-]{1,160}$~D',$item['entry'])||!is_string($item['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$item['sha256'])){continue;}
        $n=$item['entry'];$source=$item['source'];
        if(isset($seen_sources[$source])||isset($seen_entries[$n])){elib_recovery_fail('Duplicate image mapping. Safe recovery stopped.','سجل صورة مكرر. أُوقف الاسترداد الآمن.');}
        $seen_sources[$source]=true;$seen_entries[$n]=true;
        if(!isset($entries[$n])||isset($ambiguous[$n])){continue;}
        $z=elib_recovery_part($dir,$base,$entries[$n]);if(!$z){continue;}
        try{$stat=$z->statName($n);if($stat&&$stat['size']>0&&$stat['size']<=32*MB_IN_BYTES){elib_parts_require_room(4.0*$stat['size']);}$content=$stat&&$stat['size']>0&&$stat['size']<=32*MB_IN_BYTES?$z->getFromName($n):false;}
        finally{$z->close();}
        if(!is_string($content)||strlen($content)!==(int)$stat['size']||!hash_equals($item['sha256'],hash('sha256',$content))){$report['invalid_parts'][]=$entries[$n];continue;}
        $info=@getimagesizefromstring($content);$mime=wp_check_filetype('sample.'.strtolower(pathinfo($n,PATHINFO_EXTENSION)))['type'];
        if(!$info||!in_array($mime,array('image/jpeg','image/png','image/gif','image/webp','image/avif'),true)||$mime!==($item['type']??null)||$mime!==($info['mime']??null)){$report['invalid_parts'][]=$entries[$n];continue;}
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
        $bytes+=strlen($content);if(!elib_parts_disk_room($work,strlen($content))){throw new RuntimeException(elib_parts_resource_error()->get_error_message());}
        $file=$work.DIRECTORY_SEPARATOR.'recovered-media-'.count($data['media']).'.tmp';
        if(file_put_contents($file,$content,LOCK_EX)!==strlen($content)){elib_recovery_fail('Could not write recovered media. No recovery archive was created.','تعذر حفظ الوسائط المستردة. لم تُنشأ نسخة استرداد.');}
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        @chmod($file,0600);unset($content);$item['file']=$file;$data['media'][]=$item;
    }
    $report['invalid_parts']=array_values(array_unique($report['invalid_parts']));sort($report['invalid_parts']);
    $report['omitted_images']=$expected['media']-count($data['media']);
    $report['recovered']=array();foreach($kinds as $kind){$report['recovered'][$kind]=count($data[$kind]);}
    $data['recovery_report']=$report;
    return $data;
}
function elib_recovery_cleanup($work){
    if(!$work||!is_dir($work)||is_link($work)){return;}
    elib_parts_clear($work);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    foreach(glob($work.DIRECTORY_SEPARATOR.'recovered-media-*.tmp')?:array() as $p){if(preg_match('/^recovered-media-[0-9]+\.tmp$/D',basename($p))){@unlink($p);}}
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    @rmdir($work);
}
/** Authenticated download of a newly built backup set. Original staged parts are untouched. */
function elib_recovery_download($dir){
    if(!current_user_can('manage_options')){wp_die('Not allowed.','',array('response'=>403));}
    check_admin_referer('elib_parts_stage');
    if((isset($_POST['elib_confirm_partial'])&&is_string($_POST['elib_confirm_partial'])?sanitize_text_field(wp_unslash($_POST['elib_confirm_partial'])):'')!=='1'){elib_recovery_fail('Confirm that this is a partial recovery.','أكد أنك تريد الاسترداد الجزئي.');}
    $root=elib_parts_temp_root();$work=$root?$root.DIRECTORY_SEPARATOR.'elib-recovery-'.bin2hex(random_bytes(16)):false;
    if(!$work||!elib_parts_make_dir($work)){elib_recovery_fail('Private recovery workspace unavailable.','مساحة الاسترداد الخاصة غير متاحة.');}
    register_shutdown_function('elib_recovery_cleanup',$work);
    try{
        $data=elib_recovery_collect($dir,$work);
        $out=elib_parts_build($work,$data);
        if(is_wp_error($out)){throw new RuntimeException($out->get_error_message());}
        if(!$out){elib_recovery_fail('Could not build and verify the recovery set within the current limits. Original parts were retained.','تعذر إنشاء نسخة الاسترداد والتحقق منها ضمن الحدود الحالية. تم الاحتفاظ بالأجزاء الأصلية.');}
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        nocache_headers();header('X-Content-Type-Options: nosniff');header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="easy-library-PARTIAL-recovery-'.gmdate('Y-m-d-His').'.zip"');header('Content-Length: '.filesize($out));readfile($out);
    }finally{elib_recovery_cleanup($work);}
}
function elib_recovery_report_ui($dir,$base){
    $h=elib_recovery_manifest($dir,$base);$r=$h['base']['recovery_report']??null;
    if(!is_array($r)||($r['format']??'')!=='easy-library-partial-recovery-v1'){return;}
    echo '<div class="notice notice-warning inline"><p><strong>'.esc_html(elib_t('Partial recovery archive — not the complete original library.','نسخة استرداد جزئي — ليست المكتبة الأصلية الكاملة.')).'</strong></p><p>';
    foreach(array('articles'=>elib_t('Articles','المقالات'),'folders'=>elib_t('Folders','المجلدات'),'tags'=>elib_t('Tags','الوسوم'),'media'=>elib_t('Images','الصور')) as $k=>$label){echo esc_html($label).': <bdi dir="ltr">'.esc_html((int)($r['recovered'][$k]??0).' / '.(int)($r['expected'][$k]??0)).'</bdi> &nbsp; ';}
    echo '</p><p>'.esc_html(sprintf(elib_t('Missing parts: %d; invalid parts: %d; folders moved to root: %d; articles with missing folder links: %d. Missing images may leave original URLs in text. Review access and structure before making the site public.','أجزاء مفقودة: %d؛ أجزاء غير صالحة: %d؛ مجلدات نُقلت إلى المستوى الرئيسي: %d؛ مقالات فقدت بعض روابط المجلدات: %d. قد تبقى روابط الصور المفقودة في النصوص. راجع الوصول والتسلسل قبل إتاحة الموقع للزوار.'),count((array)($r['missing_parts']??array())),count((array)($r['invalid_parts']??array())),(int)($r['reparented_folders']??0),(int)($r['articles_with_missing_folders']??0))).'</p></div>';
}

/** Build a verified derived set on the server and hand it to the existing journaled restore. */
function elib_recovery_start_direct($dir,$user){
    $work=$dir.DIRECTORY_SEPARATOR.'recovery-ready';
    if(get_option('elib_restore_lock',false)||!elib_backup_empty()){elib_recovery_fail('Restore requires an empty library.','الاستعادة تتطلب مكتبة فارغة.');}
    elib_recovery_cleanup($work);if(!elib_parts_make_dir($work)){elib_recovery_fail('Private recovery workspace unavailable.','مساحة الاسترداد الخاصة غير متاحة.');}
    try{
        $data=elib_recovery_collect($dir,$work);
        if(!array_sum($data['recovery_report']['recovered'])){elib_recovery_fail('No verified data to recover.','لا توجد بيانات سليمة للاسترداد.');}
        // Do not publish recovered articles before reviewing missing hierarchy/access.
        $data['recovery_report']['drafted_articles']=0;foreach($data['articles'] as &$article){if(in_array($article['status']??'',array('publish','future'),true)){$article['status']='draft';$data['recovery_report']['drafted_articles']++;}}unset($article);
        $out=elib_parts_build($work,$data,false);if(is_wp_error($out)){throw new RuntimeException($out->get_error_message());}if(!$out){elib_recovery_fail('Could not prepare verified recovery files. Originals retained.','تعذر تجهيز ملفات الاسترداد السليمة. تم الاحتفاظ بالأجزاء الأصلية.');}
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        foreach(glob($work.DIRECTORY_SEPARATOR.'recovered-media-*.tmp')?:array() as $file){@unlink($file);}
        elib_restore_job_begin($work,$user,true);
    }catch(Throwable $e){if(!get_option('elib_restore_lock',false)){elib_recovery_cleanup($work);}throw $e;}
}
