<?php
declare(strict_types=1);
namespace App\Controller\Api;

use App\Entity\User;
use App\Security\Permission\PermissionAdministrationError;
use App\Security\Permission\RolePermissionAdministration;
use App\Security\Permission\UserPermissionAdministration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse, Request};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/permissions')]
final class PermissionAdministrationController extends AbstractController
{
    private function reply(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store']);
    }

    private function authorized(callable $operation): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User || $user->getId() === null) return $this->reply(['error' => 'Authentification requise.'], 401);
        if (!$this->isGranted('PERMISSION_permission.manage')) return $this->reply(['error' => 'Permission insuffisante.'], 403);
        try { return $this->reply($operation($user->getId())); }
        catch (PermissionAdministrationError $e) { return $this->reply(['error' => $e->getMessage()], $e->status); }
    }

    #[Route('/catalog', methods: ['GET'])]
    public function catalog(RolePermissionAdministration $service): JsonResponse
    {
        return $this->authorized(fn(int $actorId) => ['permissions' => $service->catalog($actorId)]);
    }

    #[Route('/roles', methods: ['GET'])]
    public function roles(RolePermissionAdministration $service): JsonResponse
    {
        return $this->authorized(fn(int $actorId) => ['roles' => $service->roles($actorId)]);
    }

    #[Route('/roles/{role}', methods: ['PUT'])]
    public function replace(string $role, Request $request, RolePermissionAdministration $service): JsonResponse
    {
        return $this->authorized(function (int $actorId) use ($role, $request, $service) {
            $data=AdminJson::body($request,['permissions','version'],['permissions','version']);
            if (!is_array($data['permissions']) || !is_string($data['version'])) throw new PermissionAdministrationError(400,'Requête invalide.');
            return $service->replace($actorId, $role, $data['permissions'], $data['version']);
        });
    }
    #[Route('/users', methods: ['GET'])]
    public function users(UserPermissionAdministration $service): JsonResponse
    {
        return $this->authorized(fn(int $actorId) => ['users' => $service->users($actorId)]);
    }

    #[Route('/users/{id}', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function userDetail(int $id, UserPermissionAdministration $service): JsonResponse
    {
        return $this->authorized(fn(int $actorId) => $service->detail($actorId, $id));
    }

    #[Route('/users/{id}', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['PUT'])]
    public function replaceUser(int $id, Request $request, UserPermissionAdministration $service): JsonResponse
    {
        return $this->authorized(function (int $actorId) use ($id, $request, $service) {
            $data=AdminJson::body($request,['exceptions','version'],['exceptions','version']);
            if (!is_array($data['exceptions']) || !is_string($data['version'])) throw new PermissionAdministrationError(400,'Requête invalide.');
            $exceptions = [];
            foreach ($data['exceptions'] as $item) {
                if (!$item instanceof \stdClass) throw new PermissionAdministrationError(400, 'Exception invalide.');
                $exceptions[] = get_object_vars($item);
            }
            return $service->replace($actorId, $id, $exceptions, $data['version']);
        });
    }
    #[Route('/roles/{role}/restore', methods: ['POST'])]
    public function restoreRole(string $role, Request $request, RolePermissionAdministration $service): JsonResponse
    {
        return $this->authorized(function(int $actorId) use ($role,$request,$service) {
            $data = AdminJson::body($request,['version'],['version']);
            if (!is_string($data['version'])) throw new PermissionAdministrationError(400,'Requête invalide.');
            return $service->replace($actorId,$role,\App\Security\Permission\DefaultRolePermissions::forRole($role),$data['version'],true);
        });
    }
    #[Route('/users/{id}/restore', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function restoreUser(int $id, Request $request, UserPermissionAdministration $service): JsonResponse
    {
        return $this->authorized(function(int $actorId) use ($id,$request,$service) {
            $data = AdminJson::body($request,['version'],['version']);
            if (!is_string($data['version'])) throw new PermissionAdministrationError(400,'Requête invalide.');
            return $service->replace($actorId,$id,[],$data['version'],true);
        });
    }
}
