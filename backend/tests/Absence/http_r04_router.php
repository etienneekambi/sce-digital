<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$nonce=getenv('SCE_R04_NONCE');
if (!$nonce || !hash_equals($nonce,$_SERVER['HTTP_X_R04_GUARD']??'') || getenv('APP_ENV')!=='test') {http_response_code(403);exit;}
require_once $root.'/vendor/autoload.php';
$_SERVER['APP_ENV']=$_ENV['APP_ENV']='test';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env');
$guard=new App\Kernel('test',true);$guard->boot();
$db=$guard->getContainer()->get('doctrine')->getConnection();
if($db->fetchOne('SELECT DATABASE()')!=='sce_digital_test'){http_response_code(503);exit;}
if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/__r04_guard'){header('Content-Type: application/json');echo json_encode(['nonce'=>$nonce]);$guard->shutdown();return;}
// Dispatch explicitly: Symfony Runtime's front controller can re-enter the
// router when PHP CLI server sets SCRIPT_FILENAME to the router itself.
$_SERVER['SCRIPT_FILENAME']=$root.'/public/index.php';
$_SERVER['SCRIPT_NAME']=$_SERVER['PHP_SELF']='/index.php';
$_SERVER['DOCUMENT_ROOT']=$root.'/public';
$request=Symfony\Component\HttpFoundation\Request::createFromGlobals();
try {
    $response=$guard->handle($request);
    $response->send();
    $guard->terminate($request,$response);
} finally {
    $guard->shutdown();
}
