<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Entity\User;
use App\Needs\NeedWriteService;
use App\Security\Permission\PermissionAdministrationError;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,JsonResponse,Response};
use Symfony\Component\Routing\Attribute\Route;
#[Route('/api/needs')]
final class NeedWriteController extends AbstractController {
    private const FIELDS=['projectId','beneficiary','beneficiaryUserId','projectManagerName','items'];
    private function execute(callable $fn,int $status=200): Response {
        $u=$this->getUser();$h=['Cache-Control'=>'no-store'];
        if(!$u instanceof User||$u->getId()===null)return new JsonResponse(['error'=>'Authentification requise.'],401,$h);
        try{$result=$fn($u->getId());return $status===204?new Response('',204,$h):new JsonResponse($result,$status,$h);}catch(PermissionAdministrationError $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$h);}
    }
    private function version(Request $r): int { $v=AdminJson::body($r,['version'],['version'])['version'];if(!is_int($v)||$v<1)throw new PermissionAdministrationError(422,'Version invalide.');return $v; }
    #[Route('',methods:['POST'])]
    public function create(Request $r,NeedWriteService $s): Response {return $this->execute(function($a) use($r,$s){
        if(!str_starts_with((string)$r->headers->get('Content-Type'),'multipart/form-data'))return $s->create($a,AdminJson::body($r,self::FIELDS,['projectId','items']));
        $payload=$r->request->get('payload');if(!is_string($payload))throw new PermissionAdministrationError(400,'Données manquantes.');
        $files=$r->files->all();$count=count($files['line']??[])+count($files['general']??[]);if((string)$count!==$r->request->get('fileCount')||$count>20)throw new PermissionAdministrationError(422,'Transfert de fichiers incomplet ou limite dépassée.');
        $json=new Request([],[],[],[],[],[],$payload);
        return $s->create($a,AdminJson::body($json,self::FIELDS,['projectId','items']),$r->files->all(),$this->getParameter('kernel.project_dir').'/var/need-attachments');
        },201);}
    #[Route('/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['PUT'])]
    public function update(int $id,Request $r,NeedWriteService $s): Response {return $this->execute(fn($a)=>$s->update($a,$id,AdminJson::body($r,[...self::FIELDS,'version'],['projectId','items','version'])));}
    #[Route('/{id}/edit',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function edit(int $id,Request $r,NeedWriteService $s): Response {return $this->execute(function($a) use($id,$r,$s){
        $payload=$r->request->get('payload'); if(!is_string($payload))throw new PermissionAdministrationError(400,'Données manquantes.');
        $files=$r->files->all(); if(!is_array($files['line']??[])||!is_array($files['general']??[]))throw new PermissionAdministrationError(422,'Fichiers invalides.');
        $count=count($files['line']??[])+count($files['general']??[]); if((string)$count!==$r->request->get('fileCount')||$count>20)throw new PermissionAdministrationError(422,'Transfert incomplet.');
        return $s->update($a,$id,AdminJson::body(new Request([],[],[],[],[],[],$payload),[...self::FIELDS,'version'],['projectId','items','version']),$files,$this->getParameter('kernel.project_dir').'/var/need-attachments');
    });}
    #[Route('/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['DELETE'])]
    public function delete(int $id,Request $r,NeedWriteService $s): Response {return $this->execute(fn($a)=>$s->delete($a,$id,$this->version($r)),204);}
    #[Route('/{id}/submit',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function submit(int $id,Request $r,NeedWriteService $s): Response {return $this->execute(fn($a)=>$s->submit($a,$id,$this->version($r)));}
}
