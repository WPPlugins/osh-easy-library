<?php
/** Bounded multipart portable backups (v1 and record-split v2). */
if (!defined('ABSPATH')) {exit;}
function elib_parts_error($en, $ar) {return new WP_Error('elib_parts',elib_t($en,$ar));}
function elib_parts_media_limit(){return 10000;}
function elib_parts_bytes_limit(){return 1024*MB_IN_BYTES;}
/** V2 has no fixed total record/part quota. Its current metadata and recovery
 * structures are still memory-resident, so reject work that is unsafe on this host.
 * These are conservative estimates, not a guarantee of available OS memory. */
function elib_parts_memory_budget(){
    $raw=trim((string)ini_get('memory_limit'));
    if($raw==='-1'||$raw===''){$limit=512*MB_IN_BYTES;} // finite safety budget on unbounded PHP
    else{
        $limit=(float)$raw;$unit=strtolower(substr($raw,-1));
        if($unit==='g'){$limit*=1024*MB_IN_BYTES;}elseif($unit==='m'){$limit*=MB_IN_BYTES;}elseif($unit==='k'){$limit*=1024;}
        if($limit<=0){$limit=512*MB_IN_BYTES;}
    }
    return max(0,$limit-memory_get_usage(true)-min(32*MB_IN_BYTES,$limit/4));
}
function elib_parts_room($bytes){return is_numeric($bytes)&&$bytes>=0&&$bytes<=elib_parts_memory_budget();}
function elib_parts_capacity($counts,$parts=0,$extra=0){
    // Account for simultaneous PHP arrays, journal serialization and lookup tables.
    $need=4096.0*$parts+512.0*($counts['articles']??0)+8192.0*($counts['folders']??0)+512.0*($counts['tags']??0)+8192.0*($counts['media']??0)+$extra;
    return elib_parts_room($need);
}
function elib_parts_resource_error(){return new WP_Error('elib_resources',elib_t('The available PHP memory, database or private storage cannot safely process this backup. No incomplete backup was approved. Use a host with more resources or a full database and uploads backup.','موارد ذاكرة PHP أو قاعدة البيانات أو التخزين الخاص لا تكفي لمعالجة هذه النسخة بأمان. لم تُعتمد نسخة ناقصة. استخدم استضافة بموارد أكبر أو نسخة كاملة لقاعدة البيانات والوسائط.'));}
class ELIB_Backup_Resource_Exception extends RuntimeException {}
// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
function elib_parts_resource_fail(){throw new ELIB_Backup_Resource_Exception(elib_parts_resource_error()->get_error_message());}
function elib_parts_require_room($bytes){if(!elib_parts_room($bytes)){elib_parts_resource_fail();}}
function elib_parts_disk_room($dir,$bytes){$free=@disk_free_space($dir);return $free!==false&&$bytes>=0&&$free>=$bytes+8*MB_IN_BYTES;}
function elib_parts_name($index){return sprintf('part-%03d.zip',$index);}
/** Compare canonical paths, including Windows case-insensitivity and path boundaries. */
function elib_parts_normalize_path($path){
    $path=rtrim(str_replace('\\','/',$path),'/').'/';
    return DIRECTORY_SEPARATOR==='\\'?strtolower($path):$path;
}
function elib_parts_path_within($path,$parent){
    return strpos(elib_parts_normalize_path($path),elib_parts_normalize_path($parent))===0;
}
/** Resolve and validate the raw server path, without changing valid filesystem characters. */
function elib_parts_document_root(){
    // Raw filesystem path: validate absolute syntax, reject control characters, resolve with realpath.
    if(!isset($_SERVER['DOCUMENT_ROOT'])){return '';}
    if(!is_string($_SERVER['DOCUMENT_ROOT'])){return false;}
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate the exact unslashed filesystem path below; reject any sanitization change, non-absolute path, control character or unresolved directory.
    $raw=wp_unslash($_SERVER['DOCUMENT_ROOT']);
    // Reject rather than alter paths containing characters removed by sanitization.
    $clean=sanitize_text_field($raw);
    if($clean!==$raw){return false;}
    $raw=$clean;
    if($raw===''){return '';}
    if(!is_string($raw)||preg_match('/[\x00-\x1f\x7f]/',$raw)||!preg_match('~^(?:[A-Za-z]:/|/)~',str_replace('\\','/',$raw))){return false;}
    $real=realpath($raw);
    return $real&&is_dir($real)?$real:false;
}
/** Resolve all known public directories. An unresolved configured path fails closed. */
function elib_parts_public_roots(){
    $uploads=wp_get_upload_dir();
    $document_root=elib_parts_document_root();if($document_root===false){return false;}
    $paths=array(ABSPATH,defined('WP_CONTENT_DIR')?WP_CONTENT_DIR:'',$uploads['basedir']??'',$document_root);
    $roots=array();
    foreach($paths as $path){
        if(!is_string($path)||trim($path)===''){continue;}
        $real=@realpath($path);
        if(!$real||!@is_dir($real)){
            // A new installation may not yet have an uploads folder. Resolve its existing parent.
            if($path===($uploads['basedir']??null)){
                $parent=@realpath(dirname($path));
                if($parent&&@is_dir($parent)){$real=$parent;}else{return false;}
            }else{return false;}
        }
        $roots[$real]=$real;
    }
    return array_values($roots);
}
/** Candidate roots must already exist and be outside EVERY known public tree. */
function elib_parts_temp_roots(){
    $public=elib_parts_public_roots();
    if(!$public){return array();}
    $candidates=array();
    if(defined('ELIB_PRIVATE_TEMP_DIR')){$candidates[]=ELIB_PRIVATE_TEMP_DIR;}
    $candidates[]=sys_get_temp_dir();
    $candidates[]=ini_get('upload_tmp_dir');
    if(defined('WP_TEMP_DIR')){$candidates[]=WP_TEMP_DIR;}
    // Local generally serves app/public; app is its non-public parent.
    $document_root=elib_parts_document_root();
    if($document_root){
        $candidates[]=dirname(rtrim(ABSPATH,'/\\'));
        $candidates[]=dirname(rtrim($document_root,'/\\'));
    }
    $roots=array();
    foreach($candidates as $candidate){
        if(!is_string($candidate)||trim($candidate)===''){continue;}
        $root=@realpath($candidate);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        if(!$root||!@is_dir($root)||!@is_writable($root)){continue;}
        foreach($public as $path){if(elib_parts_path_within($root,$path)){continue 2;}}
        $roots[$root]=$root;
    }
    return array_values($roots);
}
function elib_parts_temp_root(){
    foreach(elib_parts_temp_roots() as $root){
        // Test actual directory creation, not merely is_writable (ACLs/open_basedir).
        $probe=$root.DIRECTORY_SEPARATOR.'elib-probe-'.bin2hex(random_bytes(16));
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        if(elib_parts_make_dir($probe)){@rmdir($probe);return $root;}
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        if(is_dir($probe)&&!is_link($probe)){@rmdir($probe);}
    }
    return false;
}
function elib_parts_temp_message(){
    if(!elib_parts_public_roots()){
        return elib_t('Cannot resolve a public site directory. Check the hosting paths (WordPress, uploads and document root). No backup was created.','تعذر التحقق من أحد مسارات الموقع العام (ووردبريس أو الوسائط أو مجلد الويب). راجع مسارات الاستضافة. لم تُنشأ نسخة احتياطية.');
    }
    return elib_t('No writable private temporary directory could be created outside the public site folders. Ask your host for a private writable directory and set ELIB_PRIVATE_TEMP_DIR in wp-config.php if needed. No backup was created.','تعذر إنشاء مجلد مؤقت قابل للكتابة خارج مجلدات الموقع العام. عند الحاجة اطلب من الاستضافة مجلدًا خاصًا قابلًا للكتابة وحدده في ELIB_PRIVATE_TEMP_DIR داخل wp-config.php. لم تُنشأ نسخة احتياطية.');
}
function elib_parts_dir($user){
    global $wpdb;
    $name='elib-parts-'.hash_hmac('sha256',DB_NAME.'|'.$wpdb->prefix.'|'.(int)$user,wp_salt('nonce'));
    // Preserve sessions created in an earlier candidate directory after an update.
    foreach(elib_parts_temp_roots() as $root){
        $dir=$root.DIRECTORY_SEPARATOR.$name;
        if(is_dir($dir)&&!is_link($dir)&&elib_parts_make_dir($dir)){return $dir;}
    }
    $root=elib_parts_temp_root();
    return $root?$root.DIRECTORY_SEPARATOR.$name:false;
}
function elib_parts_make_dir($dir){
    if(!$dir||is_link($dir)){return false;}
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    if(!is_dir($dir)&&!@mkdir($dir,0700)){return false;}
    clearstatcache(true,$dir);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    if(!is_dir($dir)||is_link($dir)||!is_writable($dir)){return false;}
    $real=@realpath($dir);
    if(!$real||elib_parts_normalize_path($real)!==elib_parts_normalize_path($dir)){return false;}
    if(DIRECTORY_SEPARATOR==='/'){
        $mode=@fileperms($dir);
        if($mode===false||($mode&0077)!==0){return false;}
        if(function_exists('posix_geteuid')&&@fileowner($dir)!==posix_geteuid()){return false;}
    }
    return true;
}
/** Only remove the fixed set of filenames that this implementation creates. */
function elib_parts_clear($dir){
    if(!$dir||!is_dir($dir)||is_link($dir)){return;}
    // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    foreach(glob($dir.DIRECTORY_SEPARATOR.'part-*.zip')?:array() as $path){if(preg_match('/^part-[0-9]{3,}\.zip$/',basename($path))){@unlink($path);}}
    // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    @unlink($dir.DIRECTORY_SEPARATOR.'incoming.tmp');
    foreach(glob($dir.DIRECTORY_SEPARATOR.'incoming-*.zip')?:array() as $path){if(preg_match('/^incoming-[a-f0-9-]{36}\.zip$/',basename($path))){wp_delete_file($path);}}
    // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    @unlink($dir.DIRECTORY_SEPARATOR.'collection.zip');
    foreach(array('recovery-ready','review-work') as $child){$recovery=$dir.DIRECTORY_SEPARATOR.$child;if(is_dir($recovery)&&!is_link($recovery)){elib_recovery_cleanup($recovery);}}
}
function elib_parts_lock($dir){
    if(!elib_parts_make_dir($dir)){return false;}
    $path=$dir.DIRECTORY_SEPARATOR.'session.lock';if(is_link($path)){return false;}
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    $lock=@fopen($path,'c');
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    if(!$lock){return false;}if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);return false;}return $lock;
}
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
function elib_parts_unlock($lock){if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
function elib_parts_meta($zip){
    $s=$zip->statName('part.json');if(!$s||$s['size']>4096){return false;}
    $raw=$zip->getFromName('part.json');$m=is_string($raw)?json_decode($raw,true,8):null;
    if(!is_array($m)||!in_array($m['format']??'',array('easy-library-parts-v1','easy-library-parts-v2'),true)||!is_string($m['set']??null)||!preg_match('/^[a-f0-9]{32}$/D',$m['set'])||!is_string($m['manifest_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$m['manifest_sha256'])||!is_int($m['index']??null)||!is_int($m['count']??null)||$m['index']<1||$m['count']<1||($m['format']==='easy-library-parts-v1'&&$m['count']>64)||$m['index']>$m['count']){return false;}
    if($m['format']==='easy-library-parts-v2'&&!elib_parts_capacity(array(),$m['count'])){elib_parts_resource_fail();}
    return $m;
}
function elib_parts_same_set($a,$b){return $a&&$b&&$a['format']===$b['format']&&$a['set']===$b['set']&&$a['count']===$b['count']&&hash_equals($a['manifest_sha256'],$b['manifest_sha256']);}
/** Redundant manifest copies use the same SHA-256 as part 1. Bound added storage.
 * If the header is unusually large, keep a copy in the first record part only. */
function elib_parts_replica_needed($index,$count,$bytes){
    return $index>1&&($index===2||$bytes<=min(2*MB_IN_BYTES,intdiv(32*MB_IN_BYTES,max(1,$count-1))));
}
function elib_parts_record_entries($zip){return $zip->numFiles===($zip->statName('recovery.json')?3:2);}
function elib_parts_manifest_copy($zip,$m){
    if(!$m||$m['format']!=='easy-library-parts-v2'){return false;}
    $name=$m['index']===1?'library.json':'recovery.json';$st=$zip->statName($name);
    if(!$st||$st['size']<2||$st['size']>30*MB_IN_BYTES){return false;}
    elib_parts_require_room(9.0*$st['size']);$raw=$zip->getFromName($name);
    return is_string($raw)&&strlen($raw)===$st['size']&&hash_equals($m['manifest_sha256'],hash('sha256',$raw))&&elib_parts_v2_header($raw,$m['count'])?$raw:false;
}
function elib_parts_manifest_path($path,$base){
    $m=elib_parts_read_meta($path);if(!elib_parts_same_set($m,$base)){return false;}
    $z=new ZipArchive();if($z->open($path)!==true){return false;}
    try{return elib_parts_manifest_copy($z,$m);}finally{$z->close();}
}
/** Validate structure and uncompressed limits of one part, without extracting anything. */
function elib_parts_inspect($zip){
    $m=elib_parts_meta($zip);if(!$m||$zip->numFiles>502){return false;}
    $seen=array();$total=0;
    for($i=0;$i<$zip->numFiles;$i++){
        $s=$zip->statIndex($i);$n=$s['name']??null;
        if(!is_string($n)||isset($seen[$n])||!isset($s['size'])||$s['size']<0){return false;}$seen[$n]=true;
        if($n==='part.json'){continue;}
        if($n==='recovery.json'&&$m['index']>1&&$m['format']==='easy-library-parts-v2'){if($s['size']<2||$s['size']>30*MB_IN_BYTES){return false;}continue;}
        if($m['index']===1){if($n!=='library.json'||$s['size']>30*MB_IN_BYTES){return false;}}
        elseif($m['format']==='easy-library-parts-v2'&&$n==='records.json'){if($s['size']<2||$s['size']>30*MB_IN_BYTES){return false;}}
        else{if(!preg_match('~^media/[a-f0-9]{40}-[a-zA-Z0-9._-]{1,160}$~D',$n)||$s['size']<1||$s['size']>32*MB_IN_BYTES){return false;}$total+=$s['size'];if($total>60*MB_IN_BYTES){return false;}}
    }
    if($m['index']===1){
        if(count($seen)!==2||!isset($seen['library.json'])||!isset($seen['part.json'])){return false;}
        elib_parts_require_room(9.0*$zip->statName('library.json')['size']);$json=$zip->getFromName('library.json');if(!is_string($json)||!hash_equals($m['manifest_sha256'],hash('sha256',$json))){return false;}
        if($m['format']==='easy-library-parts-v2'&&!elib_parts_v2_header($json,$m['count'])){return false;}
    }else{
        $replica=isset($seen['recovery.json']);$payload=count($seen)-1-(int)$replica;
        if($payload<1||$payload>500||(isset($seen['records.json'])&&$payload!==1)){return false;}
        if($replica&&!elib_parts_manifest_copy($zip,$m)){return false;}
    }
    return $m;
}
function elib_parts_read_meta($path){
    if(!class_exists('ZipArchive')||!is_file($path)||is_link($path)||filesize($path)>64*MB_IN_BYTES){return false;}
    $z=new ZipArchive();if($z->open($path)!==true){return false;}
    try{return elib_parts_inspect($z);}finally{$z->close();}
}
/** v2 splits each record collection into independently hashed parts. The existing
 * restore engine still requires a bounded assembled payload; do not remove its limits. */
function elib_parts_split_records($data){
    $flags=JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES;
    $chunks=array();$manifest=array();$total=0;
    foreach(array('folders','tags','articles','media') as $kind){
        $records=$data[$kind]??array();unset($data[$kind]);
        if(!is_array($records)){return false;}
        $batch=array();$bytes=2;
        foreach($records as $record){
            $raw=wp_json_encode($record,$flags);if(!is_string($raw)){return false;}
            $size=strlen($raw)+1;
            if($batch&&(count($batch)>=500||$bytes+$size>8*MB_IN_BYTES)){
                $chunks[]=array('kind'=>$kind,'json'=>'['.implode(',',$batch).']','count'=>count($batch));$batch=array();$bytes=2;
                if(!elib_parts_capacity(array(),count($chunks))){return false;}
            }
            $batch[]=$raw;$bytes+=$size;
        }
        if($batch){$chunks[]=array('kind'=>$kind,'json'=>'['.implode(',',$batch).']','count'=>count($batch));}
        if(!elib_parts_capacity(array(),count($chunks))){return false;}
    }
    foreach($chunks as $i=>$chunk){
        $size=strlen($chunk['json']);$total+=$size;
        if($size>30*MB_IN_BYTES||!elib_parts_room(4.0*$total)){return false;}
        $manifest[]=array('index'=>$i+2,'kind'=>$chunk['kind'],'count'=>$chunk['count'],'bytes'=>$size,'sha256'=>hash('sha256',$chunk['json']));
    }
    $header=wp_json_encode(array('format'=>'easy-library-records-v2','base'=>$data,'chunks'=>$manifest),$flags);
    if(!is_string($header)||strlen($header)>30*MB_IN_BYTES){return false;}
    return array('header'=>$header,'chunks'=>$chunks);
}
function elib_parts_v2_header($raw,$count){
    if(!is_string($raw)||strlen($raw)>30*MB_IN_BYTES){return false;}
    elib_parts_require_room(8.0*strlen($raw));if(!elib_parts_capacity(array(),$count)){elib_parts_resource_fail();}
    $h=json_decode($raw,true,50);
    if(!is_array($h)||($h['format']??'')!=='easy-library-records-v2'||!is_array($h['base']??null)||($h['base']['format']??'')!=='easy-library-backup-v1'||!is_array($h['chunks']??null)||count($h['chunks'])>=$count){return false;}
    foreach(array('folders','tags','articles','media') as $k){if(array_key_exists($k,$h['base'])){return false;}$h['base'][$k]=array();}
    $i=2;$totals=array('folders'=>0,'tags'=>0,'articles'=>0,'media'=>0);
    if($h['chunks']&&array_keys($h['chunks'])!==range(0,count($h['chunks'])-1)){return false;}
    foreach($h['chunks'] as $c){
        if(!is_array($c)||($c['index']??null)!==$i++||!in_array($c['kind']??'',array('folders','tags','articles','media'),true)||!is_int($c['count']??null)||$c['count']<1||$c['count']>500||!is_int($c['bytes']??null)||$c['bytes']<2||$c['bytes']>30*MB_IN_BYTES||!is_string($c['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$c['sha256'])){return false;}
        $totals[$c['kind']]+=$c['count'];
    }
    // A nonempty media part must contain at least one declared image.
    if($count>1+count($h['chunks'])+$totals['media']){return false;}
    // Capacity for the full inventory is checked explicitly before full restore,
    // not here: a small surviving subset must remain recoverable on smaller hosts.
    // New writers record the source census independently of the chunk inventory. Older V2 headers remain supported.
    if(array_key_exists('source_totals',$h)){
        if(!is_array($h['source_totals'])||count($h['source_totals'])!==count($totals)){return false;}
        foreach($totals as $kind=>$n){if(($h['source_totals'][$kind]??null)!==$n){return false;}}
    }
    return $h;
}
function elib_parts_v2_decode($raw,$c){
    if(!is_string($raw)||strlen($raw)!==$c['bytes']||!hash_equals($c['sha256'],hash('sha256',$raw))){return false;}
    elib_parts_require_room(8.0*strlen($raw)+2048.0*$c['count']);
    $records=json_decode($raw,true,50);
    if(!is_array($records)||count($records)!==$c['count']||array_keys($records)!==range(0,$c['count']-1)){return false;}
    foreach($records as $record){if(!is_array($record)){return false;}}
    return $records;
}
/** Validate each incoming v2 data part against the staged first part. */
function elib_parts_v2_matches_header($first,$incoming,$meta){
    if($meta['format']!=='easy-library-parts-v2'||$meta['index']===1){return true;}
    $raw=elib_parts_manifest_path($first,$meta);
    $h=elib_parts_v2_header($raw,$meta['count']);
    if(!$h){return false;}
    $z=new ZipArchive();if($z->open($incoming)!==true){return false;}
    try{
        $c=$h['chunks'][$meta['index']-2]??null;
        if(!$c){return !$z->statName('records.json');}
        $stat=$z->statName('records.json');
        if($stat&&$stat['size']===$c['bytes']){elib_parts_require_room(9.0*$c['bytes']+2048.0*$c['count']);}
        return elib_parts_record_entries($z)&&$stat&&$stat['size']===$c['bytes']&&elib_parts_v2_decode($z->getFromName('records.json'),$c)!==false;
    }finally{$z->close();}
}
/** Presents the validated set as one read-only archive to the existing restore engine. */
class ELIB_Parts_Reader {
    public $numFiles=0;
    private $entries=array();private $names=array();private $assembled=null;private $archive_base=null;
    public function data(){if($this->assembled!==null){return $this->assembled;}$raw=$this->getFromName('library.json');return is_string($raw)?json_decode($raw,true,50):null;}
    public function open($dir){
        $base=elib_parts_read_meta($dir.DIRECTORY_SEPARATOR.elib_parts_name(1));if(!$base||$base['index']!==1){return false;}$this->archive_base=$base;
        $total=0;$header=null;$v2=$base['format']==='easy-library-parts-v2';
        for($i=1;$i<=$base['count'];$i++){
            $path=$dir.DIRECTORY_SEPARATOR.elib_parts_name($i);
            if(!is_file($path)||is_link($path)||filesize($path)>64*MB_IN_BYTES){return false;}
            $z=new ZipArchive();if($z->open($path)!==true){return false;}
            try{
            $m=elib_parts_inspect($z);if(!elib_parts_same_set($base,$m)||$m['index']!==$i){return false;}
            if($v2){
                if($i===1){$header=elib_parts_v2_header($z->getFromName('library.json'),$base['count']);if(!$header){return false;}$this->assembled=$header['base'];$assembled_bytes=0;foreach($header['chunks'] as $c){$assembled_bytes+=8.0*$c['bytes']+2048.0*$c['count'];}elib_parts_require_room($assembled_bytes);}
                elseif(isset($header['chunks'][$i-2])){
                    $c=$header['chunks'][$i-2];if(!elib_parts_record_entries($z)){return false;}
                    $stat=$z->statName('records.json');if(!$stat||$stat['size']!==$c['bytes']){return false;}
                    $records=elib_parts_v2_decode($z->getFromName('records.json'),$c);if($records===false){return false;}
                    $kind=$c['kind'];foreach($records as $record){$this->assembled[$kind][]=$record;}
                    if(!elib_parts_room(2*MB_IN_BYTES)){return false;}
                    continue;
                }elseif($z->statName('records.json')){return false;}
            }
            for($j=0;$j<$z->numFiles;$j++){
                $s=$z->statIndex($j);$n=$s['name'];if($n==='part.json'||$n==='recovery.json'){continue;}
                if(isset($this->entries[$n])){return false;}
                $this->entries[$n]=array('path'=>$path,'index'=>$i);$this->names[]=$n;$this->numFiles++;
                if($n!=='library.json'){$total+=$s['size'];}
                if((!$v2&&($this->numFiles>elib_parts_media_limit()+1||$total>elib_parts_bytes_limit()))||($v2&&!elib_parts_room(2048.0*$this->numFiles))){return false;}
            }
            }finally{$z->close();}
        }
        return true;
    }
    public function getNameIndex($i){return $this->names[$i]??false;}
    private function read_entry($n,$stat_only){
        $entry=$this->entries[$n]??null;$path=$entry['path']??null;if(!$path||!is_file($path)||is_link($path)||filesize($path)>64*MB_IN_BYTES){return false;}
        $z=new ZipArchive();if($z->open($path)!==true){return false;}
        try{$m=elib_parts_inspect($z);if(!elib_parts_same_set($this->archive_base,$m)||$m['index']!==$entry['index']){return false;}$stat=$z->statName($n);if(!$stat||$stat['size']<0||$stat['size']>32*MB_IN_BYTES){return false;}
            if($stat_only){return $stat;}elib_parts_require_room(2.0*$stat['size']);return $z->getFromName($n);
        }finally{$z->close();}
    }
    public function statName($n){return $this->read_entry($n,true);}
    public function getFromName($n){return $this->read_entry($n,false);}
    public function close(){$this->entries=array();$this->names=array();$this->numFiles=0;$this->assembled=null;$this->archive_base=null;}

}
function elib_parts_group($media){
    $groups=array(array());$bytes=0;
    foreach($media as $item){
        $size=filesize($item['file']);if($size===false||$size<1||$size>32*MB_IN_BYTES){return false;}
        $i=count($groups)-1;
        if($i===0||$bytes+$size>60*MB_IN_BYTES||count($groups[$i])>=500){$groups[]=array();$i++;$bytes=0;}
        $groups[$i][]=$item;$bytes+=$size;
    }
    return elib_parts_capacity(array('media'=>count($media)),count($groups))?$groups:false;
}
function elib_parts_build($dir,$data,$collection=true){
    $groups=elib_parts_group($data['media']);if($groups===false){return false;}
    foreach($data['media'] as &$item){unset($item['file']);}unset($item);
    $split=elib_parts_split_records($data);if(!$split){return false;}
    // First ZIP is a small manifest; record ZIPs follow, then media ZIPs.
    $groups=array_merge(array(array()),array_fill(0,count($split['chunks']),array()),array_slice($groups,1));
    if(!elib_parts_capacity(array(),count($groups))||!elib_parts_v2_header($split['header'],count($groups))){return false;}
    $m=array('format'=>'easy-library-parts-v2','set'=>bin2hex(random_bytes(16)),'manifest_sha256'=>hash('sha256',$split['header']),'count'=>count($groups),'index'=>1);
    foreach($groups as $i=>$group){
        $needed=strlen($split['header'])+strlen($split['chunks'][$i-1]['json']??'');foreach($group as $item){$needed+=filesize($item['file']);}if(!elib_parts_disk_room($dir,$needed+MB_IN_BYTES)){elib_parts_resource_fail();}
        $m['index']=$i+1;$path=$dir.DIRECTORY_SEPARATOR.elib_parts_name($i+1);$z=new ZipArchive();
        if($z->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){return false;}
        $ok=$z->addFromString('part.json',wp_json_encode($m));
        if($i>0&&elib_parts_replica_needed($i+1,count($groups),strlen($split['header']))){$ok=$ok&&$z->addFromString('recovery.json',$split['header']);}
        if($i===0){$ok=$ok&&$z->addFromString('library.json',$split['header']);}
        elseif(isset($split['chunks'][$i-1])){$ok=$ok&&$z->addFromString('records.json',$split['chunks'][$i-1]['json']);}
        foreach($group as $item){$ok=$ok&&$z->addFile($item['file'],$item['entry']);}
        $closed=$z->close();if(!$ok||!$closed||!elib_parts_read_meta($path)){return false;}
    }
    unset($split);
    if(!$collection){
        $reader=new ELIB_Restore_Batch_Reader();
        try{
            $reader->open_batch($dir,$m['set'],$m['manifest_sha256']);$counts=$reader->preflight(true);
            foreach($counts as $kind=>$n){if($n!==count((array)($data[$kind]??array()))){return false;}}
            return true;
        }finally{$reader->close();}
    }
    $reader=new ELIB_Parts_Reader();
    try{
        if(!$reader->open($dir)){return false;}
        $decoded=$reader->data();if($decoded!=$data||is_wp_error(elib_backup_validate($decoded,true))){return false;}unset($decoded);
        $created=array();$valid=elib_backup_restore_media($data,$reader,$created,true);
        if(is_wp_error($valid)){return $valid;}
    }finally{$reader->close();}
    $needed=0;foreach($groups as $i=>$group){$needed+=filesize($dir.DIRECTORY_SEPARATOR.elib_parts_name($i+1));}if(!elib_parts_disk_room($dir,$needed+MB_IN_BYTES)){elib_parts_resource_fail();}
    $out=$dir.DIRECTORY_SEPARATOR.'collection.zip';$z=new ZipArchive();
    if($z->open($out,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){return false;}
    $ok=true;
    foreach($groups as $i=>$group){$name=elib_parts_name($i+1);$ok=$ok&&$z->addFile($dir.DIRECTORY_SEPARATOR.$name,$name)&&$z->setCompressionName($name,ZipArchive::CM_STORE);}
    $closed=$z->close();if(!$ok||!$closed){return false;}
    if($z->open($out)!==true){return false;}
    try{
        if($z->numFiles!==count($groups)){return false;}
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
        foreach($groups as $i=>$group){$name=elib_parts_name($i+1);$stream=$z->getStream($name);if(!is_resource($stream)){return false;}$ctx=hash_init('sha256');$bytes=hash_update_stream($ctx,$stream);fclose($stream);$path=$dir.DIRECTORY_SEPARATOR.$name;$digest=hash_file('sha256',$path);if(!is_string($digest)||$bytes!==filesize($path)||!hash_equals($digest,hash_final($ctx))){return false;}}
    }finally{$z->close();}
    return $out;
}
function elib_parts_export($data,$include_media=true){
    $root=elib_parts_temp_root();if(!$root){elib_backup_flash(elib_parts_temp_message(),true);}
    $dir=$root.DIRECTORY_SEPARATOR.'elib-export-'.bin2hex(random_bytes(16));
    if(!elib_parts_make_dir($dir)){elib_backup_flash(elib_t('Cannot create a temporary backup directory.','تعذر إنشاء مجلد مؤقت للنسخة.'),true);}
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    register_shutdown_function(static function()use($dir){elib_parts_clear($dir);@rmdir($dir);});
    if($include_media){$result=elib_backup_media_map($data,true);if(is_wp_error($result)){elib_backup_flash($result->get_error_message(),true);}}
    $out=elib_parts_build($dir,$data);
    if(is_wp_error($out)){elib_backup_flash($out->get_error_message(),true);}
    if(!$out){elib_backup_flash(elib_t('Could not create and verify the complete backup set. No backup was downloaded.','تعذر إنشاء جميع أجزاء النسخة والتحقق منها. لم تُنزّل نسخة احتياطية.'),true);}
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    nocache_headers();header('X-Content-Type-Options: nosniff');header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="easy-library-parts-'.gmdate('Y-m-d-His').'.zip"');header('Content-Length: '.filesize($out));readfile($out);exit;
}
/** Staging is per administrator, outside the public directory, with a nonblocking file lock. */
function elib_parts_staged_paths($dir){return $dir?glob($dir.DIRECTORY_SEPARATOR.'part-*.zip')?:array():array();}
function elib_parts_stage_info($dir){
    if(!$dir||!is_dir($dir)||!elib_parts_make_dir($dir)){return false;}
    $first=$dir.DIRECTORY_SEPARATOR.elib_parts_name(1);$base=elib_parts_read_meta($first);$anchor=$first;
    if(!$base||$base['index']!==1){
        $base=false;
        foreach(elib_parts_staged_paths($dir) as $path){
            $m=elib_parts_read_meta($path);
            if($m&&basename($path)===elib_parts_name($m['index'])&&elib_parts_manifest_path($path,$m)){$base=$m;$anchor=$path;break;}
        }
    }
    if(!$base){return false;}
    $received=array();for($i=1;$i<=$base['count'];$i++){if(($i!==1||$anchor===$first)&&is_file($dir.DIRECTORY_SEPARATOR.elib_parts_name($i))){$received[]=$i;}}
    return array('base'=>$base,'received'=>$received,'anchor'=>$anchor);
}
function elib_parts_last_activity($dir){
    $latest=0;foreach(elib_parts_staged_paths($dir) as $p){clearstatcache(true,$p);$latest=max($latest,(int)@filemtime($p));}return $latest;
}
function elib_parts_cleanup($user){
    $dir=elib_parts_dir($user);if(!$dir||!is_dir($dir)){return;}$lock=elib_parts_lock($dir);
    if(!$lock){wp_schedule_single_event(time()+HOUR_IN_SECONDS,'elib_parts_cleanup',array($user));return;}
    try{if(elib_restore_job_owned($user)){wp_schedule_single_event(time()+HOUR_IN_SECONDS,'elib_parts_cleanup',array($user));return;}$last=elib_parts_last_activity($dir);if($last>time()-DAY_IN_SECONDS){wp_schedule_single_event($last+DAY_IN_SECONDS+60,'elib_parts_cleanup',array($user));}else{elib_parts_clear($dir);}}
    finally{elib_parts_unlock($lock);}
}
add_action('elib_parts_cleanup','elib_parts_cleanup');
/** Use WP upload validation, with a request-scoped private destination and no public URL. */
function elib_parts_handle_upload($u,$dir,$incoming){
    if(is_link($incoming)||file_exists($incoming)||!elib_parts_make_dir($dir)){return false;}
    $public=elib_parts_public_roots();if(!$public){return false;}
    foreach($public as $root){if(elib_parts_path_within($dir,$root)){return false;}}
    require_once ABSPATH.'wp-admin/includes/file.php';
    $name='incoming-'.wp_generate_uuid4().'.zip';
    $file=array('name'=>$name,'type'=>'application/zip','tmp_name'=>$u['tmp_name'],'error'=>UPLOAD_ERR_OK,'size'=>filesize($u['tmp_name']));
    $route=static function($paths) use($dir){return array('path'=>$dir,'basedir'=>$dir,'subdir'=>'','url'=>'','baseurl'=>'','error'=>false);};
    $expected=hash_file('sha256',$u['tmp_name']);
    add_filter('upload_dir',$route,PHP_INT_MAX);
    $path='';
    try{
        $route_check=wp_upload_dir(null,false,true);
        if(!$expected || realpath($route_check['path']??'')!==realpath($dir)){return false;}
        $result=wp_handle_upload($file,array('test_form'=>false,'mimes'=>array('zip'=>'application/zip')));
        if(!is_array($result)||!empty($result['error'])||!is_string($result['file']??null)){return false;}
        $path=$result['file'];
        if(realpath(dirname($path))!==realpath($dir)||is_link($path)||!is_file($path)||!hash_equals($expected,(string)hash_file('sha256',$path))){return false;}
        require_once ABSPATH.'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH.'wp-admin/includes/class-wp-filesystem-direct.php';
        $local_fs=new WP_Filesystem_Direct(false);
        if(DIRECTORY_SEPARATOR==='/' && !$local_fs->chmod($path,0600)){return false;}
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Same private directory, under the staging lock; atomic rename is required to avoid exposing incomplete files.
        return @rename($path,$incoming);
    }finally{
        remove_filter('upload_dir',$route,PHP_INT_MAX);
        if($path && realpath(dirname($path))===realpath($dir) && is_file($path) && !is_link($path)){wp_delete_file($path);}
        $candidate=$dir.DIRECTORY_SEPARATOR.$name;
        if(is_file($candidate)&&!is_link($candidate)){wp_delete_file($candidate);}
    }
}
function elib_parts_stage_action(){
    $ajax=wp_doing_ajax();
    if(!current_user_can('manage_options')){wp_die('Not allowed.','',array('response'=>403));}
    check_admin_referer('elib_parts_stage');
    $user=get_current_user_id();$dir=elib_parts_dir($user);$lock=elib_parts_lock($dir);
    if(!$lock){$msg=!$dir?elib_parts_temp_message():elib_t('Private staging is unavailable or busy.','مجلد الاستعادة المؤقت الخاص غير متاح أو مشغول.');if($ajax){wp_send_json_error(array('message'=>$msg),409);}elib_backup_flash($msg,true);}
    $message='';$error=true;$incoming=$dir.DIRECTORY_SEPARATOR.'incoming.tmp';
    try{
        $first=$dir.DIRECTORY_SEPARATOR.elib_parts_name(1);
        if(!elib_restore_job_owned($user)&&elib_parts_last_activity($dir)&&elib_parts_last_activity($dir)<time()-DAY_IN_SECONDS){elib_parts_clear($dir);}
        $operation=isset($_POST['parts_operation'])&&is_string($_POST['parts_operation'])?sanitize_key(wp_unslash($_POST['parts_operation'])):'';
        if($ajax&&$operation!=='upload'){throw new RuntimeException('Invalid upload action.');}
        if($operation==='recover'){
            if(get_option('elib_restore_lock',false)){throw new RuntimeException(elib_t('Finish the active restore before recovery.','أكمل الاستعادة النشطة قبل الاسترداد.'));}
            elib_recovery_download($dir);elib_parts_unlock($lock);exit;
        }elseif($operation==='cancel'){
            if(elib_restore_job_owned($user)){throw new RuntimeException(elib_t('Finish or roll back the restore before clearing parts.','أكمل الاستعادة أو تراجع عنها قبل مسح الأجزاء.'));}
            delete_transient('elib_partial_review_'.$user);elib_parts_clear($dir);$message=elib_t('Staged files cleared. Library content was not changed.','حُذفت الملفات المؤقتة دون تعديل محتوى المكتبة.');$error=false;
        }elseif(get_option('elib_restore_lock',false)||!elib_backup_empty()){
            $message=elib_t('Restore requires an empty library and no interrupted restore.','الاستعادة تتطلب مكتبة فارغة وعدم وجود استعادة متوقفة.');
        }elseif($operation==='upload'){
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PHP upload metadata is type-checked and the temporary path is verified by is_uploaded_file.
            $u=$_FILES['elib_part_file']??array();
            if(!is_array($u)||!is_string($u['tmp_name']??null)||($u['error']??-1)!==UPLOAD_ERR_OK||!is_uploaded_file($u['tmp_name'])||!is_readable($u['tmp_name'])||filesize($u['tmp_name'])>64*MB_IN_BYTES||filesize($u['tmp_name'])<10){throw new RuntimeException(elib_t('Invalid upload or hosting upload limit exceeded.','ملف مرفوع غير صالح أو تجاوز حد الرفع لدى الاستضافة.'));}
            $m=elib_parts_read_meta($u['tmp_name']);if(!$m){throw new RuntimeException(elib_t('Invalid part. Extract the downloaded collection and upload its numbered ZIP files without extracting them.','جزء غير صالح. فك ضغط الحزمة الرئيسية ثم ارفع ملفات ZIP المرقمة دون فك ضغطها.'));}
            $info=elib_parts_stage_info($dir);
            if(!$info){
                if(elib_parts_staged_paths($dir)){throw new RuntimeException(elib_t('The staged manifest is invalid. Clear staged files before retrying.','فهرس الأجزاء المؤقتة غير صالح. امسح الأجزاء المؤقتة قبل إعادة المحاولة.'));}
                if($m['index']!==1&&!elib_parts_manifest_path($u['tmp_name'],$m)){throw new RuntimeException(elib_t('Start with part-001.zip or a new part containing a verified manifest copy.','ابدأ بالجزء الأول أو بجزء جديد يحتوي على نسخة سليمة من الفهرس.'));}
                $anchor=$u['tmp_name'];
            }else{
                if(!elib_parts_same_set($info['base'],$m)){throw new RuntimeException(elib_t('This part belongs to a different backup. Clear staged files before starting another set.','هذا الجزء ينتمي لنسخة أخرى. امسح الملفات المؤقتة قبل بدء نسخة جديدة.'));}
                $anchor=$info['anchor'];
            }
            if(!elib_parts_v2_matches_header($anchor,$u['tmp_name'],$m)){throw new RuntimeException(elib_t('This data part does not match the manifest or its checksum.','هذا الجزء من البيانات لا يتطابق مع الفهرس أو البصمة الرقمية.'));}
            $target=$dir.DIRECTORY_SEPARATOR.elib_parts_name($m['index']);
            if(is_link($target)){throw new RuntimeException(elib_t('Invalid staged path.','مسار مؤقت غير صالح.'));}
            $old=elib_parts_read_meta($target);
            if(elib_parts_same_set($old,$m)&&$old['index']===$m['index']&&hash_equals((string)hash_file('sha256',$target),(string)hash_file('sha256',$u['tmp_name']))){
                $message=elib_t('Identical part already uploaded; skipped.','سبق رفع الجزء المطابق؛ تم تجاهل التكرار.');$error=false;
            }else{
            // Enforce a bounded disk budget even before the complete inventory is checked.
            $bytes=filesize($u['tmp_name']);
            if(!elib_parts_disk_room($dir,$bytes)){throw new RuntimeException(elib_parts_resource_error()->get_error_message());}
            if($m['format']==='easy-library-parts-v1'){foreach(elib_parts_staged_paths($dir) as $p){if($p!==$target){$bytes+=filesize($p);}}if($bytes>1100*MB_IN_BYTES){throw new RuntimeException(elib_parts_resource_error()->get_error_message());}}
            if(!wp_next_scheduled('elib_parts_cleanup',array($user))){wp_schedule_single_event(time()+DAY_IN_SECONDS+60,'elib_parts_cleanup',array($user));}
            // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replacement under the private staging lock; WP_Filesystem_Direct::move(overwrite=true) deletes the previous valid part before attempting the move.
            if(is_link($incoming)||!elib_parts_handle_upload($u,$dir,$incoming)||!@rename($incoming,$target)){throw new RuntimeException(elib_t('Could not store the uploaded part.','تعذر حفظ الجزء المرفوع.'));}
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
            @chmod($target,0600);@touch($target);delete_transient('elib_partial_review_'.$user);
            if(!wp_next_scheduled('elib_parts_cleanup',array($user))){wp_schedule_single_event(time()+DAY_IN_SECONDS+60,'elib_parts_cleanup',array($user));}
            $message=sprintf(elib_t('Part %d of %d uploaded. No library content has been changed.','رُفع الجزء %d من %d. لم يتغير محتوى المكتبة.'),$m['index'],$m['count']);$error=false;}
        }elseif($operation==='restore'){
            $review=elib_parts_review($dir);
            if($review){set_transient('elib_partial_review_'.$user,$review,15*MINUTE_IN_SECONDS);$message=elib_t('Review the missing or invalid data below before continuing.','راجع البيانات المفقودة أو التالفة أدناه قبل المتابعة.');$error=true;}
            else{delete_transient('elib_partial_review_'.$user);elib_restore_job_begin($dir,$user);set_transient('elib_restore_auto_'.$user,1,90);$message=elib_t('Archive verified. Start the progressive restore below.','تم التحقق من النسخة. ابدأ الاستعادة التدريجية أدناه.');$error=false;}
        }elseif($operation==='partial_restore'){
            $review=get_transient('elib_partial_review_'.$user);$info=elib_parts_stage_info($dir);
            if(!is_array($review)||!$info||($review['set']??null)!==$info['base']['set']||($review['stamp']??null)!==elib_parts_review_stamp($dir)||(isset($_POST['elib_confirm_partial'])&&is_string($_POST['elib_confirm_partial'])?sanitize_text_field(wp_unslash($_POST['elib_confirm_partial'])):'')!=='1'){throw new RuntimeException(elib_t('Files changed or confirmation expired. Verify again.','تغيرت الملفات أو انتهت صلاحية التأكيد. تحقق منها مجددًا.'));}
            elib_recovery_start_direct($dir,$user);set_transient('elib_restore_auto_'.$user,1,90);delete_transient('elib_partial_review_'.$user);
            $message=elib_t('Verified available data prepared. Start partial recovery below.','جُهزت البيانات السليمة المتاحة. ابدأ الاسترداد الجزئي أدناه.');$error=false;
        }elseif($operation==='review_cancel'){delete_transient('elib_partial_review_'.$user);$message=elib_t('Upload any remaining parts.','ارفع بقية الملفات المتاحة.');$error=false;
        }else{$message=elib_t('Unknown action.','إجراء غير معروف.');}
    }catch(Throwable $e){$message=$e instanceof RuntimeException?$e->getMessage():elib_t('Multipart backup operation failed. Review the backup and recovery page.','تعذرت عملية النسخة متعددة الأجزاء. راجع صفحة النسخ والاستعادة.');}
    // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Private local filesystem operation with validated paths; native locking, atomic rename or streaming is required and must not use a remote filesystem or expose backup contents publicly.
    finally{@unlink($incoming);elib_parts_unlock($lock);}
    if($ajax){if($error){wp_send_json_error(array('message'=>$message));}wp_send_json_success(array('message'=>$message));}
    elib_backup_flash($message,$error);
}
add_action('admin_post_elib_parts_stage','elib_parts_stage_action');
add_action('wp_ajax_elib_parts_stage','elib_parts_stage_action');
/** Bind confirmation to the exact staged bytes, not browser-supplied filenames. */
function elib_parts_review_stamp($dir){
    $hash=hash_init('sha256');$paths=elib_parts_staged_paths($dir);sort($paths,SORT_STRING);
    foreach($paths as $path){$digest=hash_file('sha256',$path);if(!$digest){throw new RuntimeException('Cannot read staged file.');}hash_update($hash,basename($path).':'.$digest."\n");}return hash_final($hash);
}
function elib_parts_review($dir){
    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
    $info=elib_parts_stage_info($dir);if(!$info){throw new RuntimeException(elib_t('No verified backup manifest is available.','لا يوجد فهرس نسخة سليم متاح.'));}
    $missing=array_values(array_diff(range(1,$info['base']['count']),$info['received']));
    if(!$missing){
        $reader=new ELIB_Parts_Reader();
        try{
            if($info['base']['format']==='easy-library-parts-v2'){$reader=new ELIB_Restore_Batch_Reader();$reader->open_batch($dir,$info['base']['set'],$info['base']['manifest_sha256']);$reader->preflight(true);}
            else{$data=elib_restore_job_read($dir,$reader);$created=array();elib_restore_job_check(elib_backup_restore_media($data,$reader,$created,true));}
            return false;
        }
        catch(ELIB_Backup_Resource_Exception $e){throw $e;}
        catch(Throwable $e){/* A complete-looking set may still have bad media or records. Diagnose below. */}
        finally{$reader->close();}
    }
    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception message, escaped by the HTML presentation layer or JSON encoded by the response API.
    $work=$dir.DIRECTORY_SEPARATOR.'review-work';elib_recovery_cleanup($work);if(!elib_parts_make_dir($work)){throw new RuntimeException(elib_parts_temp_message());}
    try{
        $data=elib_recovery_collect($dir,$work);$report=$data['recovery_report'];
        if(!array_sum($report['recovered'])){throw new RuntimeException(elib_t('No verified records or images can be recovered.','لا توجد سجلات أو صور سليمة يمكن استردادها.'));}
        return array('set'=>$info['base']['set'],'stamp'=>elib_parts_review_stamp($dir),'report'=>$report);
    }finally{elib_recovery_cleanup($work);}
}
function elib_parts_form($operation,$label,$type='secondary',$confirm=false){
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin:8px 0"><input type="hidden" name="action" value="elib_parts_stage"><input type="hidden" name="parts_operation" value="'.esc_attr($operation).'">';wp_nonce_field('elib_parts_stage');
    if($confirm){echo '<input type="hidden" name="elib_confirm_partial" value="1">';}
    submit_button($label,$type,'submit',false);echo '</form>';
}
function elib_restore_unified_ui(){
    $user=get_current_user_id();$dir=elib_parts_dir($user);$zip=class_exists('ZipArchive')&&$dir;$info=false;$resource_message='';try{$info=$zip?elib_parts_stage_info($dir):false;}catch(ELIB_Backup_Resource_Exception $e){$resource_message=$e->getMessage();}
    $staged=$zip&&elib_parts_staged_paths($dir);$review=get_transient('elib_partial_review_'.$user);
    echo '<div id="elib-restore-choice"><fieldset><legend>'.esc_html(elib_t('How is your backup stored?','كيف حُفظت نسختك الاحتياطية؟')).'</legend><p><label><input type="radio" name="elib_restore_mode" value="single" '.checked(!$staged,true,false).'> '.esc_html(elib_t('One file','استعادة من ملف واحد')).'</label> <label><input type="radio" name="elib_restore_mode" value="multi" '.checked((bool)$staged,true,false).disabled(!$zip,true,false).'> '.esc_html(elib_t('Multiple files','استعادة من عدة ملفات')).'</label></p></fieldset>';
    echo '<div id="elib-restore-single" '.($staged?'hidden':'').'><form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="elib_backup_import">';wp_nonce_field('elib_backup_import');
    echo '<p><input type="file" name="elib_backup_file" accept=".zip,.json,application/zip,application/json" required></p>';submit_button(elib_t('Verify and restore','التحقق والاستعادة'),'primary','submit',false);echo '</form></div>';
    echo '<div id="elib-restore-multi" '.(!$staged?'hidden':'').'>';
    if($zip){
        if($resource_message!==''){echo '<div class="notice notice-error inline"><p>'.esc_html($resource_message).'</p></div>';}
        echo '<p>'.esc_html(elib_t('Select the numbered ZIP files together or in batches. For an older collection ZIP, extract the collection first, not its individual parts.','حدد ملفات ZIP المرقمة معًا أو على دفعات. إذا كانت لديك حزمة قديمة، فك ضغط الحزمة فقط لا الأجزاء المنفردة.')).'</p>';
        if($info){$missing=array_diff(range(1,$info['base']['count']),$info['received']);echo '<p><strong>'.esc_html(elib_t('Uploaded:','الأجزاء المرفوعة:')).' <bdi dir="ltr">'.esc_html(count($info['received']).' / '.$info['base']['count']).'</bdi></strong></p>';if($missing){echo '<p>'.esc_html(elib_t('Remaining: ','الأجزاء المتبقية: ').implode(', ',array_map('elib_parts_name',$missing))).'</p>';}try{elib_recovery_report_ui($dir,$info['base']);}catch(ELIB_Backup_Resource_Exception $e){echo '<p>'.esc_html($e->getMessage()).'</p>';}}
        echo '<form id="elib-multi-upload" method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="elib_parts_stage"><input type="hidden" name="parts_operation" value="upload">';wp_nonce_field('elib_parts_stage');echo '<p><input type="file" name="elib_part_file" accept=".zip,application/zip" required></p>';submit_button(elib_t('Upload files','رفع الملفات'),'secondary','submit',false);echo '</form><p id="elib-upload-status" role="status" aria-live="polite"></p><div id="elib-upload-errors" role="alert" style="color:#b32d2e"></div>';
        if($info){elib_parts_form('restore',elib_t('Verify and restore','التحقق والاستعادة'),'primary');}
        if($info&&is_array($review)&&($review['set']??null)===$info['base']['set']){
            $r=$review['report'];echo '<div class="notice notice-error inline" style="padding:12px"><h3>'.esc_html(elib_t('Backup incomplete or damaged','النسخة الاحتياطية ناقصة أو تالفة')).'</h3><p>'.esc_html(elib_t('You can restore verified available data now, or return to upload missing or replacement files. This is not a full restore. Published and scheduled articles are recovered as drafts for review. Review access and folder structure on a private test site before publication.','يمكنك استعادة البيانات السليمة المتاحة الآن، أو العودة لرفع الملفات الناقصة أو استبدال التالفة. هذه ليست استعادة كاملة. تُسترد المقالات المنشورة والمجدولة كمسودات للمراجعة. راجع الصلاحيات وتسلسل المجلدات على موقع تجريبي خاص قبل النشر.')).'</p>';
            foreach(array('missing_parts'=>elib_t('Missing files','الملفات المفقودة'),'invalid_parts'=>elib_t('Invalid files','الملفات التالفة')) as $key=>$label){if(!empty($r[$key])){echo '<p><strong>'.esc_html($label).':</strong> <bdi dir="ltr">'.esc_html(implode(', ',array_map('elib_parts_name',$r[$key]))).'</bdi></p>';}}
            echo '<p>'.esc_html(sprintf(elib_t('Recoverable articles: %d / %d; images: %d / %d.','المقالات القابلة للاسترداد: %d من %d؛ الصور: %d من %d.'),$r['recovered']['articles'],$r['expected']['articles'],$r['recovered']['media'],$r['expected']['media'])).'</p>';
            elib_parts_form('partial_restore',elib_t('Restore available verified data','استعادة البيانات السليمة المتاحة'),'primary',true);elib_parts_form('review_cancel',elib_t('Return to upload files','العودة لإكمال الملفات'));echo '</div>';
        }
        if($staged){elib_parts_form('cancel',elib_t('Clear staged files','مسح الملفات المؤقتة'));}
    }else{echo '<p>'.esc_html(elib_t('Multiple files require ZIP and private temporary storage.','تتطلب الملفات المتعددة دعم ZIP وتخزينًا مؤقتًا خاصًا.')).'</p>';}
    echo '</div><p class="description">'.esc_html(sprintf(elib_t('Upload limit on this site: %s MB per file (multipart maximum 64 MB).','حد الرفع على هذا الموقع: %s ميغابايت لكل ملف (64 ميغابايت كحد أقصى للجزء).'),number_format_i18n(min(120*MB_IN_BYTES,wp_max_upload_size())/MB_IN_BYTES,1))).'</p></div>';
    wp_enqueue_script('elib-backup-ui',ELIB_URL.'assets/backup-ui.js',array(),ELIB_VERSION,true);wp_localize_script('elib-backup-ui','elibBackupUI',array('url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('elib_parts_stage'),'uploading'=>elib_t('Uploading files','جارٍ رفع الملفات'),'failed'=>elib_t('Upload rejected or failed','تعذر رفع الملف أو رُفض'),'refresh'=>elib_t('Reload page to review uploaded files','أعد تحميل الصفحة لمراجعة الملفات المرفوعة')));
}
