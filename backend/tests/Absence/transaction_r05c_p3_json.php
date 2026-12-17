<?php
declare(strict_types=1);
use App\Absence\{AbsenceDecisionService,AbsenceAttachmentStore,AbsenceSubmission,AbsenceInput,AbsenceCalendar,WorkingDayCalculator};
use App\Security\Permission\{PermissionTransaction,PermissionAdministrationError};
use Symfony\Component\Dotenv\Dotenv;
require __DIR__.'/RecipeReport.php';
$report=(($argv[2]??'')==='')?new RecipeReport('transaction_r05c_p3',68,dirname(__DIR__,2).'/var/recipe-reports'):null;
require dirname(__DIR__,2).'/vendor/autoload.php';
$root=dirname(__DIR__,2);
if (($argv[1]??'')!=='--confirm-sce-digital-test') { fwrite(STDERR,"Confirmation required\n"); exit(2); }
$_SERVER['APP_ENV']=$_ENV['APP_ENV']='test';
(new Dotenv())->bootEnv($root.'/.env');
$kernel=new App\Kernel('test',true); $kernel->boot();
$db=$kernel->getContainer()->get('doctrine')->getConnection();
if ($kernel->getEnvironment()!=='test'||$db->fetchOne('SELECT DATABASE()')!=='sce_digital_test'||!str_contains((string)$db->fetchOne('SELECT VERSION()'),'MariaDB')) throw new RuntimeException('Unsafe database');
$tx=new PermissionTransaction($db); $store=new AbsenceAttachmentStore($kernel); $svc=new AbsenceDecisionService($db,$tx,$store);
$sub=new AbsenceSubmission($db,$tx,new AbsenceInput(),new AbsenceCalendar($db,$kernel),new WorkingDayCalculator(),$store);
$n=0; $check=function(bool $ok,string $label)use(&$n,$report){$report?->record($n+1,$ok);if(!$ok)throw new RuntimeException($label);echo 'OK '.++$n.' '.$label.PHP_EOL;};
$deny=function(callable $fn,int $status,string $label)use($check){try{$fn();}catch(PermissionAdministrationError $e){$check($e->status===$status,$label.' (expected '.$status.', received '.$e->status.': '.$e->getMessage().')');return;}throw new RuntimeException('Unexpected success: '.$label);};
$check($db->fetchOne('SELECT DATABASE()')==='sce_digital_test','Database guard');
if (($argv[2]??'')==='clean-worker') {
    $db->executeStatement('SET SESSION innodb_lock_wait_timeout=15');
    echo "READY\n"; flush();
    $store->reconcile($db,$tx,true); echo "CLEANED\n"; exit;
}
if (($argv[2]??'')==='crash-worker') {
    $db->beginTransaction();
    $r=$sub->submit((int)$argv[3],1,['type'=>'hours','reason'=>'Crash fixture','startDate'=>'2027-02-18','startTime'=>'09:00','endTime'=>'10:00','resumeDate'=>'2027-02-18','resumeTime'=>'10:00'],['name'=>'crash.pdf','mime'=>'application/pdf','bytes'=>"%PDF-1.4\n%%EOF\n"]);
    $k=$db->fetchOne('SELECT storage_key FROM absence_request_attachment WHERE request_id=?',[$r['id']]);
    echo "BLOB $k\n"; flush(); sleep(60); exit(3);
}
if (($argv[2]??'')==='worker') {
    $db->executeStatement('SET SESSION innodb_lock_wait_timeout=15');
    echo "READY\n"; flush();
    try { $svc->decide((int)$argv[3],1,(int)$argv[4],1,'approve','Concurrent test'); echo "RESULT 200\n"; }
    catch(PermissionAdministrationError $e){echo 'RESULT '.$e->status."\n";}
    $kernel->shutdown(); exit;
}
foreach (['app_user','absence_request','need_request','absence_request_decision','absence_request_attachment','department','permission_audit_log','user_permission'] as $table) if ((int)$db->fetchOne('SELECT COUNT(*) FROM '.$table)!==0) throw new RuntimeException('Nonempty test database: '.$table);
$storage=$root.'/var/private/absence/test';
if (is_dir($storage) && count(scandir($storage))!==2) throw new RuntimeException('Test storage must be empty; preserve existing files and investigate before running.');
$baseline=$db->fetchAllAssociative('SELECT * FROM absence_request_sequence');
if ((int)$db->fetchOne("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()")!==0) throw new RuntimeException('Existing triggers: use a clean test schema');
$oldCodes=$db->fetchFirstColumn('SELECT code FROM permission');
$oldGrants=$db->fetchAllAssociative('SELECT role,permission_id FROM role_permission');
$trigger='rt_p2_fail_audit'; $triggerCreated=false; $ids=[]; $dept=null; $proc=null; $pipes=[]; $keys=[]; $tmp=null;
try {
 $db->beginTransaction();
 $now=gmdate('Y-m-d H:i:s'); $token=bin2hex(random_bytes(6));
 $db->insert('department',['code'=>'RT-'.$token,'name'=>'Recette fictive','is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);$dept=(int)$db->lastInsertId();
 $roles=['owner'=>'ROLE_EMPLOYEE','head'=>'ROLE_DEPARTMENT_HEAD','do'=>'ROLE_DO','dg'=>'ROLE_DG','other'=>'ROLE_EMPLOYEE'];$ids=[];
 foreach($roles as $key=>$role){$db->insert('app_user',['email'=>$key.'.'.$token.'@example.invalid','password'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),'roles'=>json_encode([$role]),'first_name'=>'Test','last_name'=>$key,'job_title'=>'Recette','phone_primary'=>'000000000','session_timeout'=>30,'must_change_password'=>0,'is_active'=>1,'created_at'=>$now,'updated_at'=>$now,'security_version'=>1,'department_id'=>in_array($key,['owner','head'],true)?$dept:null]);$ids[$key]=(int)$db->lastInsertId();}
 $db->update('department',['head_id'=>$ids['head']],['id'=>$dept]);
 $grants=['ROLE_EMPLOYEE'=>['request.create','request.view.own'],'ROLE_DEPARTMENT_HEAD'=>['request.create','request.view.own','request.view.department','request.approve.department'],'ROLE_DO'=>['request.view.all','request.approve.direction'],'ROLE_DG'=>['request.view.all','request.approve.direction','request.override']];
 foreach(array_unique(array_merge(['permission.manage','user.manage'],...array_values($grants))) as $code) $db->executeStatement('INSERT INTO permission (code,label,category) VALUES (?,?,?) ON DUPLICATE KEY UPDATE code=code',[$code,$code,'request']);
 foreach($grants as $role=>$codes)foreach($codes as $code)$db->executeStatement('INSERT INTO role_permission (role,permission_id) SELECT ?,id FROM permission WHERE code=? ON DUPLICATE KEY UPDATE role=role',[$role,$code]);
 $db->commit();
 $day=0;$new=function(string $who='owner',?string $date=null)use($sub,$ids,&$day){$date??=sprintf('2027-02-%02d',++$day);return $sub->submit($ids[$who],1,['type'=>'hours','reason'=>'Recette fictive','startDate'=>$date,'startTime'=>'09:00','endTime'=>'10:00','resumeDate'=>$date,'resumeTime'=>'10:00']);};
 $act=fn(string $who,array $r,string $action,?string $comment='Motif fictif')=>$svc->decide($ids[$who],1,$r['id'],$r['version'],$action,$comment);
 $state=function(array $r,string $status,int $step,int $version,string $label)use($db,$check){$row=$db->fetchAssociative('SELECT status,validation_step,version FROM absence_request WHERE id=?',[$r['id']]);$check($row['status']===$status&&(int)$row['validation_step']===$step&&(int)$row['version']===$version,$label);};
 $r=$new();
 $other=\Doctrine\DBAL\DriverManager::getConnection($db->getParams());
 $check($other->fetchOne('SELECT DATABASE()')==='sce_digital_test' && (int)$other->fetchOne('SELECT CONNECTION_ID()')!==(int)$db->fetchOne('SELECT CONNECTION_ID()'),'Independent connection');
 $check((int)$other->fetchOne('SELECT version FROM absence_request WHERE id=?',[$r['id']])===1,'Submission committed and visible');
 $other->close();
 // Hold the same locks as the production transaction before launching the contender.
 $db->beginTransaction();
 $db->fetchAllAssociative('SELECT code,id FROM permission ORDER BY id FOR UPDATE');
 $proc=proc_open([PHP_BINARY,__FILE__,'--confirm-sce-digital-test','worker',(string)$ids['head'],(string)$r['id']],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 if (!is_resource($proc)) throw new RuntimeException('Cannot start worker');
 fclose($pipes[0]); unset($pipes[0]);
 // Worker emits guard check then READY immediately before attempting the decision.
 stream_set_timeout($pipes[1],20);
 $line=fgets($pipes[1]); $ready=fgets($pipes[1]);
 $check(trim((string)$line)==='OK 1 Database guard' && trim((string)$ready)==='READY','Concurrent worker ready');
 usleep(500000);
 $check(proc_get_status($proc)['running'],'Worker remains active while lock held');
 $a=$act('head',$r,'approve'); $db->commit();
 $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]);
 fclose($pipes[1]); fclose($pipes[2]); $pipes=[]; proc_close($proc); $proc=null;
 $check(str_contains($out,'RESULT 409'),'Concurrent stale decision rejected: '.$out.$err);
 $state($a,'in_review',2,2,'Exactly one committed transition');
 $check((int)$db->fetchOne('SELECT COUNT(*) FROM absence_request_decision WHERE request_id=?',[$r['id']])===1,'Exactly one decision');
 $check((int)$db->fetchOne("SELECT COUNT(*) FROM permission_audit_log WHERE target=? AND action='ABSENCE_DECISION'",['absence:'.$r['id']])===1,'Exactly one audit');
 // Fail at the last write, after decision insert and request update.
 $db->executeStatement("CREATE TRIGGER $trigger BEFORE INSERT ON permission_audit_log FOR EACH ROW BEGIN IF NEW.action = 'ABSENCE_DECISION' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'RT_P2_INJECTED'; END IF; END"); $triggerCreated=true;
 try { $act('do',$a,'approve'); throw new RuntimeException('Expected injected failure'); }
 catch(\App\Security\Permission\PermissionUnavailable $e) { $check(str_contains((string)$e,'RT_P2_INJECTED'),'Injected audit failure observed'); }
 finally { $db->executeStatement("DROP TRIGGER $trigger"); $triggerCreated=false; }
 $state($a,'in_review',2,2,'Request update rolled back');
 $check((int)$db->fetchOne('SELECT COUNT(*) FROM absence_request_decision WHERE request_id=?',[$r['id']])===1,'Decision insert rolled back');
 $check((int)$db->fetchOne("SELECT COUNT(*) FROM permission_audit_log WHERE target=? AND action='ABSENCE_DECISION'",['absence:'.$r['id']])===1,'Audit unchanged');
 $b=$act('do',$a,'approve'); $state($b,'in_review',3,3,'Retry after rollback');
 $pdf="%PDF-1.4\n%%EOF\n";
 $r=$sub->submit($ids['owner'],1,['type'=>'hours','reason'=>'Original','startDate'=>'2027-02-10','startTime'=>'09:00','endTime'=>'10:00','resumeDate'=>'2027-02-10','resumeTime'=>'10:00'],['name'=>'original.pdf','mime'=>'application/pdf','bytes'=>$pdf]);
 $key=$db->fetchOne('SELECT storage_key FROM absence_request_attachment WHERE request_id=?',[$r['id']]); $keys[]=$key;
 $a=$act('head',$r,'request_complement');
 $tmp=tempnam(sys_get_temp_dir(),'sce-p2-'); file_put_contents($tmp,$pdf);
 $file=new \Symfony\Component\HttpFoundation\File\UploadedFile($tmp,'complement.pdf','application/pdf',null,true);
 $inventory=static function()use($root){$a=glob($root.'/var/private/absence/test/*')?:[];sort($a);return $a;};
 $before=$inventory();
 $db->executeStatement("CREATE TRIGGER $trigger BEFORE INSERT ON permission_audit_log FOR EACH ROW BEGIN IF NEW.action IN ('ABSENCE_DECISION','ABSENCE_SUBMIT') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'RT_P2_INJECTED'; END IF; END"); $triggerCreated=true;
 try {
  try {$svc->decide($ids['owner'],1,$r['id'],$a['version'],'complement','Complement fictif',$file);throw new RuntimeException('Expected complement failure');}
  catch(\App\Security\Permission\PermissionUnavailable $e){$check(str_contains((string)$e,'RT_P2_INJECTED'),'Complement SQL failure injected');}
  $check($inventory()===$before,'Complement rollback leaves no new blob');
  $state($a,'complement_required',1,2,'Complement rollback preserves state');
  try {$sub->submit($ids['owner'],1,['type'=>'hours','reason'=>'Rollback','startDate'=>'2027-02-11','startTime'=>'09:00','endTime'=>'10:00','resumeDate'=>'2027-02-11','resumeTime'=>'10:00'],['name'=>'rollback.pdf','mime'=>'application/pdf','bytes'=>$pdf]);throw new RuntimeException('Expected submission failure');}
  catch(\App\Security\Permission\PermissionUnavailable $e){$check(str_contains((string)$e,'RT_P2_INJECTED'),'Submission SQL failure injected');}
  $check($inventory()===$before,'Submission rollback leaves no new blob');
  $check($store->read($key,strlen($pdf))===$pdf,'Original preserved after failures');
 } finally {$db->executeStatement("DROP TRIGGER $trigger");$triggerCreated=false;}
 $b=$svc->decide($ids['owner'],1,$r['id'],$a['version'],'complement','Complement fictif',$file);
 $extra=$db->fetchAssociative('SELECT attachment_key,attachment_size,attachment_name FROM absence_request_decision WHERE id=?',[$b['decisionId']]); $keys[]=$extra['attachment_key'];
 $check($extra['attachment_name']==='complement.pdf' && $extra['attachment_key']!==$key && $store->read($extra['attachment_key'],(int)$extra['attachment_size'])===$pdf,'Complement blob readable');
 $check($store->read($key,strlen($pdf))===$pdf && $db->fetchOne('SELECT storage_key FROM absence_request_attachment WHERE request_id=?',[$r['id']])===$key,'Original attachment preserved');
 $state($b,'in_review',1,3,'Complement resumes workflow');
 $store->compensate($key,$db,$tx);$store->compensate($extra['attachment_key'],$db,$tx);
 $check($store->read($key,strlen($pdf))===$pdf && $store->read($extra['attachment_key'],strlen($pdf))===$pdf,'Compensation preserves both referenced blobs');
 $orphan=$store->put(['bytes'=>$pdf]);$keys[]=$orphan;
 $store->compensate($orphan,$db,$tx);
 $check(!is_file($root.'/var/private/absence/test/'.$orphan),'Unreferenced blob compensated');
 // Physical failure: use a separate store whose root is a regular file, never alter real storage.
 $bad=tempnam(sys_get_temp_dir(),'sce-blocked-');
 try {
  $broken=new AbsenceAttachmentStore($kernel); (new ReflectionProperty($broken,'root'))->setValue($broken,$bad);
  $badSub=new AbsenceSubmission($db,$tx,new AbsenceInput(),new AbsenceCalendar($db,$kernel),new WorkingDayCalculator(),$broken);
  $count=(int)$db->fetchOne('SELECT COUNT(*) FROM absence_request');
  $deny(fn()=> $badSub->submit($ids['owner'],1,['type'=>'hours','reason'=>'Physical failure','startDate'=>'2027-02-16','startTime'=>'09:00','endTime'=>'10:00','resumeDate'=>'2027-02-16','resumeTime'=>'10:00'],['name'=>'blocked.pdf','mime'=>'application/pdf','bytes'=>$pdf]),503,'Physical storage failure');
  $check((int)$db->fetchOne('SELECT COUNT(*) FROM absence_request')===$count,'Physical failure rolls back submission');
 } finally {unlink($bad);}
 // Outer transaction rollback leaves a recoverable orphan; young files are protected.
 $db->beginTransaction();
 $outer=$sub->submit($ids['owner'],1,['type'=>'hours','reason'=>'Outer rollback','startDate'=>'2027-02-17','startTime'=>'09:00','endTime'=>'10:00','resumeDate'=>'2027-02-17','resumeTime'=>'10:00'],['name'=>'outer.pdf','mime'=>'application/pdf','bytes'=>$pdf]);
 $outerKey=$db->fetchOne('SELECT storage_key FROM absence_request_attachment WHERE request_id=?',[$outer['id']]);$keys[]=$outerKey;
 $deny(fn()=> $store->reconcile($db,$tx,true),503,'Reconciliation refuses external transaction');
 $db->rollBack();
 $check(is_file($storage.'/'.$outerKey)&&!$db->fetchOne('SELECT id FROM absence_request WHERE id=?',[$outer['id']]),'Outer rollback leaves recoverable orphan');
 $check(!in_array($outerKey,$store->reconcile($db,$tx,false),true),'Young orphan protected');
 // Abrupt worker termination before outer commit.
 $proc=proc_open([PHP_BINARY,__FILE__,'--confirm-sce-digital-test','crash-worker',(string)$ids['owner']],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 if(!is_resource($proc))throw new RuntimeException('Cannot start crash worker');
 fclose($pipes[0]);unset($pipes[0]);stream_set_timeout($pipes[1],20);
 $line=fgets($pipes[1]);$blob=trim((string)fgets($pipes[1]));
 if(!preg_match('/^BLOB ([a-f0-9]{64})$/D',$blob,$m))throw new RuntimeException('Crash worker did not publish blob');
 $crash=$m[1];$keys[]=$crash;
 $check(is_file($storage.'/'.$crash),'Crash worker wrote blob before commit');
 proc_terminate($proc,9);foreach($pipes as $pipe)fclose($pipe);$pipes=[];proc_close($proc);$proc=null;
 $check(!$db->fetchOne('SELECT id FROM absence_request_attachment WHERE storage_key=?',[$crash]),'Interrupted transaction has no committed reference');
 foreach([$outerKey,$crash,$key,$extra['attachment_key']] as $k)if(!touch($storage.'/'.$k,time()-90000))throw new RuntimeException('Cannot age fixture');
 clearstatcache();
 $found=$store->reconcile($db,$tx,false);sort($found);$expected=[$outerKey,$crash];sort($expected);
 $check($found===$expected&&is_file($storage.'/'.$crash),'Dry run identifies only aged orphans');
 $removed=$store->reconcile($db,$tx,true);sort($removed);
 $check($removed===$expected&&!is_file($storage.'/'.$crash)&&!is_file($storage.'/'.$outerKey),'Apply removes only aged orphans');
 $check($store->read($key,strlen($pdf))===$pdf&&$store->read($extra['attachment_key'],strlen($pdf))===$pdf,'Both referenced blobs retain integrity');
 // Cleaner must wait for an active writer, then see the committed reference.
 $db->beginTransaction();
 $pending=$sub->submit($ids['owner'],1,['type'=>'hours','reason'=>'Concurrent cleaner','startDate'=>'2027-02-19','startTime'=>'09:00','endTime'=>'10:00','resumeDate'=>'2027-02-19','resumeTime'=>'10:00'],['name'=>'pending.pdf','mime'=>'application/pdf','bytes'=>$pdf]);
 $pendingKey=$db->fetchOne('SELECT storage_key FROM absence_request_attachment WHERE request_id=?',[$pending['id']]);$keys[]=$pendingKey;
 if(!touch($storage.'/'.$pendingKey,time()-90000))throw new RuntimeException('Cannot age pending fixture');
 $proc=proc_open([PHP_BINARY,__FILE__,'--confirm-sce-digital-test','clean-worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 if(!is_resource($proc))throw new RuntimeException('Cannot start cleaner');
 fclose($pipes[0]);unset($pipes[0]);stream_set_timeout($pipes[1],20);
 $line=fgets($pipes[1]);$ready=fgets($pipes[1]);
 $check(trim((string)$ready)==='READY','Concurrent cleaner ready');usleep(500000);
 $check(proc_get_status($proc)['running']&&is_file($storage.'/'.$pendingKey),'Cleaner waits for active writer');
 $db->commit();$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$pipes=[];$exit=proc_close($proc);$proc=null;
 $check($exit===0&&str_contains($out,'CLEANED'),'Cleaner completes after commit');
 $check($store->read($pendingKey,strlen($pdf))===$pdf,'Committed concurrent blob preserved');
 // Dedicated connections: never kill the main test connection or another session.
 $killer=\Doctrine\DBAL\DriverManager::getConnection($db->getParams());
 $check($killer->fetchOne('SELECT DATABASE()')==='sce_digital_test','Fault injector database guard');
 foreach([false,true] as $committed){
  $fault=\Doctrine\DBAL\DriverManager::getConnection($db->getParams());
  $faultTx=new PermissionTransaction($fault);
  $faultSub=new AbsenceSubmission($fault,$faultTx,new AbsenceInput(),new AbsenceCalendar($fault,$kernel),new WorkingDayCalculator(),$store);
  try {
   if($fault->fetchOne('SELECT DATABASE()')!=='sce_digital_test')throw new RuntimeException('Unsafe fault connection');
   $cid=(int)$fault->fetchOne('SELECT CONNECTION_ID()');
   if($cid===(int)$db->fetchOne('SELECT CONNECTION_ID()')||$cid===(int)$killer->fetchOne('SELECT CONNECTION_ID()'))throw new RuntimeException('Unsafe connection identity');
   $fault->beginTransaction();
   $date=$committed?'2027-02-21':'2027-02-20';
   $request=$faultSub->submit($ids['owner'],1,['type'=>'hours','reason'=>'Commit uncertainty fixture','startDate'=>$date,'startTime'=>'09:00','endTime'=>'10:00','resumeDate'=>$date,'resumeTime'=>'10:00'],['name'=>'uncertain.pdf','mime'=>'application/pdf','bytes'=>$pdf]);
   $faultKey=$fault->fetchOne('SELECT storage_key FROM absence_request_attachment WHERE request_id=?',[$request['id']]);
   if(!is_string($faultKey)||!preg_match('/^[a-f0-9]{64}$/D',$faultKey))throw new RuntimeException('Invalid fixture key');
   $keys[]=$faultKey;
   if($committed)$fault->commit(); // Model a committed transaction whose acknowledgement is lost by the caller.
   $killer->executeStatement('KILL CONNECTION '.$cid);
   $failed=false;
   try { if($committed)$fault->fetchOne('SELECT 1'); else $fault->commit(); }catch(\Doctrine\DBAL\Exception $e){$failed=true;}
   $check($failed,$committed?'Connection lost after successful commit (acknowledgement-loss model)':'Connection killed before commit; commit fails');
   // Resolve the actual outcome independently before judging compensation.
   $row=$db->fetchAssociative('SELECT request_id,size_bytes FROM absence_request_attachment WHERE storage_key=?',[$faultKey]);
   $check($committed?($row!==false&&(int)$row['request_id']===$request['id']&&(int)$row['size_bytes']===strlen($pdf)):$row===false,'Independent connection resolves commit outcome');
   $audit=(int)$db->fetchOne("SELECT COUNT(*) FROM permission_audit_log WHERE target=? AND action='ABSENCE_SUBMIT'",['absence:'.$request['id']]);
   $check($audit===($committed?1:0),'Audit consistent with commit outcome');
   // A killed DBAL connection may reconnect. Use a separate, deliberately unauthenticated
   // connection to prove the fail-closed branch without stopping MariaDB.
   $params=$db->getParams(); unset($params['url']);
   $params['user']='r1_invalid_'.bin2hex(random_bytes(8));
   $params['password']=bin2hex(random_bytes(24));
   $unavailable=\Doctrine\DBAL\DriverManager::getConnection($params);
   try {
    $denied=false;
    try {$unavailable->fetchOne('SELECT 1');}catch(\Doctrine\DBAL\Exception $e){$denied=true;}
    $check($denied,'SQL access deliberately unavailable');
    $store->compensate($faultKey,$unavailable,new PermissionTransaction($unavailable));
    $check($store->read($faultKey,strlen($pdf))===$pdf,'Unavailable SQL preserves blob');
   } finally {$unavailable->close();}
   // Exercise the actual interrupted connection. A successful reconnect can legitimately
   // remove a proven orphan; a failed reconnect must defer cleanup.
   $store->compensate($faultKey,$fault,$faultTx);
   clearstatcache(true,$storage.'/'.$faultKey);
   $present=is_file($storage.'/'.$faultKey);
   $check($committed?($present&&$store->read($faultKey,strlen($pdf))===$pdf):(!$present||$store->read($faultKey,strlen($pdf))===$pdf),$present?'Interrupted connection compensation preserves blob':'Interrupted connection compensation removed confirmed orphan');
   // Independently exercise the known-available path on a dedicated unreferenced fixture.
   $probe=$store->put(['bytes'=>$pdf]); $keys[]=$probe;
   $store->compensate($probe,$db,$tx); clearstatcache(true,$storage.'/'.$probe);
   $check(!is_file($storage.'/'.$probe),'Available SQL compensates confirmed unreferenced probe');
   // If immediate compensation already removed the original orphan, create a separate
   // orphan to exercise deferred reconciliation; never pretend the original survived.
   $recoveryKey=$faultKey;
   if(!$committed&&!$present){$recoveryKey=$store->put(['bytes'=>$pdf]);$keys[]=$recoveryKey;}
   if(!touch($storage.'/'.$recoveryKey,time()-90000))throw new RuntimeException('Cannot age fault fixture');
   clearstatcache();
   $found=$store->reconcile($db,$tx,false);
   $check(in_array($recoveryKey,$found,true)===!$committed&&is_file($storage.'/'.$recoveryKey),'Dry run distinguishes committed and rolled-back or substitute orphan blobs');
   $removed=$store->reconcile($db,$tx,true); clearstatcache();
   $check($committed?(!in_array($faultKey,$removed,true)&&$store->read($faultKey,strlen($pdf))===$pdf):(in_array($recoveryKey,$removed,true)&&!is_file($storage.'/'.$recoveryKey)&&!is_file($storage.'/'.$faultKey)),'Recovery preserves committed blob or removes orphan');
  } finally {$fault->close();}
 }
 $killer->close();
 $r=$new('owner','2027-02-12'); $a=$act('head',$r,'request_complement');
 $old=$db->fetchAssociative('SELECT starts_at,ends_at,resume_at FROM absence_request WHERE id=?',[$r['id']]);
 $b=$act('owner',$a,'close_for_resubmit'); $state($b,'rejected',1,3,'Original closed for resubmission');
 $fresh=$new('owner','2027-02-13');
 $check($fresh['id']!==$r['id'] && $db->fetchAssociative('SELECT starts_at,ends_at,resume_at FROM absence_request WHERE id=?',[$r['id']])===$old,'New request and original period preserved');
} finally {
 if(is_resource($proc)){proc_terminate($proc);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($proc);}
 while($db->isTransactionActive())$db->rollBack();
 if($triggerCreated)$db->executeStatement("DROP TRIGGER $trigger");
 if($dept!==null && $ids){
  $db->beginTransaction();
  try {
   foreach($ids as $id){$db->delete('permission_audit_log',['actor_id'=>$id]);}
   foreach($db->fetchFirstColumn('SELECT id FROM absence_request WHERE department_id=?',[$dept]) as $id){$db->delete('absence_request_decision',['request_id'=>$id]);$db->delete('absence_request_attachment',['request_id'=>$id]);$db->delete('absence_request',['id'=>$id]);}
   $db->update('department',['head_id'=>null],['id'=>$dept]); foreach($ids as $id)$db->delete('app_user',['id'=>$id]); $db->delete('department',['id'=>$dept]);
   foreach($db->fetchAllAssociative('SELECT role,permission_id FROM role_permission') as $g)if(!in_array($g,$oldGrants,true))$db->delete('role_permission',$g);
   foreach($db->fetchFirstColumn('SELECT code FROM permission') as $code)if(!in_array($code,$oldCodes,true))$db->delete('permission',['code'=>$code]);
   $db->executeStatement('DELETE FROM absence_request_sequence'); foreach($baseline as $row)$db->insert('absence_request_sequence',$row);
   $db->commit();
  }catch(\Throwable $e){$db->rollBack();throw $e;}
 }
 foreach($keys as $key)if(is_string($key)&&preg_match('/^[a-f0-9]{64}$/D',$key)){ $path=$root.'/var/private/absence/test/'.$key; if(is_file($path)&&!is_link($path)&&!unlink($path))throw new RuntimeException('Blob cleanup failed'); }
 if($tmp!==null&&is_file($tmp))unlink($tmp);
}
foreach(['app_user','absence_request','need_request','absence_request_decision','absence_request_attachment','department','permission_audit_log','user_permission'] as $table)$check((int)$db->fetchOne('SELECT COUNT(*) FROM '.$table)===0,'Cleanup '.$table);
$kernel->shutdown(); $report?->finish(true); echo "$n checks passed\n";
