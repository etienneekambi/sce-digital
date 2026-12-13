import { useEffect } from 'react'
import type { ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ApiError, getPermissions } from '../api/auth'
import { PermissionsContext, permissionsKey } from './PermissionsContext'
import type { Permission } from './types'
import type { PermissionState } from './PermissionsContext'
export function PermissionsProvider({userId, onExpire, onForbidden, children}: {userId:number; onExpire:()=>void; onForbidden:()=>Promise<void>; children:ReactNode}) {
  const query = useQuery({queryKey:[...permissionsKey,userId], queryFn:({signal})=>getPermissions(signal), staleTime:0, gcTime:0, retry:false, refetchInterval:30000, refetchIntervalInBackground:false, refetchOnWindowFocus:'always', refetchOnReconnect:false, networkMode:'always'})
  const {error, errorUpdatedAt, refetch} = query
  useEffect(()=>{
    if (error instanceof ApiError && error.status===401) onExpire()
    else if (error instanceof ApiError && error.status===403) void onForbidden()
  },[error,errorUpdatedAt,onExpire,onForbidden])
  useEffect(()=>{
    const online=()=>{void refetch({cancelRefetch:false})}
    window.addEventListener('online',online)
    return ()=>window.removeEventListener('online',online)
  },[refetch])
  const status: PermissionState['status'] = query.isError ? 'error' : query.isPending ? 'loading' : 'ready'
  const can=(p:Permission)=>status==='ready' && (query.data?.includes(p) ?? false)
  return <PermissionsContext.Provider value={{status,can,canAny:ps=>ps.some(can),canAll:ps=>ps.length>0&&ps.every(can),retry:()=>{void refetch({cancelRefetch:false})}}}>{children}</PermissionsContext.Provider>
}
