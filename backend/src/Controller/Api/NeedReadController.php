<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Entity\User;
use App\Needs\NeedReadService;
use App\Security\Permission\PermissionAdministrationError;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,JsonResponse};
use Symfony\Component\Routing\Attribute\Route;
#[Route('/api/needs')]
final class NeedReadController extends AbstractController
{
    private function execute(callable $operation): JsonResponse
    {
        $u=$this->getUser(); $headers=['Cache-Control'=>'no-store'];
        if (!$u instanceof User || $u->getId()===null) return new JsonResponse(['error'=>'Authentification requise.'],401,$headers);
        try { return new JsonResponse($operation($u->getId()),200,$headers); }
        catch (PermissionAdministrationError $e) { return new JsonResponse(['error'=>$e->getMessage()],$e->status,$headers); }
    }
    #[Route('',methods:['GET'])]
    public function list(Request $r,NeedReadService $service): JsonResponse
    {
        return $this->execute(function($actor) use($r,$service){ $page=$r->query->all()['page']??'1'; if (!is_string($page)||!preg_match('/^[1-9][0-9]{0,4}$/D',$page)) throw new PermissionAdministrationError(400,'Page invalide.'); return $service->list($actor,(int)$page); });
    }
    #[Route('/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function detail(int $id,NeedReadService $service): JsonResponse { return $this->execute(fn($actor)=>$service->detail($actor,$id)); }
    #[Route('/beneficiaries',methods:['GET'])]
    public function beneficiaries(Request $r,NeedReadService $service): JsonResponse
    {
        return $this->execute(function($actor) use($r,$service){ $q=$r->query->all()['q']??''; if (!is_string($q)) throw new PermissionAdministrationError(400,'Recherche invalide.'); return $service->beneficiaries($actor,$q); });
    }
    #[Route('/referentials',methods:['GET'])]
    public function referentials(NeedReadService $service): JsonResponse { return $this->execute(fn($actor)=>$service->referentials($actor)); }
}
