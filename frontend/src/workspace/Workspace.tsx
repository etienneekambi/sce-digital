import { lazy, Suspense, useState, useEffect, useRef } from 'react'
import { NavLink, Route, Routes } from 'react-router-dom'
import { Bell, Menu, X, LogOut, Clock, ClipboardList, CircleCheck, Timer, Info, ChevronDown, UserRound } from 'lucide-react'
import type { Profile } from '../api/auth'
import { roleLabels, visibleNavigation, navigation } from './navigation'
import './workspace.css'
import { usePermissions } from '../permissions/usePermissions'
import { RequirePermission } from '../permissions/RequirePermission'
import { Can } from '../permissions/Can'

const AbsencePage = lazy(() => import('../absence/AbsencePage'))
const TeamDashboard = lazy(() => import('./TeamDashboard'))
const NeedsPage = lazy(() => import('../needs/NeedsPage'))
const AdminPage = lazy(() => import('../admin/AdminPage'))
const ReferentialPage = lazy(() => import('../admin/ReferentialPage'))

function ModuleLoading() {
 return <section className="ws-card ws-empty" role="status" aria-live="polite"><p>Chargement du module…</p></section>
}

function Dashboard({profile}:{profile:Profile}) {
 const {can}=usePermissions()
 const assistant=can('dashboard.timeline')
 if (!assistant && !profile.roles.some(r=>['ROLE_DG','ROLE_DO','ROLE_ADMIN','ROLE_ASSISTANT'].includes(r)) && can('request.view.own')) return <Suspense fallback={<ModuleLoading/>}><TeamDashboard profile={profile}/></Suspense>
 return <><div className="ws-heading"><h1>Tableau de bord</h1><p>Bienvenue, {profile.firstName}. Retrouvez votre espace de travail.</p></div>
 {<Can permission="dashboard.kpi"><div className="ws-kpis">{[{label:'Demandes en attente',Icon:ClipboardList},{label:'Taux de traitement',Icon:CircleCheck},{label:'Délai moyen de décision',Icon:Timer}].map(({label,Icon})=><section className="ws-card" key={label}><Icon size={22}/><h2>{label}</h2><strong>—</strong><small>Données non disponibles</small></section>)}</div></Can>}
 <section className="ws-card ws-empty"><h2>{assistant?'Chronogramme des validations':'Demandes récentes'}</h2><Info size={28}/><p>Le module de gestion des demandes sera connecté lors d’un prochain lot.</p></section></>
}
function ProfilePage({profile}:{profile:Profile}) {
 return <><div className="ws-heading"><h1>Mon profil</h1><p>Informations de votre compte.</p></div><section className="ws-card"><dl className="ws-details">{[['Nom',`${profile.firstName} ${profile.lastName}`],['Fonction',profile.jobTitle],['Email',profile.email],['Rôles',profile.roles.filter(r=>r!=='ROLE_USER').map(r=>roleLabels[r]??r).join(', ')],['Délai d’inactivité',`${profile.sessionTimeout} minutes`]].map(([label,value])=><div key={label}><dt>{label}</dt><dd>{value||'Non renseigné'}</dd></div>)}</dl></section></>
}
function PendingPage({label}:{label:string}) {return <><div className="ws-heading"><h1>{label}</h1></div><section className="ws-card ws-empty"><Info size={28}/><h2>Module en préparation</h2><p>Les fonctionnalités métier seront intégrées dans les prochains lots.</p></section></>}
export default function Workspace({profile,onLogout}:{profile:Profile;onLogout:()=>Promise<void>}) {
 const [mobile,setMobile]=useState(false),[notifications,setNotifications]=useState(false),[busy,setBusy]=useState(false),[error,setError]=useState('')
 const [profileOpen,setProfileOpen]=useState(false)
 const profileMenu=useRef<HTMLDivElement>(null)
 const profileTrigger=useRef<HTMLButtonElement>(null)
 useEffect(()=>{
  if(!profileOpen)return
  function outside(event:PointerEvent){if(event.target instanceof Node && !profileMenu.current?.contains(event.target))setProfileOpen(false)}
  function escape(event:KeyboardEvent){if(event.key==='Escape'){setProfileOpen(false);profileTrigger.current?.focus()}}
  document.addEventListener('pointerdown',outside)
  document.addEventListener('keydown',escape)
  return ()=>{document.removeEventListener('pointerdown',outside);document.removeEventListener('keydown',escape)}
 },[profileOpen])
 const {can,canAny}=usePermissions()
 const items=visibleNavigation(canAny)
 const initials=(profile.firstName.charAt(0)+profile.lastName.charAt(0)).toUpperCase()
 const role=profile.roles.filter(r=>r!=='ROLE_USER').map(r=>roleLabels[r]??r).join(' · ')
 async function signOut(){if(busy)return;setBusy(true);setError('');try{await onLogout()}catch{setError('Déconnexion impossible. Réessayez.')}finally{setBusy(false)}}
 return <div className="ws-shell" onKeyDown={e=>{if(e.key==='Escape'){setMobile(false);setNotifications(false)}}}>
 <button type="button" className={`ws-overlay ${mobile?'is-open':''}`} aria-label="Fermer le menu" onClick={()=>setMobile(false)}/>
 <aside id="ws-sidebar" className={`ws-sidebar ${mobile?'is-open':''}`}><button className="ws-mobile-close" type="button" aria-label="Fermer le menu" onClick={()=>setMobile(false)}><X size={22}/></button><nav aria-label="Navigation métier">{items.map(({path,label,icon:Icon})=><NavLink key={path} end to={`/workspace${path?'/'+path:''}`} onClick={()=>{setMobile(false);setNotifications(false)}}><Icon size={24}/><span>{label}</span></NavLink>)}</nav><div className="ws-sidebar-footer"><div className="ws-sidebar-signature"><strong>SCE DIGITAL</strong><span>Request Management System</span></div></div></aside>
 <div className="ws-body"><header className="ws-header"><button type="button" className="ws-menu" aria-label="Ouvrir le menu" aria-expanded={mobile} aria-controls="ws-sidebar" onClick={()=>setMobile(v=>!v)}><Menu size={24}/></button><NavLink className="ws-header-logo" to={can('dashboard.view')?'/workspace':items.length?`/workspace${items[0].path?'/'+items[0].path:''}`:'/workspace'} aria-label="SCE — Accueil" onClick={()=>{setMobile(false);setNotifications(false)}}><img src={`${import.meta.env.BASE_URL}branding/logo-sce.webp`} alt="Smart Consulting Engineering" width={837} height={315}/></NavLink><div className="ws-header-title"><strong>SCE DIGITAL</strong><small>Request Management System</small></div><div className="ws-header-actions"><div className="ws-notification"><button type="button" className="ws-icon" aria-label="Notifications" aria-expanded={notifications} onClick={()=>{setProfileOpen(false);setNotifications(v=>!v)}}><Bell size={22}/></button>{notifications&&<section className="ws-popover"><h2>Notifications</h2><p>Service de notifications non encore connecté.</p></section>}</div><div className="ws-profile-menu" ref={profileMenu}><button ref={profileTrigger} type="button" className="ws-profile" aria-label="Menu du compte" aria-expanded={profileOpen} aria-controls="ws-account-actions" onClick={()=>{setNotifications(false);setProfileOpen(v=>!v)}}><span className="ws-avatar">{initials}</span><span className="ws-profile-text"><strong>{profile.firstName} {profile.lastName}</strong><small>{profile.jobTitle||role}</small></span><ChevronDown className="ws-profile-chevron" size={18}/></button><div id="ws-account-actions" className="ws-account-actions" hidden={!profileOpen}>{can('profile.manage')?<NavLink to="/workspace/profil" onClick={()=>setProfileOpen(false)}><UserRound size={19}/> Mon profil</NavLink>:<button type="button" disabled><UserRound size={19}/> Mon profil</button>}<button type="button" className="ws-account-logout" disabled={busy} onClick={()=>{setProfileOpen(false);void signOut()}}><LogOut size={19}/> {busy?'Déconnexion…':'Se déconnecter'}</button></div></div></div></header>
 <main className="ws-main">{error&&<p role="alert" className="ws-error">{error}</p>}<Routes><Route index element={<RequirePermission anyOf={['dashboard.view']}><Dashboard profile={profile}/></RequirePermission>}/>{navigation.filter(i=>i.path).map(i=><Route key={i.path} path={i.path} element={<RequirePermission anyOf={i.anyOf}>{i.path==='profil'?<ProfilePage profile={profile}/>:i.path==='utilisateurs'?<Suspense fallback={<ModuleLoading/>}><AdminPage currentId={profile.id}/></Suspense>:i.path==='besoins'?<Suspense fallback={<ModuleLoading/>}><NeedsPage currentId={profile.id}/></Suspense>:i.path==='permissions'?<Suspense fallback={<ModuleLoading/>}><AbsencePage profile={profile}/></Suspense>:i.path==='referentiels'?<Suspense fallback={<ModuleLoading/>}><ReferentialPage/></Suspense>:<PendingPage label={i.label}/>}</RequirePermission>}/>)}<Route path="*" element={<section className="ws-card"><h1>Page introuvable</h1></section>}/></Routes></main><footer className="ws-footer"><Clock size={15}/> Session : {profile.sessionTimeout} minutes d’inactivité <span>· SCE DIGITAL</span></footer></div></div>
}
