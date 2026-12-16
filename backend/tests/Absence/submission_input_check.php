<?php
declare(strict_types=1);
require __DIR__.'/../../src/Security/Permission/PermissionAdministrationError.php';
require __DIR__.'/../../src/Absence/AbsenceInput.php';
require __DIR__.'/../../src/Absence/WorkingDayCalculator.php';
use App\Absence\{AbsenceInput,WorkingDayCalculator};
use App\Security\Permission\PermissionAdministrationError;
$parser=new AbsenceInput(); $n=0;
function check(bool $ok): void { global $n; if (!$ok) throw new RuntimeException('Check failed '.($n+1)); ++$n; }
$hours=['type'=>'hours','reason'=>'Test','startDate'=>'2026-12-18','startTime'=>'08:00','endTime'=>'10:30','resumeDate'=>'2026-12-18','resumeTime'=>'10:30'];
$days=['type'=>'days','reason'=>'Test','startDate'=>'2026-12-18','endDate'=>'2026-12-21','resumeDate'=>'2026-12-22','resumeTime'=>'08:00'];
$p=$parser->parse($hours); check($p['minutes']===150); check($p['start']->setTimezone(new DateTimeZone('UTC'))->format('H:i')==='07:00'); check($p['resume']==$p['end']);
$p=$parser->parse($days); check($p['end']->format('Y-m-d H:i')==='2026-12-22 00:00'); check((new WorkingDayCalculator())->count('2026-12-18','2026-12-21',['2026-12-19'])===2);
foreach ([[$hours,['startDate'=>'2026-02-30']],[$hours,['endTime'=>'08:00']],[$hours,['endTime'=>'24:00']],[$hours,['resumeTime'=>'10:29']],[$hours,['requesterId'=>1]],[$hours,['durationMinutes'=>1]],[$hours,['reason'=>' ']],[$hours,['reason'=>str_repeat('é',2001)]],[$hours,['reason'=>[]]],[$hours,['endDate'=>'2026-12-18']],[$days,['startTime'=>'08:00']],[$days,['resumeDate'=>'2026-12-21']],[$days,['endDate'=>'2028-01-01']],[$days,['endDate'=>'2026-12-17']],[$days,['type'=>'other']]] as [$base,$changes]) { try { $parser->parse(array_replace($base,$changes)); check(false); } catch (PermissionAdministrationError $e) { check($e->status===422); } }
echo "$n checks passed\n";
