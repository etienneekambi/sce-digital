<?php
declare(strict_types=1);
require __DIR__.'/RecipeReport.php';
$dir=sys_get_temp_dir().'/sce-report-'.bin2hex(random_bytes(8)); $n=0;
$check=function(bool $ok,string $label)use(&$n){if(!$ok)throw new RuntimeException($label);echo 'OK '.++$n.' '.$label.PHP_EOL;};
try{
 $r=new RecipeReport('selftest',2,$dir);$r->record(1,true);$r->record(2,true);$p=$r->finish(true);$a=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
 $check($a['status']==='passed','Complete report');$check($a['summary']['passed']===2,'Count');$check($a['expectedExitCode']===0,'Success exit expectation');$check($a['checks'][0]['durationMs']>=0,'Timing');
 $r=new RecipeReport('selftest',3,$dir);$r->record(1,false);$r->record(1,true);$r->record(4,true);$p=$r->finish(false);$b=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
 $check($b['status']==='failed','Interrupted report');$check($b['summary']['missing']===[2,3],'Missing');$check($b['summary']['duplicates']===[1],'Duplicate');$check($b['summary']['unexpected']===[4],'Unexpected');$check($b['expectedExitCode']===1,'Failure exit expectation');$check($a['runId']!==$b['runId'],'Unique run');$check(glob($dir.'/*.tmp')===[],'No temporary report');
 $r=new RecipeReport('selftest',1,$dir);$r->record(1,false);$p=$r->finish(false);$c=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);$check($c['checks'][0]['error']==='assertion_failed'&&$c['summary']['failed']===1,'Sanitized assertion failure');
 echo "$n checks passed\n";
}finally{foreach(glob($dir.'/*')?:[] as $p)unlink($p);if(is_dir($dir))rmdir($dir);}
