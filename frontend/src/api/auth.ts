import { parsePermissions } from '../permissions/types'
export interface Profile {
  id: number; email: string; firstName: string; lastName: string; jobTitle: string;
  roles: string[]; sessionTimeout: number; mustChangePassword: boolean;
}
export class ApiError extends Error {
  status: number
  constructor(status: number, message: string) { super(message); this.status = status }
}
async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const response = await fetch(`/api${path}`, { ...init, credentials: 'same-origin', cache: 'no-store', signal: init?.signal ? AbortSignal.any([init.signal, AbortSignal.timeout(15000)]) : AbortSignal.timeout(15000), headers: { Accept: 'application/json', ...init?.headers } })
  if (!response.ok) throw new ApiError(response.status, response.status === 429 ? 'Trop de tentatives. Réessayez plus tard.' : response.status === 401 ? 'Identifiants incorrects ou session expirée.' : response.status === 403 ? 'Action non autorisée.' : response.status === 400 ? 'Données ou mot de passe invalides.' : 'Service temporairement indisponible.')
  return await response.json() as T
}
async function post<T>(path: string, body: object = {}) {
  const { token } = await request<{token: string}>('/auth/csrf')
  return request<T>(path, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-Token': token}, body: JSON.stringify(body)})
}
export const getProfile = () => request<Profile>('/auth/me')
export const login = (email: string, password: string) => post<{authenticated: boolean}>('/auth/login', {email, password})
export const logout = () => post<{authenticated: boolean}>('/auth/logout')
export const changePassword = (currentPassword: string, newPassword: string) => post<{changed: boolean}>('/profile/password', {currentPassword, newPassword})

export interface SessionStatus { remainingSeconds: number }
export const getSession = () => request<SessionStatus>('/auth/session')
export const reportActivity = () => post<SessionStatus>('/auth/activity')

export const getPermissions = async (signal: AbortSignal) => parsePermissions(await request<unknown>('/auth/permissions', {signal}))
