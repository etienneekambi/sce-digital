import { useContext } from 'react'
import { PermissionsContext } from './PermissionsContext'
export function usePermissions() {
  const context = useContext(PermissionsContext)
  if (!context) throw new Error('PermissionsProvider manquant')
  return context
}
