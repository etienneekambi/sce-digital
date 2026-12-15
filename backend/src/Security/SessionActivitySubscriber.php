<?php
namespace App\Security;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Csrf\{CsrfToken, CsrfTokenManagerInterface};
final class SessionActivitySubscriber implements EventSubscriberInterface {
    public function __construct(private Security $security, private TokenStorageInterface $tokens, private CsrfTokenManagerInterface $csrf, private Connection $db, private SessionLifetime $lifetime) {}
    public static function getSubscribedEvents(): array { return [KernelEvents::REQUEST=>['check',0]]; }
    public function check(RequestEvent $event): void {
        if (!$event->isMainRequest()) return;
        $r=$event->getRequest(); $path=$r->getPathInfo();
        if (!str_starts_with($path,'/api/') || $path==='/api/health' || $path==='/api/auth/login') return;
        $u=$this->security->getUser();
        if (!$u instanceof User) return;
        $s=$r->getSession(); $last=$s->get('sce_last_activity');
        $version=$s->get('sce_security_version');
        try {
            $current=$this->db->fetchAssociative('SELECT security_version, is_active, deleted_at FROM app_user WHERE id = ?', [$u->getId()]);
        } catch (DbalException) {
            $event->setResponse(new JsonResponse(['error'=>'Service temporairement indisponible.'],503,['Cache-Control'=>'no-store'])); return;
        }
        if (!$current || (int)$current['is_active'] !== 1 || $current['deleted_at'] !== null || !is_int($version) || $version < 1 || $version !== (int)$current['security_version'] || !$u->isActive() || $u->isDeleted() || $this->lifetime->remaining($s->get('sce_authenticated_at'),$last,$u->getSessionTimeout(),time()) === 0) {
            $this->tokens->setToken(null); $s->invalidate(); $event->setResponse(new JsonResponse(['error'=>'Session expirée.'],401,['Cache-Control'=>'no-store'])); return;
        }
        if (!$r->isMethodSafe() && !$this->csrf->isTokenValid(new CsrfToken('api',$r->headers->get('X-CSRF-Token','')))) { $event->setResponse(new JsonResponse(['error'=>'CSRF invalide.'],403)); return; }
        if ($u->getMustChangePassword() && !in_array($path,['/api/auth/me','/api/auth/session','/api/auth/activity','/api/auth/csrf','/api/auth/logout','/api/profile/password'],true)) { $event->setResponse(new JsonResponse(['error'=>'Changement de mot de passe requis.'],403)); return; }
        // Only the explicit activity endpoint renews the idle deadline.
    }
}
