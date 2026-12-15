<?php
declare(strict_types=1);
namespace App\Security\Permission;
final class DefaultRolePermissions {
 public static function forRole(string $role): array {
  return match ($role) {
   'ROLE_ADMIN' => ['dashboard.view', 'archive.configure', 'user.manage', 'permission.manage', 'profile.manage', 'referential.manage'],
   'ROLE_DG' => ['dashboard.view', 'dashboard.kpi', 'request.view.department', 'request.view.all', 'request.approve.direction', 'request.override', 'archive.view', 'profile.manage'],
   'ROLE_DO' => ['dashboard.view', 'dashboard.kpi', 'request.view.department', 'request.view.all', 'request.approve.direction', 'archive.view', 'profile.manage'],
   'ROLE_DEPARTMENT_HEAD' => ['dashboard.view', 'request.create', 'request.view.own', 'request.view.department', 'request.approve.department', 'archive.view', 'profile.manage'],
   'ROLE_ASSISTANT' => ['dashboard.view', 'dashboard.timeline', 'request.create', 'request.view.own', 'request.view.all', 'instruction.view', 'instruction.execute', 'archive.view', 'profile.manage'],
   'ROLE_ACCOUNTANT' => ['dashboard.view', 'request.create', 'request.view.own', 'accounting.assign', 'archive.view', 'profile.manage'],
   'ROLE_EMPLOYEE' => ['dashboard.view', 'request.create', 'request.view.own', 'archive.view', 'profile.manage'],
   default => throw new PermissionAdministrationError(404, 'Rôle inconnu.'),
  };
 }
}
