<?php
declare(strict_types=1);
require __DIR__.'/../../src/Security/Permission/PermissionAdministrationError.php';
require __DIR__.'/../../src/Absence/AbsenceRead.php';
use App\Absence\AbsenceRead as R;
use App\Security\Permission\PermissionAdministrationError;
$n=0;function check(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('Check '.($n+1).' failed');++$n;}
check(R::scope([],1,2)===['1=0',[]]);
check(R::scope(['request.view.all'],1,2)===['1=1',[]]);
check(R::scope(['request.view.own'],1,2)===['(r.requester_id=?)',[1]]);
check(R::scope(['request.view.department'],1,null)===['1=0',[]]);
check(R::scope(['request.view.department','request.view.own'],1,2)===['(r.requester_id=? OR r.department_id=?)',[1,2]]);
check(R::filters([])===[[],[],1,'DESC']);
check(R::filters(['q'=>'a%_!'])[1]===['%a!%!_!!%','%a!%!_!!%']);
check(R::filters(['from'=>'2026-12-23','to'=>'2026-12-24'])[1]===['2026-12-22 23:00:00','2026-12-24 23:00:00']);
check(R::local('2026-12-24 23:00:00',true)==='2026-12-24 00:00');
check(R::local('2026-12-21 07:00:00')==='2026-12-21 08:00');
foreach([['page'=>'0'],['page'=>'1 OR 1=1'],['sort'=>'DROP'],['type'=>'x'],['status'=>'x'],['from'=>'2026-02-30'],['from'=>'2026-12-24','to'=>'2026-12-23'],['q'=>['x']],['unknown'=>'x']] as $q){try{R::filters($q);check(false);}catch(PermissionAdministrationError $e){check($e->status===400);}}
echo "$n checks passed\n";
