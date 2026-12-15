<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/vendor/autoload.php';
use Doctrine\DBAL\DriverManager;
use App\Security\Permission\UserPermissionAdministration;
use App\Security\Permission\PermissionAdministrationError;
try {
    $url=getenv('DATABASE_URL');
    if (!is_string($url)||!preg_match('~/sce_digital_recette_c7(?:\?|$)~',$url)) throw new RuntimeException('Invalid environment');
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $db=DriverManager::getConnection($input['params']);
    if ($db->fetchOne('SELECT DATABASE()')!=='sce_digital_recette_c7_test') throw new RuntimeException('Invalid database');
    echo 'READY '.$db->fetchOne('SELECT CONNECTION_ID()').PHP_EOL; flush();
    try { (new UserPermissionAdministration($db))->replace($input['actor'],$input['target'],$input['exceptions'],$input['version']); echo "RESULT 200\n"; }
    catch (PermissionAdministrationError $e) { echo 'RESULT '.$e->status.PHP_EOL; }
    $db->close();
} catch (Throwable $e) { fwrite(STDERR,"Worker failure\n"); exit(1); }
