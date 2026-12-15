<?php
namespace App\Security;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{Request, Response, JsonResponse};
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\{UserBadge, CsrfTokenBadge};
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\{AuthenticationException, CustomUserMessageAuthenticationException, TooManyLoginAttemptsAuthenticationException};
final class ApiAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface {
    public function __construct(private EntityManagerInterface $em) {}
    public function supports(Request $request): ?bool { return $request->isMethod('POST') && $request->getPathInfo() === '/api/auth/login'; }
    public function authenticate(Request $request): Passport {
        try { $data = $request->toArray(); } catch (\Exception) { throw new CustomUserMessageAuthenticationException('Invalid request'); }
        $email = $data['email'] ?? null; $password = $data['password'] ?? null;
        if (!is_string($email) || !is_string($password) || strlen($email)>180 || strlen($password)>4096 || trim($email)==='' || $password==='') { throw new CustomUserMessageAuthenticationException('Invalid credentials'); }
        return new Passport(new UserBadge(mb_strtolower(trim($email))), new PasswordCredentials($password), [new CsrfTokenBadge('api', $request->headers->get('X-CSRF-Token',''))]);
    }
    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response {
        $user = $token->getUser();
        if ($user instanceof User) { $user->setLastLoginAt(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))); $this->em->flush(); }
        $now = time();
        $request->getSession()->set('sce_last_activity', $now);
        $request->getSession()->set('sce_authenticated_at', $now);
        $request->getSession()->set('sce_security_version', $user instanceof User ? $user->getSecurityVersion() : null);
        return new JsonResponse(['authenticated'=>true], 200, ['Cache-Control'=>'no-store']);
    }
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response {
        return new JsonResponse(['error'=>'Connexion refusée.'], $exception instanceof TooManyLoginAttemptsAuthenticationException ? 429 : 401, ['Cache-Control'=>'no-store']);
    }
    public function start(Request $request, ?AuthenticationException $authException = null): Response { return new JsonResponse(['error'=>'Authentification requise.'],401,['Cache-Control'=>'no-store']); }
}
