<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Absence\{AbsenceDecisionInput,AbsenceDecisionService};
use App\Entity\User;
use App\Security\Permission\PermissionAdministrationError as Error;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,JsonResponse};
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\{CsrfToken,CsrfTokenManagerInterface};
final class AbsenceDecisionController extends AbstractController
{
    #[Route('/api/absences/{id}/decisions',name:'app_api_absence_decision',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function decide(int $id,Request $r,AbsenceDecisionService $service,CsrfTokenManagerInterface $csrf): JsonResponse
    {
        $h=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'];
        $u=$this->getUser();
        if(!$u instanceof User||$u->getId()===null||!$r->hasSession()) return new JsonResponse(['error'=>'Authentification requise.'],401,$h);
        $v=$r->getSession()->get('sce_security_version');
        if(!is_int($v)||$v<1) return new JsonResponse(['error'=>'Session expirée.'],401,$h);
        try {
            if(!$csrf->isTokenValid(new CsrfToken('api',$r->headers->get('X-CSRF-Token','')))) throw new Error(403,'CSRF invalide.');
            $type=strtolower(trim(explode(';',$r->headers->get('Content-Type',''),2)[0]));
            $file=null;
            if($type==='multipart/form-data') {
                $fields=$r->request->all(); $files=$r->files->all();
                if(array_keys($fields)!==['payload']||!is_string($fields['payload'])||array_diff(array_keys($files),['attachment'])) throw new Error(400,'Champs multipart invalides.');
                $file=$files['attachment']??null;
                if(array_key_exists('attachment',$files)&&!$file instanceof UploadedFile) throw new Error(400,'Un seul justificatif autorisé.');
                $body=new Request(content:$fields['payload']);
            } elseif($type==='application/json') { $body=$r; }
            else throw new Error(415,'Content-Type non pris en charge.');
            [$expected,$action,$comment]=AbsenceDecisionInput::validate(AdminJson::body($body,['version','action','comment'],['version','action']),$file!==null);
            return new JsonResponse($service->decide($u->getId(),$v,$id,$expected,$action,$comment,$file),200,$h);
        } catch(Error $e) { return new JsonResponse(['error'=>$e->getMessage()],$e->status,$h); }
    }
    #[Route('/api/absences/{id}/actions',name:'app_api_absence_actions',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function actions(int $id,Request $r,AbsenceDecisionService $service): JsonResponse
    {
        $h=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'];
        $u=$this->getUser();
        if(!$u instanceof User||$u->getId()===null||!$r->hasSession()) return new JsonResponse(['error'=>'Authentification requise.'],401,$h);
        $v=$r->getSession()->get('sce_security_version');
        if(!is_int($v)||$v<1) return new JsonResponse(['error'=>'Session expirée.'],401,$h);
        try{return new JsonResponse($service->actions($u->getId(),$v,$id),200,$h);}
        catch(Error $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$h);}
    }
}
