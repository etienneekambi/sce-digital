<?php
declare(strict_types=1);
require __DIR__.'/../../src/Security/Permission/PermissionAdministrationError.php';
require __DIR__.'/../../src/Absence/AbsenceAttachmentStore.php';
use App\Absence\AbsenceAttachmentStore as Store;
use App\Security\Permission\PermissionAdministrationError;
$n=0;
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII=');
$pdf="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
foreach ([['a.png',$png,'image/png'],['a.PDF',$pdf,'application/pdf']] as [$name,$bytes,$mime]) { if(Store::validate($name,$bytes)!==$mime) throw new RuntimeException('MIME'); ++$n; }
foreach ([['a.jpg',$png],['a.php',$pdf],['a.pdf',''],['a.pdf',str_repeat('x',Store::MAX+1)],['a.pdf',substr($pdf,0,-7)],['a.png',substr($png,0,-12)],['../a.pdf',$pdf],['..\\a.pdf',$pdf],["a\n.pdf",$pdf],['a.pdf','<html>test</html>']] as [$name,$bytes]) { try { Store::validate($name,$bytes); throw new RuntimeException('Accepted '.$name); } catch(PermissionAdministrationError $e) { if($e->status!==422) throw $e; ++$n; } }
$root=sys_get_temp_dir().'/sce-a4-'.bin2hex(random_bytes(8));
$reflection=new ReflectionClass(Store::class); $store=$reflection->newInstanceWithoutConstructor();
$reflection->getProperty('root')->setValue($store,$root);
try {
    $file=['name'=>'a.pdf','mime'=>'application/pdf','bytes'=>$pdf];
    $a=$store->put($file); $b=$store->put($file);
    if ($a===$b || $store->read($a,strlen($pdf))!==$pdf) throw new RuntimeException('Storage'); $n+=2;
    file_put_contents($root.'/'.$a,'x',FILE_APPEND);
    try { $store->read($a,strlen($pdf)); throw new RuntimeException('Corruption accepted'); } catch(PermissionAdministrationError $e) { if($e->status!==503) throw $e; ++$n; }
    touch($root.'/'.$a,time()-90000); touch($root.'/'.$b,time()-90000);
    if ($store->orphans([$b],false)!==[$a] || !is_file($root.'/'.$a)) throw new RuntimeException('Dry run'); ++$n;
    if ($store->orphans([$b],true)!==[$a] || is_file($root.'/'.$a) || !is_file($root.'/'.$b)) throw new RuntimeException('Cleanup'); ++$n;
} finally { foreach(glob($root.'/*')?:[] as $p) unlink($p); if(is_dir($root)) rmdir($root); }
echo "$n checks passed\n";
