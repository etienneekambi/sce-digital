import type { ReactNode } from 'react'
import type { Permission } from './types'
import { usePermissions } from './usePermissions'
export function RequirePermission({anyOf,children}:{anyOf:readonly Permission[];children:ReactNode}) {
  const {status,canAny,retry}=usePermissions()
  if(status==='loading') return <section className="ws-card" role="status">Vérification des autorisations…</section>
  if(status==='error') return <section className="ws-card"><p role="alert">Autorisations indisponibles. Accès suspendu.</p><button type="button" className="auth-primary" onClick={retry}>Réessayer</button></section>
  if(!canAny(anyOf)) return <section className="ws-card" role="alert"><h1>Accès refusé</h1><p>Vous ne disposez pas des autorisations nécessaires.</p></section>
  return <>{children}</>
}
