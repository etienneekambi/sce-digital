<?php
declare(strict_types=1);
use App\Absence\{AbsenceDecisionService,AbsenceAttachmentStore,AbsenceSubmission,AbsenceInput,AbsenceCalendar,WorkingDayCalculator};
use App\Security\Permission\{PermissionTransaction,PermissionAdministrationError};
use Symfony\Component\Dotenv\Dotenv;
require dirname(__DIR__,2).'/vendor/autoload.php';
$root=dirname(__DIR__,2);
if (($argv[1]??'')!=='--confirm-sce-digital-test') { fwrite(STDERR,"Confirmation required\n"); exit(2); }
$_SERVER['APP_ENV']=$_ENV['APP_ENV']='test';
(new Dotenv())->bootEnv($root.'/.env');
$kernel=new App\Kernel('test',true); $kernel->boot();
$db=$kernel->getContainer()->get('doctrine')->getConnection();
if ($kernel->getEnvironment()!=='test'||$db->fetchOne('SELECT DATABASE()')!=='sce_digital_test'||!str_contains((string)$db->fetchOne('SELECT VERSION()'),'MariaDB')) throw new RuntimeException('Unsafe database');
foreach (['app_user','absence_request','need_request'] as $table) if ((int)$db->fetchOne('SELECT COUNT(*) FROM '.$table)!==0) throw new RuntimeException('Nonempty test database: '.$table);
$tx=new PermissionTransaction($db); $store=new AbsenceAttachmentStore($kernel); $svc=new AbsenceDecisionService($db,$tx,$store);
$sub=new AbsenceSubmission($db,$tx,new AbsenceInput(),new AbsenceCalendar($db,$kernel),new WorkingDayCalculator(),$store);
$n=0; $check=function(bool $ok,string $label)use(&$n){if(!$ok)throw new RuntimeException($label);echo 'OK '.++$n.' '.$label.PHP_EOL;};
$deny=function(callable $fn,int $status,string $label)use($check){try{$fn();}catch(PermissionAdministrationError $e){$check($e->status===$status,$label.' (expected '.$status.', received '.$e->status.': '.$e->getMessage().')');return;}throw new RuntimeException('Unexpected success: '.$label);};
$db->beginTransaction();
try {
 $now=gmdate('Y-m-d H:i:s'); $token=bin2hex(random_bytes(6));
 $db->insert('department',['code'=>'RT-'.$token,'name'=>'Recette fictive','is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);$dept=(int)$db->lastInsertId();
 $roles=['owner'=>'ROLE_EMPLOYEE','head'=>'ROLE_DEPARTMENT_HEAD','do'=>'ROLE_DO','dg'=>'ROLE_DG','other'=>'ROLE_EMPLOYEE'];$ids=[];
 foreach($roles as $key=>$role){$db->insert('app_user',['email'=>$key.'.'.$token.'@example.invalid','password'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),'roles'=>json_encode([$role]),'first_name'=>'Test','last_name'=>$key,'job_title'=>'Recette','phone_primary'=>'000000000','session_timeout'=>30,'must_change_password'=>0,'is_active'=>1,'created_at'=>$now,'updated_at'=>$now,'security_version'=>1,'department_id'=>in_array($key,['owner','head'],true)?$dept:null]);$ids[$key]=(int)$db->lastInsertId();}
 $db->update('department',['head_id'=>$ids['head']],['id'=>$dept]);
 $grants=['ROLE_EMPLOYEE'=>['request.create','request.view.own'],'ROLE_DEPARTMENT_HEAD'=>['request.create','request.view.own','request.view.department','request.approve.department'],'ROLE_DO'=>['request.view.all','request.approve.direction'],'ROLE_DG'=>['request.view.all','request.approve.direction','request.override']];
 foreach(array_unique(array_merge(['permission.manage','user.manage'],...array_values($grants))) as $code) $db->executeStatement('INSERT INTO permission (code,label,category) VALUES (?,?,?) ON DUPLICATE KEY UPDATE code=code',[$code,$code,'request']);
 foreach($grants as $role=>$codes)foreach($codes as $code)$db->executeStatement('INSERT INTO role_permission (role,permission_id) SELECT ?,id FROM permission WHERE code=? ON DUPLICATE KEY UPDATE role=role',[$role,$code]);
 $day=0;$new=function(string $who='owner',?string $date=null)use($sub,$ids,&$day){$date??=sprintf('2027-02-%02d',++$day);return $sub->submit($ids[$who],1,['type'=>'hours','reason'=>'Recette fictive','startDate'=>$date,'startTime'=>'09:00','endTime'=>'10:00','resumeDate'=>$date,'resumeTime'=>'10:00']);};
 $act=fn(string $who,array $r,string $action,?string $comment='Motif fictif')=>$svc->decide($ids[$who],1,$r['id'],$r['version'],$action,$comment);
 $state=function(array $r,string $status,int $step,int $version,string $label)use($db,$check){$row=$db->fetchAssociative('SELECT status,validation_step,version FROM absence_request WHERE id=?',[$r['id']]);$check($row['status']===$status&&(int)$row['validation_step']===$step&&(int)$row['version']===$version,$label);};
 $r=$new();$state($r,'submitted',1,1,'Submission');$deny(fn()=>$act('owner',$r,'approve'),403,'Self approval');$deny(fn()=>$act('other',$r,'approve'),404,'Out of scope');$deny(fn()=>$act('do',$r,'approve'),403,'Wrong step');
 $a=$act('head',$r,'approve');$state($a,'in_review',2,2,'Head approval');$deny(fn()=>$act('head',$r,'approve'),409,'Stale version');$b=$act('do',$a,'approve');$state($b,'in_review',3,3,'DO approval');$c=$act('dg',$b,'approve');$state($c,'approved',3,4,'DG approval');$deny(fn()=>$act('dg',$c,'override_reject'),409,'Final immutable');
 $check((int)$db->fetchOne('SELECT COUNT(*) FROM absence_request_decision WHERE request_id=?',[$r['id']])===3,'Decision history');$check((int)$db->fetchOne("SELECT COUNT(*) FROM permission_audit_log WHERE target=? AND action='ABSENCE_DECISION'",['absence:'.$r['id']])===3,'Audit history');
 $r=$new();$deny(fn()=>$act('head',$r,'reject'),422,'Head cannot reject');$a=$act('head',$r,'unfavorable');$state($a,'in_review',2,2,'Unfavorable opinion');$b=$act('do',$a,'reject');$state($b,'rejected',2,3,'DO rejection');$c=$act('dg',$b,'override_approve');$state($c,'approved',3,4,'DG arbitration');
 $r=$new();$deny(fn()=>$act('dg',$r,'override_approve',''),422,'Override reason required');$a=$act('dg',$r,'override_approve');$state($a,'approved',3,2,'Early DG arbitration');
 $r=$new();$a=$act('head',$r,'request_complement');$state($a,'complement_required',1,2,'Complement requested');$deny(fn()=>$act('head',$a,'approve'),409,'Suspended workflow');$b=$act('owner',$a,'complement');$state($b,'in_review',1,3,'Complement received');$check($db->fetchOne('SELECT reason FROM absence_request WHERE id=?',[$r['id']])==='Recette fictive','Original reason preserved');
 $r=$new('head');$state($r,'submitted',2,1,'Head own request routed directly to DO');$a=$act('do',$r,'approve');$state($a,'in_review',3,2,'DO approves head request');
 $db->update('department',['head_id'=>null],['id'=>$dept]);$r=$new();$a=$act('do',$r,'take_over');$state($a,'in_review',2,2,'Missing head bypass');$db->update('department',['head_id'=>$ids['head']],['id'=>$dept]);
 $r=$new('owner','2027-02-20');$a=$act('head',$r,'approve');$b=$act('do',$a,'reject');$new('owner','2027-02-20');$deny(fn()=>$act('dg',$b,'override_approve'),409,'Overlap arbitration blocked');$state($b,'rejected',2,3,'Rejected state preserved');
 $check((int)$db->fetchOne('SELECT COUNT(*) FROM absence_request_decision WHERE request_id=?',[$r['id']])===2,'No decision on failed arbitration');
} finally { while($db->isTransactionActive())$db->rollBack(); $kernel->shutdown(); }
echo "$n checks passed; fixture transaction rolled back\n";
