<?php
declare(strict_types=1);
require __DIR__.'/FinalReportValidator.php';
if(PHP_SAPI!=='cli'||$argc!==2||$argv[1]!=='--confirm-sce-digital-test'){fwrite(STDERR,"Confirmation required\n");exit(2);}
$root=dirname(__DIR__,2); $dir=$root.'/var/recipe-reports';
if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Report directory unavailable');
$lock=fopen($dir.'/r05f.lock','c'); if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){fwrite(STDERR,"Another final recipe is running\n");exit(2);}
$results=[];$ok=false;$stage='preflight';$start=hrtime(true);
$run=static function(array $args)use($root):void{
    $p=proc_open(array_merge([PHP_BINARY],$args),[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes,$root,['APP_ENV'=>'test']+getenv(),['bypass_shell'=>true]);
    if(!is_resource($p)||proc_close($p)!==0)throw new RuntimeException('Child process failed');
};
try{
    $run(['tests/Absence/final_r05f_guard.php']);
    foreach(['working_days_check','submission_input_check','attachment_check','read_check','workflow_check','decision_input_check','report_r05e_check','final_r05f_validator_check'] as $script){$stage=$script;$run(['tests/Absence/'.$script.'.php']);$results[]=['suite'=>$script,'exitCode'=>0];}
    foreach(['http_r04'=>66,'http_r05b'=>107,'transaction_r05c_p3'=>68] as $suite=>$count){
        $stage=$suite;$before=glob($dir.'/'.$suite.'-*.json')?:[];
        $run(['tests/Absence/'.$suite.'_json.php','--confirm-sce-digital-test']);
        $fresh=array_values(array_diff(glob($dir.'/'.$suite.'-*.json')?:[],$before));
        if(count($fresh)!==1)throw new RuntimeException('Expected exactly one new report');
        $evidence=FinalReportValidator::validate($fresh[0],$suite,$count); foreach($results as $prior)if(($prior['runId']??null)===$evidence['runId'])throw new RuntimeException('Duplicate run ID'); $results[]=$evidence+['exitCode'=>0];
        $run(['tests/Absence/final_r05f_guard.php']);
    }
    $stage='schema_test';$run(['bin/console','doctrine:schema:validate','--env=test']);
    $stage='container_test';$run(['bin/console','lint:container','--env=test']);
    $ok=true;$stage='completed';
}catch(Throwable $e){fwrite(STDERR,"Final recipe failed at $stage\n");}
finally{
    $path=$dir.'/final_r05f-'.bin2hex(random_bytes(16)).'.json';$tmp=$path.'.tmp';
    try{$json=json_encode(['schemaVersion'=>1,'suite'=>'final_r05f','status'=>$ok?'passed':'failed','stage'=>$stage,'durationMs'=>round((hrtime(true)-$start)/1e6,3),'results'=>$results,'expectedExitCode'=>$ok?0:1],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;
        if(file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)||!rename($tmp,$path))throw new RuntimeException('Manifest publication failed');echo "FINAL REPORT: $path\n";
    }catch(Throwable){$ok=false;fwrite(STDERR,"Manifest publication failed\n");}finally{if(is_file($tmp))unlink($tmp);flock($lock,LOCK_UN);fclose($lock);}
}
exit($ok?0:1);
