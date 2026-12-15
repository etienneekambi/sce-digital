import { ApiError } from '../api/auth'
export async function admin<T>(path:string, method='GET', body?:object):Promise<T>{
 const headers:Record<string,string>={Accept:'application/json'}
 const options={credentials:'same-origin' as const,cache:'no-store' as const}
 if(method!=='GET'){
  const r=await fetch('/api/auth/csrf',{...options,signal:AbortSignal.timeout(15000)})
  if(!r.ok) throw new ApiError(r.status,'Impossible de sécuriser la requête.')
  const {token}=await r.json(); if(typeof token!=='string') throw new Error('Jeton CSRF invalide.')
  headers['X-CSRF-Token']=token;headers['Content-Type']='application/json'
 }
 const r=await fetch('/api/admin'+path,{...options,method,headers,body:body===undefined?undefined:JSON.stringify(body),signal:AbortSignal.timeout(15000)})
 if(!r.ok){const data=await r.json().catch(()=>null);throw new ApiError(r.status,typeof data?.error==='string'&&r.status<500?data.error:'Service indisponible ou session expirée.')}
 return await r.json() as T
}
export interface Person {id:number;firstName:string;lastName:string;email:string;jobTitle:string;roles:string[];active:boolean;mustChangePassword:boolean;deletedAt?:string|null;phonePrimary?:string;phoneSecondary?:string|null;departmentId?:number|null;sessionTimeout?:number}
export interface Catalog {code:string;label:string;category:string}
export interface RoleState {permissions:string[];version:string}
export type Effect='ALLOW'|'DENY'|null
export interface Individual {userId:number;version:string;permissions:{code:string;inherited:boolean;exception:Effect;effective:boolean;editable:boolean}[]}
export interface Audit {id:number;actorId:number;target:string;action:string;beforeState:unknown;afterState:unknown;createdAt:string}
