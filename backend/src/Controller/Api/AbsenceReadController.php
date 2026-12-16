<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Absence\AbsenceRead;
use App\Entity\User;
use App\Security\Permission\PermissionAdministrationError;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,JsonResponse};
use Symfony\Component\Routing\Attribute\Route;
final class AbsenceReadController extends AbstractController
{
    private function execute(Request $r,callable $fn): JsonResponse
    {
        $h=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'];$u=$this->getUser();
        if(!$u instanceof User||$u->getId()===null||!$r->hasSession())return new JsonResponse(['error'=>'Authentification requise.'],401,$h);
        $v=$r->getSession()->get('sce_security_version');
        if(!is_int($v)||$v<1)return new JsonResponse(['error'=>'Session expirée.'],401,$h);
        try{return new JsonResponse($fn($u->getId(),$v),200,$h);}catch(PermissionAdministrationError $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$h);}
    }
    #[Route('/api/absences',methods:['GET'])]
    public function listing(Request $r,AbsenceRead $service): JsonResponse{return $this->execute($r,fn($id,$v)=>$service->listing($id,$v,$r->query->all()));}
    #[Route('/api/absences/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function detail(int $id,Request $r,AbsenceRead $service): JsonResponse{return $this->execute($r,fn($actor,$v)=>$service->detail($actor,$v,$id));}
}
