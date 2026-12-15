<?php
namespace App\Controller\Api;
use App\Entity\User;
use App\Security\SessionLifetime;
use App\Security\Permission\PermissionAccess;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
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
    public function session(Request $r, SessionLifetime $lifetime): JsonResponse {
        $u = $this->getUser();
        if (!$u instanceof User) return $this->reply(['error'=>'Authentification requise.'],401);
        $now = time();
        return $this->reply(['remainingSeconds'=>$lifetime->remaining($r->getSession()->get('sce_authenticated_at'),$r->getSession()->get('sce_last_activity'),$u->getSessionTimeout(),$now)]);
    }
    #[Route('/api/auth/activity', methods: ['POST'])]
    public function activity(Request $r, SessionLifetime $lifetime): JsonResponse {
        $u = $this->getUser();
        if (!$u instanceof User) return $this->reply(['error'=>'Authentification requise.'],401);
        $r->getSession()->set('sce_last_activity',time());
        return $this->session($r,$lifetime);
    }
    #[Route('/api/auth/logout',methods:['POST'])]
    public function logout(Request $r,TokenStorageInterface $tokens): JsonResponse { $tokens->setToken(null); $r->getSession()->invalidate(); return $this->reply(['authenticated'=>false]); }
    #[Route('/api/profile/password',methods:['POST'])]
    public function password(Request $r, UserPasswordHasherInterface $hasher, Connection $db,TokenStorageInterface $tokens): JsonResponse {
        $u=$this->getUser(); if (!$u instanceof User) return $this->reply(['error'=>'Authentification requise.'],401);
        try {$d=$r->toArray();} catch (\Exception) {return $this->reply(['error'=>'JSON invalide.'],400);}
        $old=$d['currentPassword']??null; $new=$d['newPassword']??null;
        if (!is_string($old)||!is_string($new)||strlen($old)>4096||strlen($new)<12||strlen($new)>72||$old===$new||!$hasher->isPasswordValid($u,$old)) return $this->reply(['error'=>'Mot de passe invalide.'],400);
        $version=$r->getSession()->get('sce_security_version');
        if (!is_int($version) || $version < 1 || $version >= 2147483647 || $version !== $u->getSecurityVersion()) {
            $tokens->setToken(null); $r->getSession()->invalidate(); return $this->reply(['error'=>'Session expirée.'],401);
        }
        $hash=$hasher->hashPassword($u,$new);
        try {
            $changed=$db->executeStatement('UPDATE app_user SET password = ?, must_change_password = 0, security_version = security_version + 1, updated_at = ? WHERE id = ? AND security_version = ? AND BINARY password = BINARY ? AND is_active = 1 AND deleted_at IS NULL', [$hash, gmdate('Y-m-d H:i:s'), $u->getId(), $version, $u->getPassword()]);
        } catch (DbalException) {
            return $this->reply(['error'=>'Service temporairement indisponible.'],503);
        }
        $tokens->setToken(null); $r->getSession()->invalidate();
        if ($changed !== 1) return $this->reply(['error'=>'Session expirée.'],401);
        return $this->reply(['changed'=>true,'authenticated'=>false]);
    }
}
