import { useCallback, useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import { AlertTriangle, ShieldCheck, Trash2, Info, X, LoaderCircle } from 'lucide-react'
import { ConfirmContext } from './ConfirmContext'
import type { ConfirmOptions } from './ConfirmContext'
import './confirm.css'
type Pending={options:ConfirmOptions;action:()=>Promise<unknown>;resolve:()=>void;trigger:HTMLElement|null}
const icons={success:ShieldCheck,warning:AlertTriangle,danger:Trash2,info:Info}
export function ConfirmProvider({children}:{children:ReactNode}){
 const [pending,setPending]=useState<Pending|null>(null),[busy,setBusy]=useState(false)
 const current=useRef<Pending|null>(null),running=useRef(false),dialog=useRef<HTMLDialogElement>(null),cancel=useRef<HTMLButtonElement>(null)
 const confirm=useCallback((options:ConfirmOptions,action:()=>Promise<unknown>)=>new Promise<void>(resolve=>{if(current.current){resolve();return}const p={options,action,resolve,trigger:document.activeElement instanceof HTMLElement?document.activeElement:null};current.current=p;setPending(p)}),[])
 const finish=useCallback(()=>{const p=current.current;if(!p)return;current.current=null;running.current=false;dialog.current?.close();setPending(null);setBusy(false);p.resolve();if(p.trigger?.isConnected)p.trigger.focus()},[])
 useEffect(()=>{if(pending){dialog.current?.showModal();cancel.current?.focus()}},[pending])
 useEffect(()=>()=>{current.current?.resolve();current.current=null},[])
 async function execute(){const p=current.current;if(!p||running.current)return;running.current=true;setBusy(true);try{await p.action()}finally{finish()}}
 const tone=pending?.options.tone??'info',Icon=icons[tone]
 return <ConfirmContext.Provider value={confirm}>{children}<dialog ref={dialog} className={'sce-confirm sce-confirm-'+tone} aria-labelledby="sce-confirm-title" aria-describedby="sce-confirm-description" onCancel={e=>{e.preventDefault();if(!running.current)finish()}}>{pending&&<div className="sce-confirm-body"><div className="sce-confirm-top"><span className="sce-confirm-icon"><Icon size={27}/></span><button type="button" className="sce-confirm-close" aria-label="Fermer" disabled={busy} onClick={finish}><X size={21}/></button></div><h2 id="sce-confirm-title">{pending.options.title}</h2><p id="sce-confirm-description">{pending.options.description}</p>{pending.options.target&&<div className="sce-confirm-target">{pending.options.target}</div>}<div className="sce-confirm-actions"><button ref={cancel} type="button" disabled={busy} onClick={finish}>Annuler</button><button type="button" className="sce-confirm-primary" disabled={busy} onClick={()=>void execute()}>{busy?<><LoaderCircle className="sce-confirm-spin" size={18}/> Traitement…</>:pending.options.label}</button></div></div>}</dialog></ConfirmContext.Provider>
}
