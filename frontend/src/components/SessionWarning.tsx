import { useEffect, useRef, useState } from 'react'
import type { useSessionActivity } from '../hooks/useSessionActivity'
export default function SessionWarning({session,onLogout}: {session:ReturnType<typeof useSessionActivity>;onLogout:()=>Promise<void>}) {
  const dialog = useRef<HTMLDialogElement>(null)
  const [logoutError,setLogoutError] = useState('')
  const [leaving,setLeaving] = useState(false)
  const open = session.remaining !== null && session.remaining <= 60
  useEffect(() => {
    const el=dialog.current
    if (open && el && !el.open) el.showModal()
    if (!open && el?.open) el.close()
  },[open])
  return <><dialog ref={dialog} className="session-warning" aria-labelledby="session-title" onCancel={e=>e.preventDefault()}>
    <h2 id="session-title">Votre session va expirer</h2>
    <p>Pour votre sécurité, votre session expire après une période d’inactivité.</p>
    <p className="session-countdown" role="timer">{Math.floor((session.remaining??0)/60).toString().padStart(2,'0')}:{((session.remaining??0)%60).toString().padStart(2,'0')}</p>
    {session.error && <p role="alert">{session.error}</p>}{logoutError && <p role="alert">{logoutError}</p>}
    <button className="auth-primary" disabled={session.busy||leaving||session.remaining===0} onClick={session.renew}>Rester connecté</button>
    <button className="auth-secondary" disabled={leaving} onClick={async()=>{setLeaving(true);setLogoutError('');try{await onLogout()}catch{setLogoutError('Déconnexion impossible. Réessayez.')}finally{setLeaving(false)}}}>Se déconnecter</button>
  </dialog>{!open && session.error && <p className="session-network" role="status">{session.error}</p>}</>
}
