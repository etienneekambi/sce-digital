<?php
declare(strict_types=1);
require __DIR__.'/../../vendor/autoload.php';
use App\Absence\AbsenceDecisionInput as Input;
use App\Security\Permission\PermissionAdministrationError;
$n=0;
foreach(Input::ACTIONS as $action){if(Input::validate(['version'=>1,'action'=>$action],false)!==[1,$action,null])throw new RuntimeException('Invalid result'); echo 'OK '.++$n.' '.$action.PHP_EOL;}
foreach([[[],400],[['version'=>1,'action'=>'approve','actor'=>1],400],[['version'=>'1','action'=>'approve'],422],[['version'=>0,'action'=>'approve'],422],[['version'=>1,'action'=>[]],422],[['version'=>1,'action'=>'unknown'],422],[['version'=>1,'action'=>'approve','comment'=>[]],422],[['version'=>1,'action'=>'approve','comment'=>str_repeat('a',2001)],422],[['version'=>1,'action'=>'approve','comment'=>"a\0"],422]] as [$data,$status]){try{Input::validate($data,false);throw new RuntimeException('Expected rejection');}catch(PermissionAdministrationError $e){if($e->status!==$status)throw $e;echo 'OK '.++$n.' invalid input'.PHP_EOL;}}
try{Input::validate(['version'=>1,'action'=>'approve'],true);throw new RuntimeException('Expected rejection');}catch(PermissionAdministrationError $e){if($e->status!==422)throw $e;echo 'OK '.++$n.' attachment rejected'.PHP_EOL;}
if(Input::validate(['version'=>2,'action'=>'complement','comment'=>'Motif'],true)!==[2,'complement','Motif'])throw new RuntimeException('Invalid complement');echo 'OK '.++$n.' complement'.PHP_EOL;echo "$n checks passed\n";
