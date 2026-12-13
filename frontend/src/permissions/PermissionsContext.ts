import { createContext } from 'react'
import type { Permission } from './types'
export interface PermissionState {
  status: 'loading' | 'ready' | 'error'
  can: (permission: Permission) => boolean
  canAny: (permissions: readonly Permission[]) => boolean
  canAll: (permissions: readonly Permission[]) => boolean
  retry: () => void
}
export const PermissionsContext = createContext<PermissionState | null>(null)
export const permissionsKey = ['auth', 'permissions'] as const
