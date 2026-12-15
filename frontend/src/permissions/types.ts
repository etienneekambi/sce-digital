export const permissionCodes = ['dashboard.view','dashboard.kpi','dashboard.timeline','request.create','request.view.own','request.view.department','request.view.all','request.approve.department','request.approve.direction','request.override','instruction.view','instruction.execute','accounting.assign','archive.view','archive.configure','user.manage','profile.manage','permission.manage','referential.manage'] as const
export type Permission = typeof permissionCodes[number]
export function parsePermissions(value: unknown): Permission[] {
  if (typeof value !== 'object' || value === null || !('permissions' in value) || !Array.isArray(value.permissions) || !value.permissions.every((p: unknown) => typeof p === 'string')) throw new Error('Réponse des autorisations invalide.')
  const codes: unknown[] = value.permissions
  return permissionCodes.filter(p => codes.includes(p))
}
