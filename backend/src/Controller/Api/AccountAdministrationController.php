<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Entity\User;
use App\Security\Permission\{AccountAdministration,AccountMutationService,PermissionAdministrationError};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,JsonResponse};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin')]
final class AccountAdministrationController extends AbstractController
{
    private function execute(callable $operation,int $status=200): JsonResponse
    {
        $u=$this->getUser();
        $headers=['Cache-Control'=>'no-store'];
        if (!$u instanceof User || $u->getId()===null) return new JsonResponse(['error'=>'Authentification requise.'],401,$headers);
        if (!$this->isGranted('PERMISSION_user.manage')) return new JsonResponse(['error'=>'Permission insuffisante.'],403,$headers);
        try { return new JsonResponse($operation($u->getId()),$status,$headers); }
        catch (PermissionAdministrationError $e) { return new JsonResponse(['error'=>$e->getMessage()],$e->status,$headers); }
    }
    #[Route('/users',methods:['GET'])]
    public function users(AccountAdministration $s): JsonResponse { return $this->execute(fn($a)=>['users'=>$s->users($a)]); }
    #[Route('/users',methods:['POST'])]
    public function create(Request $r,AccountAdministration $s): JsonResponse { return $this->execute(fn($a)=>$s->create($a,AdminJson::body($r,['email','firstName','lastName','jobTitle','phonePrimary','phoneSecondary','departmentId','sessionTimeout','roles'],['email','firstName','lastName','jobTitle','phonePrimary'])),201); }
    #[Route('/users/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['PATCH'])]
    public function update(int $id,Request $r,AccountAdministration $s): JsonResponse { return $this->execute(fn($a)=>$s->updateProfile($a,$id,AdminJson::body($r,['email','firstName','lastName','jobTitle','phonePrimary','phoneSecondary','departmentId','sessionTimeout']))); }
    #[Route('/users/{id}/roles',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['PUT'])]
    public function roles(int $id,Request $r,AccountMutationService $s): JsonResponse { return $this->execute(function($a)use($id,$r,$s){$d=AdminJson::body($r,['roles'],['roles']);if(!is_array($d['roles']))throw new PermissionAdministrationError(400,'Liste de rôles requise.');return $s->changeRoles($a,$id,$d['roles']);}); }
    #[Route('/users/{id}/active',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['PUT'])]
    public function active(int $id,Request $r,AccountMutationService $s): JsonResponse { return $this->execute(function($a)use($id,$r,$s){$d=AdminJson::body($r,['active'],['active']);if(!is_bool($d['active']))throw new PermissionAdministrationError(400,'Booléen requis.');return $s->setActive($a,$id,$d['active']);}); }
    #[Route('/users/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['DELETE'])]
    public function delete(int $id,AccountMutationService $s): JsonResponse { return $this->execute(fn($a)=>$s->deleteAccount($a,$id)); }
    #[Route('/users/{id}/reset-password',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function reset(int $id,AccountMutationService $s): JsonResponse { return $this->execute(fn($a)=>$s->resetPassword($a,$id)); }
    #[Route('/audit',methods:['GET'])]
    public function audit(AccountAdministration $s): JsonResponse { return $this->execute(fn($a)=>['audits'=>$s->audit($a)]); }
}
