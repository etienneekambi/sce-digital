<?php
declare(strict_types=1);
use App\Kernel;
use App\Needs\NeedWriteService;
use App\Security\Permission\PermissionAdministrationError;
use App\Tests\Security\RecipeDatabaseGuard;
use Symfony\Component\Dotenv\Dotenv;
require dirname(__DIR__,2).'/vendor/autoload.php';
try {
 if (RecipeDatabaseGuard::expectedDatabase() !== 'sce_digital_recette_c7_test') throw new RuntimeException('Unsafe environment');
 (new Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
 $kernel=new Kernel('test',true); $kernel->boot();
 try {
  $c=$kernel->getContainer()->get('test.service_container'); $db=$c->get('doctrine')->getConnection();
  if ($db->fetchOne('SELECT DATABASE()') !== 'sce_digital_recette_c7_test') throw new RuntimeException('Unsafe database');
  $connection=(int)$db->fetchOne('SELECT CONNECTION_ID()');
  file_put_contents($argv[4],(string)$connection);
  $deadline=microtime(true)+20;
  while (!is_file($argv[3])) { if(microtime(true)>$deadline) throw new RuntimeException('Barrier timeout'); usleep(10000); }
  try { $result=$c->get(NeedWriteService::class)->submit((int)$argv[1],(int)$argv[2],1); $out=['status'=>200,'result'=>$result]; }
  catch(PermissionAdministrationError $e){$out=['status'=>$e->status];}
  echo json_encode($out+['connection'=>$connection],JSON_THROW_ON_ERROR);
 } finally {$kernel->shutdown();}
} catch(Throwable $e){fwrite(STDERR,$e::class.': '.$e->getMessage());exit(1);}
