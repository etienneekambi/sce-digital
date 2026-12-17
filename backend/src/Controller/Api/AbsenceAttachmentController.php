<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Absence\AbsenceAttachmentRead;
use App\Entity\User;
use App\Security\Permission\PermissionAdministrationError;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response,JsonResponse,HeaderUtils};
use Symfony\Component\Routing\Attribute\Route;
final class AbsenceAttachmentController extends AbstractController
{
    #[Route('/api/absences/{id}/attachment',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function download(int $id,Request $r,AbsenceAttachmentRead $service): Response
    {
        return $this->serve($id,null,$r,$service);
    }
    #[Route('/api/absences/{id}/decisions/{decisionId}/attachment',name:'app_api_absence_complement_attachment',requirements:['id'=>'[1-9][0-9]{0,9}','decisionId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function downloadComplement(int $id,int $decisionId,Request $r,AbsenceAttachmentRead $service): Response
    {
        return $this->serve($id,$decisionId,$r,$service);
    }
    private function serve(int $id,?int $decisionId,Request $r,AbsenceAttachmentRead $service): Response
    {
        $headers=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']; $u=$this->getUser();
        if (!$u instanceof User || $u->getId()===null || !$r->hasSession()) return new JsonResponse(['error'=>'Authentification requise.'],401,$headers);
        $v=$r->getSession()->get('sce_security_version');
        if (!is_int($v)||$v<1) return new JsonResponse(['error'=>'Session expirée.'],401,$headers);
        try { $file=$decisionId===null?$service->get($u->getId(),$v,$id):$service->getComplement($u->getId(),$v,$id,$decisionId); }
        catch (PermissionAdministrationError $e) { return new JsonResponse(['error'=>$e->getMessage()],$e->status,$headers); }
        $fallback='justificatif.'.match($file['mime']){'application/pdf'=>'pdf','image/png'=>'png',default=>'jpg'};
        return new Response($file['bytes'],200,$headers+['Content-Type'=>'application/octet-stream','Content-Disposition'=>HeaderUtils::makeDisposition('attachment',str_replace('%','_',$file['name']),$fallback),'Content-Length'=>(string)strlen($file['bytes']),'Content-Security-Policy'=>"default-src 'none'; sandbox"]);
    }
}
