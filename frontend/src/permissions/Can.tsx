import type { ReactNode } from 'react'
import type { Permission } from './types'
import { usePermissions } from './usePermissions'
export function Can({permission,children}:{permission:Permission;children:ReactNode}) {
  return usePermissions().can(permission) ? <>{children}</> : null
}
