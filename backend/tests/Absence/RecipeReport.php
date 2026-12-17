<?php
declare(strict_types=1);
final class RecipeReport {
 private array $checks=[]; private array $duplicates=[]; private int $start; private int $last; private bool $done=false; private string $id;
 public function __construct(private string $suite,private int $expected,private string $dir){
  $this->start=$this->last=hrtime(true); $this->id=bin2hex(random_bytes(16));
  register_shutdown_function(function(){if(!$this->done){try{$this->finish(false);}catch(Throwable){fwrite(STDERR,"Report write failed\n");}}});
 }
 public function record(int $id,bool $ok):void {
  $now=hrtime(true); if(isset($this->checks[$id])){$this->duplicates[]=$id;return;}
  $this->checks[$id]=['id'=>$id,'status'=>$ok?'passed':'failed','durationMs'=>round(($now-$this->last)/1e6,3),'error'=>$ok?null:'assertion_failed']; $this->last=$now;
 }
 public function finish(bool $completed):string {
  if($this->done)throw new LogicException('Report already finalized');
  $missing=array_values(array_diff(range(1,$this->expected),array_keys($this->checks))); $unexpected=array_values(array_diff(array_keys($this->checks),range(1,$this->expected)));
  $passed=count(array_filter($this->checks,fn($c)=>$c['status']==='passed')); $failed=count($this->checks)-$passed;
  $ok=$completed&&!$missing&&!$unexpected&&!$this->duplicates&&!$failed;
  $data=['schemaVersion'=>1,'runId'=>$this->id,'suite'=>$this->suite,'environment'=>'test','status'=>$ok?'passed':'failed','completed'=>$completed,'durationMs'=>round((hrtime(true)-$this->start)/1e6,3),'durationMode'=>'elapsed_between_checkpoints','summary'=>['expected'=>$this->expected,'passed'=>$passed,'failed'=>$failed,'missing'=>$missing,'duplicates'=>$this->duplicates,'unexpected'=>$unexpected],'checks'=>array_values($this->checks),'error'=>$completed?null:'suite_interrupted','expectedExitCode'=>$ok?0:1];
  if(!is_dir($this->dir)&&!mkdir($this->dir,0700,true)&&!is_dir($this->dir))throw new RuntimeException('Report directory unavailable');
  $path=$this->dir.'/'.$this->suite.'-'.$this->id.'.json'; $tmp=$path.'.tmp'; $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;
  try { $f=fopen($tmp,'xb'); if(!$f)throw new RuntimeException('Report open failed'); try{if(fwrite($f,$json)!==strlen($json)||!fflush($f))throw new RuntimeException('Report write failed'); if(function_exists('fsync')&&!fsync($f))throw new RuntimeException('Report sync failed');}finally{fclose($f);} if(!rename($tmp,$path))throw new RuntimeException('Report publish failed'); }finally{if(is_file($tmp))unlink($tmp);}
  $this->done=true; echo 'JSON REPORT: '.$path.PHP_EOL; if($completed&&!$ok)throw new RuntimeException('Report validation failed'); return $path;
 }
}
