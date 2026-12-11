import { useCallback, useState } from 'react'
import type { FormEvent } from 'react'
import { BrowserRouter, Routes, Route, Navigate } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, getProfile, login, logout, changePassword } from './api/auth'
import type { Profile } from './api/auth'
import Diagnostic from './Diagnostic'
import './auth.css'
import SessionWarning from './components/SessionWarning'
import { useSessionActivity } from './hooks/useSessionActivity'

const key = ['auth', 'profile'] as const
const message = (e: unknown) => e instanceof ApiError ? e.message : 'Connexion au serveur impossible. Réessayez.'
function Shell({children}: {children: React.ReactNode}) {
  return <main className="auth-shell"><aside className="auth-brand"><span className="auth-mark">SCE</span><h1>SCE DIGITAL</h1><p>Request Management System</p><div className="auth-line"/><p>SMART CONSULTING ENGINEERING</p><small>Application interne · Gestion des demandes</small></aside><section className="auth-panel">{children}</section></main>
}
function Password({label, value, onChange, autoComplete}: {label:string; value:string; onChange:(s:string)=>void; autoComplete:string}) {
  const [visible,setVisible] = useState(false)
  return <label className="auth-label">{label}<span className="auth-password"><input required type={visible?'text':'password'} value={value} onChange={e=>onChange(e.target.value)} autoComplete={autoComplete}/><button type="button" onClick={()=>setVisible(v=>!v)} aria-pressed={visible}>{visible?'Masquer':'Afficher'}</button></span></label>
}
function AuthForm({profile, onDone, onLogout}: {profile: Profile|null; onDone:()=>Promise<void>; onLogout:()=>Promise<void>}) {
  const [email,setEmail]=useState(''), [password,setPassword]=useState(''), [next,setNext]=useState(''), [confirm,setConfirm]=useState(''), [busy,setBusy]=useState(false), [error,setError]=useState('')
  const changing=!!profile
  async function submit(e:FormEvent) {
    e.preventDefault(); setError(''); setBusy(true)
    try {
      if(changing) {
        const bytes=new TextEncoder().encode(next).length
        if(bytes<12||bytes>72||next===password||next!==confirm) throw new ApiError(400,'Choisissez un nouveau mot de passe différent, de 12 à 72 octets, et confirmez-le.')
        await changePassword(password,next)
      } else await login(email,password)
      await onDone()
    } catch(e) { setError(message(e)); if(e instanceof ApiError && e.status===401 && changing) await onDone() }
    finally {setPassword('');setNext('');setConfirm('');setBusy(false)}
  }
  return <Shell><h2>{changing?'Changer votre mot de passe':'Connexion'}</h2><p>{changing?'Votre mot de passe temporaire doit être remplacé avant de continuer.':'Accédez à votre espace de travail sécurisé.'}</p><form onSubmit={submit}>
    {!changing&&<label className="auth-label">Adresse email<input required type="email" autoComplete="username" maxLength={180} value={email} onChange={e=>setEmail(e.target.value)}/></label>}
    <Password label={changing?'Mot de passe actuel':'Mot de passe'} value={password} onChange={setPassword} autoComplete="current-password"/>
    {changing&&<><Password label="Nouveau mot de passe" value={next} onChange={setNext} autoComplete="new-password"/><Password label="Confirmer le mot de passe" value={confirm} onChange={setConfirm} autoComplete="new-password"/></>}
    {error&&<p className="auth-error" role="alert">{error}</p>}
    <button className="auth-primary" disabled={busy}>{busy?'Veuillez patienter…':changing?'Modifier le mot de passe':'Se connecter'}</button>
    {changing&&<button type="button" className="auth-secondary" disabled={busy} onClick={async()=>{setBusy(true);try{await onLogout()}catch(e){setError(message(e))}finally{setBusy(false)}}}>Se déconnecter</button>}
  </form><footer>Accès réservé au personnel autorisé.</footer></Shell>
}
function Workspace({profile,onLogout}: {profile:Profile;onLogout:()=>Promise<void>}) {
  const [error,setError]=useState(''),[busy,setBusy]=useState(false)
  return <Shell><h2>Bienvenue, {profile.firstName}</h2><p>{profile.firstName} {profile.lastName} · {profile.jobTitle}</p><p>{profile.email}</p><p>Rôles : {profile.roles.join(', ')}</p><p>Session : {profile.sessionTimeout} minutes d’inactivité.</p><p>Votre espace de travail est en cours de construction.</p>{error&&<p role="alert" className="auth-error">{error}</p>}<button className="auth-primary" disabled={busy} onClick={async()=>{setBusy(true);try{await onLogout()}catch(e){setError(message(e))}finally{setBusy(false)}}}>Se déconnecter</button></Shell>
}
function App() {
  const client=useQueryClient()
  const query=useQuery({queryKey:key,queryFn:async()=>{try{return await getProfile()}catch(e){if(e instanceof ApiError&&e.status===401)return null;throw e}},retry:false,staleTime:0,refetchOnWindowFocus:false,refetchOnReconnect:false})
  const profile=query.data??null
  const {refetch}=query
  const refresh=useCallback(async()=>{await refetch()},[refetch])
  const signOut=useCallback(async()=>{try{await logout()}catch(e){if(!(e instanceof ApiError&&e.status===401))throw e}client.setQueryData(key,null)},[client])
  const expire=useCallback(()=>{client.setQueryData(key,null)},[client])
  const session=useSessionActivity(profile?.id ?? null, expire)
  const target=!profile?'/login':profile.mustChangePassword?'/change-password':'/workspace'
  return <BrowserRouter><SessionWarning session={session} onLogout={signOut}/><Routes>{import.meta.env.DEV&&<Route path="/diagnostic" element={<Diagnostic/>}/>}<Route path="*" element={query.isPending?<Shell><p role="status">Vérification de la session…</p></Shell>:query.isError?<Shell><p role="alert">Impossible de vérifier la session.</p><button className="auth-primary" onClick={()=>void refresh()}>Réessayer</button></Shell>:<Routes><Route path="/login" element={profile?<Navigate to={target} replace/>:<AuthForm key="login" profile={null} onDone={refresh} onLogout={signOut}/>}/><Route path="/change-password" element={profile?.mustChangePassword?<AuthForm key="change" profile={profile} onDone={refresh} onLogout={signOut}/>:<Navigate to={target} replace/>}/><Route path="/workspace" element={profile&&!profile.mustChangePassword?<Workspace profile={profile} onLogout={signOut}/>:<Navigate to={target} replace/>}/><Route path="*" element={<Navigate to={target} replace/>}/></Routes>}/></Routes></BrowserRouter>
}
export default App
