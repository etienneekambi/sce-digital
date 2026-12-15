<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Entity\User;
use App\Security\Permission\{ReferentialAdministration,PermissionAdministrationError};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,JsonResponse};
use Symfony\Component\Routing\Attribute\Route;
#[Route('/api/admin/referentials')]
final class ReferentialAdministrationController extends AbstractController {
 private function execute(callable $fn,int $status=200): JsonResponse {
  $u=$this->getUser();$h=['Cache-Control'=>'no-store'];
  if(!$u instanceof User||$u->getId()===null)return new JsonResponse(['error'=>'Authentification requise.'],401,$h);
  if(!$this->isGranted('PERMISSION_referential.manage'))return new JsonResponse(['error'=>'Permission insuffisante.'],403,$h);
  try{return new JsonResponse($fn($u->getId()),$status,$h);}catch(PermissionAdministrationError $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$h);}
 }
 #[Route('/{kind}',requirements:['kind'=>'departments|projects'],methods:['GET'])]
 public function list(string $kind,ReferentialAdministration $s): JsonResponse{return $this->execute(fn($a)=>$s->list($a,$kind));}
 #[Route('/{kind}',requirements:['kind'=>'departments|projects'],methods:['POST'])]
 public function create(string $kind,Request $r,ReferentialAdministration $s): JsonResponse{return $this->execute(fn($a)=>$s->save($a,$kind,null,AdminJson::body($r,['code','name','description','responsibleId','active'],['code','name'])),201);}
 #[Route('/departments/{id}/assignments',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['PUT'])]
 public function assign(int $id,Request $r,ReferentialAdministration $s): JsonResponse{return $this->execute(fn($a)=>$s->assign($a,$id,AdminJson::body($r,['userId','expectedDepartmentId','attach'],['userId','expectedDepartmentId','attach'])));}
 #[Route('/{kind}/{id}',requirements:['kind'=>'departments|projects','id'=>'[1-9][0-9]{0,9}'],methods:['PUT'])]
 public function update(string $kind,int $id,Request $r,ReferentialAdministration $s): JsonResponse{return $this->execute(fn($a)=>$s->save($a,$kind,$id,AdminJson::body($r,['code','name','description','responsibleId','active'],['code','name','description','responsibleId','active'])));}
 #[Route('/{kind}/{id}',requirements:['kind'=>'departments|projects','id'=>'[1-9][0-9]{0,9}'],methods:['DELETE'])]
 public function delete(string $kind,int $id,ReferentialAdministration $s): JsonResponse{return $this->execute(fn($a)=>$s->delete($a,$kind,$id));}
}
