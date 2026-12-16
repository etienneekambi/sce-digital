<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Absence\{AbsenceInput,AbsenceSubmission,AbsenceAttachmentStore};
use App\Entity\User;
use App\Security\Permission\PermissionAdministrationError;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,JsonResponse};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\{CsrfToken,CsrfTokenManagerInterface};

#[Route('/api/absences')]
final class AbsenceSubmissionController extends AbstractController
{
    private function execute(Request $r,callable $fn,int $status=200): JsonResponse
    {
        $headers=['Cache-Control'=>'no-store']; $u=$this->getUser();
        if (!$u instanceof User || $u->getId()===null || !$r->hasSession()) return new JsonResponse(['error'=>'Authentification requise.'],401,$headers);
        $version=$r->getSession()->get('sce_security_version');
        if (!is_int($version)||$version<1) return new JsonResponse(['error'=>'Session expirée.'],401,$headers);
        try { return new JsonResponse($fn($u->getId(),$version),$status,$headers); }
        catch (PermissionAdministrationError $e) { return new JsonResponse(['error'=>$e->getMessage()],$e->status,$headers); }
    }
    #[Route('/referentials',methods:['GET'])]
    public function referentials(Request $r,AbsenceSubmission $service): JsonResponse { return $this->execute($r,fn($id,$v)=>$service->referentials($id,$v)); }
    #[Route('',methods:['POST'])]
    public function submit(Request $r,AbsenceSubmission $service,CsrfTokenManagerInterface $csrf,AbsenceAttachmentStore $store): JsonResponse
    {
        return $this->execute($r,function($id,$v) use($r,$service,$csrf,$store) {
            if (!$csrf->isTokenValid(new CsrfToken('api',$r->headers->get('X-CSRF-Token','')))) throw new PermissionAdministrationError(403,'CSRF invalide.');
            if ($r->getContentTypeFormat()==='form' && str_starts_with(strtolower($r->headers->get('Content-Type','')),'multipart/form-data')) {
                $fields=$r->request->all(); $files=$r->files->all();
                if (array_keys($fields)!==['payload'] || !is_string($fields['payload']) || array_diff(array_keys($files),['attachment'])) throw new PermissionAdministrationError(400,'Champs multipart invalides.');
                $file=$files['attachment']??null;
                if ($file!==null && !$file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) throw new PermissionAdministrationError(400,'Un seul justificatif autorisé.');
                $json=new Request(content:$fields['payload']);
                $data=AdminJson::body($json,AbsenceInput::FIELDS,AbsenceInput::REQUIRED);
                return $service->submit($id,$v,$data,$file===null?null:$store->prepare($file));
            }
            if ($r->getContentTypeFormat()!=='json') throw new PermissionAdministrationError(415,'Content-Type application/json requis.');
            return $service->submit($id,$v,AdminJson::body($r,AbsenceInput::FIELDS,AbsenceInput::REQUIRED));
        },201);
    }
}
