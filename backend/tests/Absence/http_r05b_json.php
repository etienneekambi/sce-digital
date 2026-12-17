<?php
declare(strict_types=1);
use App\Absence\{AbsenceDecisionService,AbsenceAttachmentStore,AbsenceSubmission,AbsenceInput,AbsenceCalendar,WorkingDayCalculator};
use App\Security\Permission\{PermissionTransaction,PermissionAdministrationError};
use Symfony\Component\Dotenv\Dotenv;
require __DIR__.'/RecipeReport.php';
$report=(true)?new RecipeReport('http_r05b',107,dirname(__DIR__,2).'/var/recipe-reports'):null;
require dirname(__DIR__,2).'/vendor/autoload.php';
$root=dirname(__DIR__,2);
if (($argv[1]??'')!=='--confirm-sce-digital-test') { fwrite(STDERR,"Confirmation required\n"); exit(2); }
$_SERVER['APP_ENV']=$_ENV['APP_ENV']='test';
(new Dotenv())->bootEnv($root.'/.env');
$kernel=new App\Kernel('test',true); $kernel->boot();
$db=$kernel->getContainer()->get('doctrine')->getConnection();
if ($kernel->getEnvironment()!=='test'||$db->fetchOne('SELECT DATABASE()')!=='sce_digital_test'||!str_contains((string)$db->fetchOne('SELECT VERSION()'),'MariaDB')) throw new RuntimeException('Unsafe database');
$store=new AbsenceAttachmentStore($kernel);
if(!extension_loaded('curl'))throw new RuntimeException('PHP curl required');
$n=0; $check=function(bool $ok,string $label)use(&$n,$report){$report?->record($n+1,$ok);if(!$ok)throw new RuntimeException($label);echo 'OK '.++$n.' '.$label.PHP_EOL;};
$deny=function(callable $fn,int $status,string $label)use($check){try{$fn();}catch(PermissionAdministrationError $e){$check($e->status===$status,$label.' (expected '.$status.', received '.$e->status.': '.$e->getMessage().')');return;}throw new RuntimeException('Unexpected success: '.$label);};
$check($db->fetchOne('SELECT DATABASE()')==='sce_digital_test','Database guard');
foreach (['app_user','absence_request','need_request','absence_request_decision','absence_request_attachment','department','permission_audit_log','user_permission'] as $table) if ((int)$db->fetchOne('SELECT COUNT(*) FROM '.$table)!==0) throw new RuntimeException('Nonempty test database: '.$table);
$baseline=$db->fetchAllAssociative('SELECT * FROM absence_request_sequence');
if ((int)$db->fetchOne("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()")!==0) throw new RuntimeException('Existing triggers: use a clean test schema');
$oldCodes=$db->fetchFirstColumn('SELECT code FROM permission');
$oldGrants=$db->fetchAllAssociative('SELECT role,permission_id FROM role_permission');
 $ids=[]; $dept=null; $proc=null; $pipes=[]; $keys=[]; $tmp=null;
try {
 $password=bin2hex(random_bytes(24));
 $db->beginTransaction();
 $now=gmdate('Y-m-d H:i:s'); $token=bin2hex(random_bytes(6));
 $db->insert('department',['code'=>'RT-'.$token,'name'=>'Recette fictive','is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);$dept=(int)$db->lastInsertId();
 $roles=['owner'=>'ROLE_EMPLOYEE','head'=>'ROLE_DEPARTMENT_HEAD','do'=>'ROLE_DO','dg'=>'ROLE_DG','other'=>'ROLE_EMPLOYEE'];$ids=[];
 foreach($roles as $key=>$role){$db->insert('app_user',['email'=>$key.'.'.$token.'@example.invalid','password'=>password_hash($password,PASSWORD_DEFAULT),'roles'=>json_encode([$role]),'first_name'=>'Test','last_name'=>$key,'job_title'=>'Recette','phone_primary'=>'000000000','session_timeout'=>30,'must_change_password'=>0,'is_active'=>1,'created_at'=>$now,'updated_at'=>$now,'security_version'=>1,'department_id'=>in_array($key,['owner','head'],true)?$dept:null]);$ids[$key]=(int)$db->lastInsertId();}
 $db->update('department',['head_id'=>$ids['head']],['id'=>$dept]);
 $grants=['ROLE_EMPLOYEE'=>['request.create','request.view.own'],'ROLE_DEPARTMENT_HEAD'=>['request.create','request.view.own','request.view.department','request.approve.department'],'ROLE_DO'=>['request.view.all','request.approve.direction'],'ROLE_DG'=>['request.view.all','request.approve.direction','request.override']];
 foreach(array_unique(array_merge(['permission.manage','user.manage'],...array_values($grants))) as $code) $db->executeStatement('INSERT INTO permission (code,label,category) VALUES (?,?,?) ON DUPLICATE KEY UPDATE code=code',[$code,$code,'request']);
 foreach($grants as $role=>$codes)foreach($codes as $code)$db->executeStatement('INSERT INTO role_permission (role,permission_id) SELECT ?,id FROM permission WHERE code=? ON DUPLICATE KEY UPDATE role=role',[$role,$code]);
 $db->commit();

 $port=18764; $base="http://127.0.0.1:$port";
 $socket=@stream_socket_server("tcp://127.0.0.1:$port",$errno,$errstr); if(!$socket)throw new RuntimeException('Port occupied'); fclose($socket);
 $nonce=bin2hex(random_bytes(24));
 $env=getenv(); $env['APP_ENV']='test'; $env['APP_DEBUG']='1'; $env['SCE_R04_NONCE']=$nonce;
 $log=tempnam(sys_get_temp_dir(),'sce-http-');
 $proc=proc_open([PHP_BINARY,'-S',"127.0.0.1:$port",'-t',$root.'/public',__DIR__.'/http_r04_router.php'],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,$root,$env);
 if(!is_resource($proc))throw new RuntimeException('Server start failed'); fclose($pipes[0]); $pipes=[];
 $call=function(string $who,string $method,string $path,mixed $data=null,?string $csrf=null,?string $type=null)use($base,$nonce,&$cookies){
  $h=curl_init($base.$path); $headers=['Accept: application/json','X-R04-Guard: '.$nonce];
  if($csrf!==null)$headers[]='X-CSRF-Token: '.$csrf;
  if($type!==null)$headers[]='Content-Type: '.$type;
  $cookies[$who]??=[];
  curl_setopt_array($h,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_PROXY=>'',CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_HTTPHEADER=>$headers,CURLOPT_COOKIE=>implode('; ',array_map(fn($k,$v)=>$k.'='.$v,array_keys($cookies[$who]),$cookies[$who])),CURLOPT_HEADERFUNCTION=>function($h,$line)use(&$cookies,$who){if(preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i',$line,$m))$cookies[$who][$m[1]]=$m[2];return strlen($line);}]);
  if($data!==null)curl_setopt($h,CURLOPT_POSTFIELDS,$data);
  $raw=curl_exec($h);$status=curl_getinfo($h,CURLINFO_RESPONSE_CODE);$error=curl_error($h);$contentType=(string)curl_getinfo($h,CURLINFO_CONTENT_TYPE);curl_close($h);
  if($raw===false)throw new RuntimeException('HTTP transport: '.$error);
  return [$status,json_decode($raw,true),$raw,$contentType];
 };
 $cookies=[]; $ready=false;
 for($i=0;$i<40;$i++){usleep(250000);try{$probe=$call('probe','GET','/__r04_guard');if($probe[0]===200&&($probe[1]['nonce']??null)===$nonce){$ready=true;break;}}catch(Throwable $e){}}
 $check($ready,'Dedicated HTTP server and TEST database guard');
 $expect=function(array $response,int $status,string $label)use($check){$check($response[0]===$status&&is_array($response[1]),$label.' HTTP '.$response[0].' (expected '.$status.'; content-type '.preg_replace('/[^a-zA-Z0-9\/;= ._-]/','?',substr($response[3],0,100)).'; bytes '.strlen($response[2]).'; JSON '.(is_array($response[1])?'array':'not array').')');return $response[1];};
 $json=fn($v)=>json_encode($v,JSON_THROW_ON_ERROR);
 $tokens=[];
 foreach($roles as $who=>$role){
  $t=$expect($call($who,'GET','/api/auth/csrf'),200,'CSRF '.$who)['token'];
  $expect($call($who,'POST','/api/auth/login',$json(['email'=>$who.'.'.$token.'@example.invalid','password'=>$password]),$t,'application/json'),200,'Login '.$who);
  $tokens[$who]=$expect($call($who,'GET','/api/auth/csrf'),200,'Authenticated CSRF '.$who)['token'];
  $me=$expect($call($who,'GET','/api/auth/me'),200,'Session '.$who);$check((int)$me['id']===$ids[$who],'Identity '.$who);
 }
 $post=fn($who,$path,$data)=>$call($who,'POST',$path,$json($data),$tokens[$who],'application/json');
 $new=function($date)use($post,$expect){return $expect($post('owner','/api/absences',['type'=>'hours','reason'=>'Original R04','startDate'=>$date,'startTime'=>'09:00','endTime'=>'10:00','resumeDate'=>$date,'resumeTime'=>'10:00']),201,'HTTP submission');};
 $r=$new('2027-02-15');$path='/api/absences/'.$r['id'].'/decisions';$payload=['version'=>1,'action'=>'approve'];
 $actions=function($who,$r,$expected)use($call,$expect,$check){
  $data=$expect($call($who,'GET','/api/absences/'.$r['id'].'/actions'),200,'Actions '.$who);
  $actual=array_column($data['actions'],'action');sort($actual);sort($expected);
  $check($actual===$expected && $data['version']===$r['version'],'Action set '.$who);
  foreach($data['actions'] as $item)$check($item['commentRequired']===($item['action']!=='approve')&&$item['attachmentAllowed']===($item['action']==='complement'),'Action metadata '.$item['action']);
 };
 $actions('owner',$r,[]);$actions('head',$r,['approve','unfavorable','request_complement']);$actions('do',$r,[]);$actions('dg',$r,['override_approve','override_reject']);
 $expect($call('anonymous','GET','/api/absences/'.$r['id'].'/actions'),401,'Anonymous actions');
 $expect($call('other','GET','/api/absences/'.$r['id'].'/actions'),404,'Out of scope actions');
 $expect($call('anonymous','POST',$path,$json($payload),null,'application/json'),401,'Anonymous denied');
 $expect($call('head','POST',$path,$json($payload),null,'application/json'),403,'Missing CSRF');
 $expect($call('head','POST',$path,$json($payload),'invalid','application/json'),403,'Invalid CSRF');
 $expect($post('other',$path,$payload),404,'Out of scope');
 $expect($post('owner',$path,$payload),403,'Self approval denied');
 $expect($post('do',$path,$payload),403,'Wrong step');
 $expect($call('head','POST',$path,'{',$tokens['head'],'application/json'),400,'Malformed JSON');
 $expect($post('head',$path,$payload+['actor'=>1]),400,'Unknown field');
 $expect($post('head',$path,['version'=>0,'action'=>'approve']),422,'Invalid version');
 $expect($post('head',$path,['version'=>1,'action'=>'unknown']),422,'Unknown action');
 $expect($call('head','POST',$path,'x',$tokens['head'],'text/plain'),415,'Unsupported content');
 $a=$expect($post('head',$path,$payload),200,'Head approval');
 $actions('do',$a,['approve','reject','request_complement']);
 $expect($post('head',$path,$payload),409,'Stale decision');
 $b=$expect($post('do',$path,['version'=>$a['version'],'action'=>'approve']),200,'DO approval');
 $c=$expect($post('dg',$path,['version'=>$b['version'],'action'=>'approve']),200,'DG approval');
 $check($c['status']==='approved'&&$c['version']===4,'Final state');
 $actions('dg',$c,[]);
 $expect($post('dg',$path,['version'=>4,'action'=>'override_reject','comment'=>'Test']),409,'Final immutable');
 $detail=$expect($call('owner','GET','/api/absences/'.$r['id']),200,'Detail after treatment');
 $check($detail['status']==='approved'&&count($detail['decisions'])===3,'Updated history');
 $check((int)$db->fetchOne("SELECT COUNT(*) FROM permission_audit_log WHERE target=? AND action='ABSENCE_DECISION'",['absence:'.$r['id']])===3,'Audit count');
 $r=$new('2027-02-16');$path='/api/absences/'.$r['id'].'/decisions';
 $a=$expect($post('head',$path,['version'=>1,'action'=>'unfavorable','comment'=>'Test']),200,'Unfavorable');
 $b=$expect($post('do',$path,['version'=>$a['version'],'action'=>'reject','comment'=>'Test']),200,'DO rejection');
 $c=$expect($post('dg',$path,['version'=>$b['version'],'action'=>'override_approve','comment'=>'Test']),200,'DG arbitration');$check($c['status']==='approved','Arbitration state');
 $r=$new('2027-02-17');$path='/api/absences/'.$r['id'].'/decisions';
 $a=$expect($post('head',$path,['version'=>1,'action'=>'request_complement','comment'=>'Test']),200,'Complement requested');
 $actions('owner',$a,['complement','close_for_resubmit']);
 $pdf="%PDF-1.4\n%%EOF\n";$tmp=tempnam(sys_get_temp_dir(),'sce-r04-');file_put_contents($tmp,$pdf);
 $b=$expect($call('owner','POST',$path,['payload'=>$json(['version'=>$a['version'],'action'=>'complement','comment'=>'Test']),'attachment'=>new CURLFile($tmp,'application/pdf','complement.pdf')],$tokens['owner']),200,'Multipart complement');
 $extra=$db->fetchAssociative('SELECT attachment_key,attachment_size FROM absence_request_decision WHERE id=?',[$b['decisionId']]);$keys[]=$extra['attachment_key'];
 $check($store->read($extra['attachment_key'],(int)$extra['attachment_size'])===$pdf&&$b['status']==='in_review','Complement integrity and resumed state');
 $download='/api/absences/'.$r['id'].'/decisions/'.$b['decisionId'].'/attachment';
 $detail=$expect($call('owner','GET','/api/absences/'.$r['id']),200,'Complement metadata');
 $check(!str_contains(json_encode($detail,JSON_THROW_ON_ERROR),$extra['attachment_key']),'No storage key in detail');
 foreach(['owner','head','do','dg'] as $who){$response=$call($who,'GET',$download);$check($response[0]===200&&$response[2]===$pdf&&$response[3]==='application/octet-stream','Binary download '.$who);}
 $expect($call('anonymous','GET',$download),401,'Anonymous download');
 $expect($call('other','GET',$download),404,'Out of scope download');
 $expect($call('owner','GET','/api/absences/'.$r['id'].'/decisions/'.$a['decisionId'].'/attachment'),404,'Decision without attachment');
 $expect($call('owner','GET','/api/absences/'.$c['id'].'/decisions/'.$b['decisionId'].'/attachment'),404,'Wrong request binding');
 $check((int)$db->fetchOne("SELECT COUNT(*) FROM permission_audit_log WHERE target=? AND action='ABSENCE_COMPLEMENT_DOWNLOAD'",['absence:'.$r['id']])===4,'Download audit count');
 $blobPath=$root.'/var/private/absence/test/'.$extra['attachment_key'];
 $original=file_get_contents($blobPath);if($original===false)throw new RuntimeException('Fixture blob unreadable');
 try {if(file_put_contents($blobPath,str_repeat('x',strlen($original)))!==strlen($original))throw new RuntimeException('Fixture corruption failed');$expect($call('owner','GET',$download),503,'Corrupted blob denied');} finally {if(file_put_contents($blobPath,$original)!==strlen($original))throw new RuntimeException('Fixture restore failed');}
 $check((int)$db->fetchOne("SELECT COUNT(*) FROM permission_audit_log WHERE target=? AND action='ABSENCE_COMPLEMENT_DOWNLOAD'",['absence:'.$r['id']])===4,'No successful audit for failed downloads');
 $db->update('app_user',['security_version'=>2],['id'=>$ids['head']]);
 $expect($call('head','GET','/api/absences/'.$r['id']),401,'Revoked session');
 $expect($call('head','GET','/api/absences/'.$r['id'].'/actions'),401,'Revoked actions');
 $expect($call('head','GET',$download),401,'Revoked download');
} finally {
 if(is_resource($proc)){proc_terminate($proc);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($proc);}
 while($db->isTransactionActive())$db->rollBack();

 if($dept!==null && $ids){
  $db->beginTransaction();
  try {
   foreach($ids as $id){$db->delete('permission_audit_log',['actor_id'=>$id]);}
   foreach($db->fetchFirstColumn('SELECT id FROM absence_request WHERE department_id=?',[$dept]) as $id){$keys=array_merge($keys,$db->fetchFirstColumn('SELECT attachment_key FROM absence_request_decision WHERE request_id=? AND attachment_key IS NOT NULL',[$id]));$db->delete('absence_request_decision',['request_id'=>$id]);$db->delete('absence_request_attachment',['request_id'=>$id]);$db->delete('absence_request',['id'=>$id]);}
   $db->update('department',['head_id'=>null],['id'=>$dept]); foreach($ids as $id)$db->delete('app_user',['id'=>$id]); $db->delete('department',['id'=>$dept]);
   foreach($db->fetchAllAssociative('SELECT role,permission_id FROM role_permission') as $g)if(!in_array($g,$oldGrants,true))$db->delete('role_permission',$g);
   foreach($db->fetchFirstColumn('SELECT code FROM permission') as $code)if(!in_array($code,$oldCodes,true))$db->delete('permission',['code'=>$code]);
   $db->executeStatement('DELETE FROM absence_request_sequence'); foreach($baseline as $row)$db->insert('absence_request_sequence',$row);
   $db->commit();
  }catch(\Throwable $e){$db->rollBack();throw $e;}
 }
 if(isset($log)&&is_file($log)){echo 'HTTP server log: '.$log.PHP_EOL;}
 foreach($keys as $key)if(is_string($key)&&preg_match('/^[a-f0-9]{64}$/D',$key)){ $path=$root.'/var/private/absence/test/'.$key; if(is_file($path)&&!is_link($path)&&!unlink($path))throw new RuntimeException('Blob cleanup failed'); }
 if($tmp!==null&&is_file($tmp))unlink($tmp);
}
foreach(['app_user','absence_request','need_request','absence_request_decision','absence_request_attachment','department','permission_audit_log','user_permission'] as $table)$check((int)$db->fetchOne('SELECT COUNT(*) FROM '.$table)===0,'Cleanup '.$table);
$kernel->shutdown(); $report?->finish(true); echo "$n checks passed\n";
