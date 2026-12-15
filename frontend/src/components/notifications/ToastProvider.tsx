import { useCallback, useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import { CheckCircle, CircleX, AlertTriangle, Info, X } from 'lucide-react'
import { ToastContext } from './ToastContext'
import type { ToastKind } from './ToastContext'
import './toast.css'
const config={success:{title:'Succès',duration:4000,Icon:CheckCircle},error:{title:'Opération impossible',duration:8000,Icon:CircleX},warning:{title:'Attention',duration:6000,Icon:AlertTriangle},info:{title:'Information',duration:3000,Icon:Info}}
type Entry={id:number;kind:ToastKind;message:string}
export function ToastProvider({children}:{children:ReactNode}){
 const [entries,setEntries]=useState<Entry[]>([]);const seq=useRef(0);const timers=useRef(new Map<number,ReturnType<typeof setTimeout>>())
 const dismiss=useCallback((id:number)=>{clearTimeout(timers.current.get(id));timers.current.delete(id);setEntries(v=>v.filter(e=>e.id!==id))},[])
 const notify=useCallback((kind:ToastKind,message:string)=>{const id=++seq.current;setEntries(v=>[...v,{id,kind,message}]);timers.current.set(id,setTimeout(()=>dismiss(id),config[kind].duration))},[dismiss])
 useEffect(()=>{const pending=timers.current;return()=>{pending.forEach(t=>clearTimeout(t));pending.clear()}},[])
 return <ToastContext.Provider value={notify}>{children}<div className="sce-toasts" aria-label="Notifications">{entries.map(e=>{const {Icon,title,duration}=config[e.kind];return <div key={e.id} className={'sce-toast sce-toast-'+e.kind}><div className="sce-toast-content" role={e.kind==='error'?'alert':'status'}><Icon size={24}/><div><strong>{title}</strong><p>{e.message}</p></div></div><button type="button" aria-label="Fermer la notification" onClick={()=>dismiss(e.id)}><X size={18}/></button><div aria-hidden="true" className="sce-toast-progress" style={{animationDuration:duration+'ms'}}/></div>})}</div></ToastContext.Provider>
}
