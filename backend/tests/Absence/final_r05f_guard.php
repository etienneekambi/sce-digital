<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('APP_ENV')!=='test')exit(2);
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';
$_SERVER['APP_ENV']=$_ENV['APP_ENV']='test';(new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env');
$kernel=new App\Kernel('test',true);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
if($kernel->getEnvironment()!=='test'||$db->fetchOne('SELECT DATABASE()')!=='sce_digital_test'||!str_contains((string)$db->fetchOne('SELECT VERSION()'),'MariaDB'))throw new RuntimeException('Unsafe database');
foreach(['app_user','absence_request','need_request','absence_request_decision','absence_request_attachment','department','permission_audit_log','user_permission'] as $t)if((int)$db->fetchOne('SELECT COUNT(*) FROM '.$t)!==0)throw new RuntimeException('Nonempty test table: '.$t);
if((int)$db->fetchOne('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')!==0)throw new RuntimeException('Unexpected triggers');
$p=$root.'/var/private/absence/test';if(is_link($p)||(is_dir($p)&&count(scandir($p))!==2)||(file_exists($p)&&!is_dir($p)))throw new RuntimeException('Nonempty or unsafe test storage');
$kernel->shutdown();echo "Independent TEST guard OK\n";
