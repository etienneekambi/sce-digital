<?php
declare(strict_types=1);
final class FinalReportValidator
{
    public static function validate(string $path,string $suite,int $expected): array
    {
        $d=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        $fail=static function(bool $ok):void {if(!$ok)throw new RuntimeException('Invalid recipe evidence');};
        $fail(is_array($d)&&($d['schemaVersion']??null)===1&&($d['suite']??null)===$suite&&($d['environment']??null)==='test'&&($d['status']??null)==='passed'&&($d['completed']??null)===true&&($d['expectedExitCode']??null)===0&&array_key_exists('error',$d)&&$d['error']===null);
        $id=$d['runId']??''; $fail(is_string($id)&&preg_match('/^[a-f0-9]{32}$/D',$id)===1&&basename($path)===$suite.'-'.$id.'.json');
        $duration=static fn($v)=> (is_int($v)||is_float($v))&&is_finite((float)$v)&&$v>=0;
        $fail($duration($d['durationMs']??null)&&($d['durationMode']??null)==='elapsed_between_checkpoints');
        $fail(($d['summary']??null)===['expected'=>$expected,'passed'=>$expected,'failed'=>0,'missing'=>[],'duplicates'=>[],'unexpected'=>[]]);
        $checks=$d['checks']??null; $fail(is_array($checks)&&array_is_list($checks)&&count($checks)===$expected);
        $sum=0.0;
        foreach($checks as $i=>$c){$fail(is_array($c)&&array_keys($c)===['id','status','durationMs','error']&&$c['id']===$i+1&&$c['status']==='passed'&&$c['error']===null&&$duration($c['durationMs']));$sum+=$c['durationMs'];}
        $fail($sum<=$d['durationMs']+($expected+1)*0.001);
        $fail(array_keys($d)===['schemaVersion','runId','suite','environment','status','completed','durationMs','durationMode','summary','checks','error','expectedExitCode']);
        return ['suite'=>$suite,'runId'=>$id,'checks'=>$expected,'durationMs'=>$d['durationMs'],'sha256'=>hash_file('sha256',$path),'file'=>basename($path)];
    }
}
