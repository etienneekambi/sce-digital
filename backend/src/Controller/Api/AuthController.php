<?php
namespace App\Controller\Api;
use App\Entity\User;
use App\Security\Permission\PermissionAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, JsonResponse};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
final class AuthController extends AbstractController {
    private function reply(array $data,int $status=200): JsonResponse { return new JsonResponse($data,$status,['Cache-Control'=>'no-store']); }
    #[Route('/api/auth/csrf',methods:['GET'])]
    public function csrf(CsrfTokenManagerInterface $csrf): JsonResponse { return $this->reply(['token'=>$csrf->getToken('api')->getValue()]); }
    #[Route('/api/auth/login',methods:['POST'])]
    public function login(): JsonResponse { return $this->reply(['error'=>'Connexion refusée.'],401); }
    #[Route('/api/auth/me',methods:['GET'])]
    public function me(): JsonResponse {
        $u=$this->getUser(); if (!$u instanceof User) return $this->reply(['error'=>'Authentification requise.'],401);
        return $this->reply(['id'=>$u->getId(),'email'=>$u->getEmail(),'firstName'=>$u->getFirstName(),'lastName'=>$u->getLastName(),'jobTitle'=>$u->getJobTitle(),'roles'=>$u->getRoles(),'phonePrimary'=>$u->getPhonePrimary(),'phoneSecondary'=>$u->getPhoneSecondary(),'sessionTimeout'=>$u->getSessionTimeout(),'mustChangePassword'=>$u->getMustChangePassword()]);
    }
    #[Route('/api/profile', methods: ['GET'])]
    public function profile(): JsonResponse {
        if (!$this->getUser() instanceof User) return $this->reply(['error'=>'Authentification requise.'],401);
        if (!$this->isGranted('PERMISSION_profile.manage')) return $this->reply(['error'=>'Permission insuffisante.'],403);
        return $this->me();
    }
    #[Route('/api/auth/permissions', methods: ['GET'])]
    public function permissions(PermissionAccess $access): JsonResponse {
        $u = $this->getUser();
        if (!$u instanceof User) return $this->reply(['error'=>'Authentification requise.'],401);
        if (!$u->isActive() || $u->getId() === null || $u->getMustChangePassword()) return $this->reply(['error'=>'Accès refusé.'],403);
        return $this->reply(['permissions'=>$access->effectivePermissions($u)]);
    }
    #[Route('/api/auth/session', methods: ['GET'])]
    public function session(Request $r): JsonResponse {
        $u = $this->getUser();
        if (!$u instanceof User) return $this->reply(['error'=>'Authentification requise.'],401);
        $now = time();
        $expires = (int) $r->getSession()->get('sce_last_activity') + max(5,min(120,$u->getSessionTimeout()))*60;
        return $this->reply(['remainingSeconds'=>max(0,$expires-$now)]);
    }
    #[Route('/api/auth/activity', methods: ['POST'])]
    public function activity(Request $r): JsonResponse {
        $u = $this->getUser();
        if (!$u instanceof User) return $this->reply(['error'=>'Authentification requise.'],401);
        $r->getSession()->set('sce_last_activity',time());
        return $this->session($r);
    }
    #[Route('/api/auth/logout',methods:['POST'])]
    public function logout(Request $r,TokenStorageInterface $tokens): JsonResponse { $tokens->setToken(null); $r->getSession()->invalidate(); return $this->reply(['authenticated'=>false]); }
    #[Route('/api/profile/password',methods:['POST'])]
    public function password(Request $r, UserPasswordHasherInterface $hasher, EntityManagerInterface $em,TokenStorageInterface $tokens): JsonResponse {
        $u=$this->getUser(); if (!$u instanceof User) return $this->reply(['error'=>'Authentification requise.'],401);
        try {$d=$r->toArray();} catch (\Exception) {return $this->reply(['error'=>'JSON invalide.'],400);}
        $old=$d['currentPassword']??null; $new=$d['newPassword']??null;
        if (!is_string($old)||!is_string($new)||strlen($old)>4096||strlen($new)<12||strlen($new)>72||$old===$new||!$hasher->isPasswordValid($u,$old)) return $this->reply(['error'=>'Mot de passe invalide.'],400);
        $u->setPassword($hasher->hashPassword($u,$new))->setMustChangePassword(false); $em->flush(); $tokens->setToken(null); $r->getSession()->invalidate(); return $this->reply(['changed'=>true,'authenticated'=>false]);
    }
}
