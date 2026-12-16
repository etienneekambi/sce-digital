<?php
declare(strict_types=1);
require __DIR__.'/../../src/Security/Permission/PermissionAdministrationError.php';
require __DIR__.'/../../src/Absence/AbsenceWorkflow.php';
use App\Absence\AbsenceWorkflow as W;
use App\Security\Permission\PermissionAdministrationError as E;
$r=['status'=>'submitted','validation_step'=>1,'requester_id'=>1,'department_id'=>5];
$head=['id'=>2,'roles'=>['ROLE_DEPARTMENT_HEAD'],'rights'=>['request.approve.department'],'department'=>5];
$do=['id'=>3,'roles'=>['ROLE_DO'],'rights'=>['request.approve.direction'],'department'=>null];
$dg=['id'=>4,'roles'=>['ROLE_DG'],'rights'=>['request.approve.direction','request.override'],'department'=>null];
$owner=['id'=>1,'roles'=>['ROLE_EMPLOYEE'],'rights'=>['request.create'],'department'=>5];
$n=0;
function check($r,$a,$action,$status,$step,$comment='motif',$file=false,$available=true){global $n;$v=W::transition($r,$a,$action,$comment,$file,$available);if($v['status']!==$status||$v['step']!==$step)throw new RuntimeException($action);$n++;}
function deny($r,$a,$action,$code,$comment='motif',$file=false,$available=true){global $n;try{W::transition($r,$a,$action,$comment,$file,$available);}catch(E $e){if($e->status!==$code)throw $e;$n++;return;}throw new RuntimeException('Unexpected success '.$action);}
check($r,$head,'approve','in_review',2);check($r,$head,'unfavorable','in_review',2);deny($r,$head,'reject',422);deny($r,$head,'unfavorable',422,'');deny($r,$do,'approve',403);deny($r,$do,'take_over',403);check($r,$do,'take_over','in_review',2,'absence',false,false);deny($r,$do,'take_over',422,'',false,false);check($r,$dg,'override_approve','approved',3);check($r,$dg,'override_reject','rejected',3);deny($r,$dg,'override_approve',422,'');deny($r,$do,'override_approve',403);deny($r,$owner,'approve',403);deny($r,array_replace($head,['department'=>6]),'approve',403);deny($r,array_replace($head,['rights'=>[]]),'approve',403);deny($r,array_replace($head,['id'=>1]),'approve',403);
$r2=array_replace($r,['status'=>'in_review','validation_step'=>2]);check($r2,$do,'approve','in_review',3);check($r2,$do,'reject','rejected',2);deny($r2,$do,'reject',422,'');check($r2,$do,'request_complement','complement_required',2);$c=array_replace($r2,['status'=>'complement_required']);check($c,$owner,'complement','in_review',2,'texte',true);check($c,$owner,'close_for_resubmit','rejected',2);deny($c,$do,'approve',409);deny($c,$head,'complement',403);deny($c,$owner,'complement',422,'');deny($r,$owner,'complement',409);deny($r,$head,'approve',422,'ok',true);$rejected=array_replace($r2,['status'=>'rejected','last_decision'=>'rejected']);check($rejected,$dg,'override_approve','approved',3);deny(array_replace($rejected,['last_decision'=>'closed_for_resubmit']),$dg,'override_approve',409);$r3=array_replace($r2,['validation_step'=>3]);check($r3,$dg,'approve','approved',3);deny($r3,$do,'approve',403);deny(array_replace($r3,['status'=>'approved']),$dg,'override_reject',409);deny($r,$head,'approve',422,str_repeat('a',2001));echo "$n checks passed\n";
