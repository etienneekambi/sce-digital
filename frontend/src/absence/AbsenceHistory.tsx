import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ArrowLeft, ChevronLeft, ChevronRight, RefreshCw, Search, Paperclip, Workflow, ArrowDown, Users, UserRound, CalendarDays, Clock, MessageSquare, History } from 'lucide-react'
import { usePermissions } from '../permissions/usePermissions'
import './absenceHistory.css'
import AttachmentPreview from './AttachmentPreview'
const statuses:Record<string,string>={submitted:'Soumise',in_review:'En cours',complement_required:'Complément demandé',approved:'Validée',rejected:'Rejetée'}
const steps=['Chef de département','Directeur des Opérations','Directeur Général']
type Item={id:number;reference:string;type:'days'|'hours';reason:string;requester:string;department:string;start:string;end:string;resume:string;submittedAt:string;workingDays:number|null;durationMinutes:number|null;status:string;validationStep:number}
type Detail=Item&{comment:string|null;attachment:{name:string;sizeBytes:number;mimeType:string}|null;decisions:{step:number;decision:string;comment:string|null;createdAt:string}[]}
type Listing={items:Item[];total:number;page:number;pageSize:number}
const initial={q:'',status:'',type:'',from:'',to:'',sort:'recent'}
async function get<T>(path:string,signal:AbortSignal):Promise<T>{
 const r=await fetch(path,{credentials:'same-origin',cache:'no-store',redirect:'error',headers:{Accept:'application/json'},signal:AbortSignal.any([signal,AbortSignal.timeout(15000)])})
 if(!r.ok)throw new Error(r.status===401?'Session expirée. Reconnectez-vous.':r.status===404?'Demande introuvable.':r.status===400?'Filtres invalides.':'Consultation indisponible.')
 return await r.json() as T
}
const date=(s:string,only=false)=>{const [d,t]=s.split(' ');return d.split('-').reverse().join('/')+(only?'':` à ${t}`)}
const duration=(r:Item)=>r.type==='days'?`${r.workingDays} j ouvrable(s)`:`${Math.floor((r.durationMinutes??0)/60)} h ${String((r.durationMinutes??0)%60).padStart(2,'0')}`
const period=(r:Item)=>`${date(r.start,r.type==='days')} – ${date(r.end,r.type==='days')}`
function Status({value}:{value:string}){return <span className={`abh-status abh-${value}`}>{statuses[value]??value}</span>}
function Fields({values}:{values:string[][]}){return <dl className="abh-data">{values.map(([k,v])=><div key={k}><dt>{k}</dt><dd>{v}</dd></div>)}</dl>}
export default function AbsenceHistory({actor}:{actor:number}){
 const {can,status}=usePermissions();const allowed=status==='ready'&&(can('request.view.own')||can('request.view.department')||can('request.view.all'))
 const [draft,setDraft]=useState(initial),[filters,setFilters]=useState(initial),[page,setPage]=useState(1),[selected,setSelected]=useState<number|null>(null)
 const scope=[can('request.view.own'),can('request.view.department'),can('request.view.all')].join(':')
 const list=useQuery({queryKey:['absence-history',actor,scope,filters,page],enabled:allowed&&selected===null,gcTime:0,retry:false,queryFn:({signal})=>get<Listing>('/api/absences?'+new URLSearchParams({...filters,page:String(page)}),signal)})
 const detail=useQuery({queryKey:['absence-detail',actor,scope,selected],enabled:allowed&&selected!==null,gcTime:0,retry:false,queryFn:({signal})=>get<Detail>(`/api/absences/${selected}`,signal)})
 if(!allowed)return <div className="ab-card" role="status">{status==='loading'?'Vérification des droits…':'Consultation non disponible pour ce profil.'}</div>
 if(selected!==null){
  const r=detail.data
  return <div className="abh abh-detail"><div className="abh-toolbar"><button onClick={()=>{setSelected(null);void list.refetch()}}><ArrowLeft size={16}/> Retour à la liste</button><button onClick={()=>void detail.refetch()} disabled={detail.isFetching}><RefreshCw size={16}/> Actualiser</button></div>
  {detail.isFetching?<div className="ab-card" role="status">Chargement…</div>:detail.isError||!r?<div className="ab-card" role="alert">{detail.error?.message??'Demande indisponible.'}</div>:<div className="ab-grid">
   <section className="ab-card abh-detail-main">
    <div className="abh-reference"><h3><CalendarDays size={24}/> {r.reference}</h3><Status value={r.status}/></div>
    <h2><UserRound size={20}/> Informations sur la demande</h2>
    <Fields values={[[ 'Demandeur',r.requester],['Service / Département',r.department],['Soumise le',date(r.submittedAt)],['Motif de la permission',r.reason]]}/>
    <h2><CalendarDays size={20}/> Période d’absence</h2>
    <Fields values={[[ 'Type',r.type==='days'?'Par jours':'Par heures'],['Durée',duration(r)],['Début',date(r.start,r.type==='days')],['Fin',date(r.end,r.type==='days')]]}/>
    <h2><Clock size={20}/> Reprise de service</h2><Fields values={[[ 'Date et heure de reprise',date(r.resume)]]}/>
    <h2><Paperclip size={20}/> Justificatif</h2>
    {r.attachment?<AttachmentPreview key={`${actor}:${r.id}`} id={r.id} file={r.attachment}/>:<p className="abh-empty">Aucun justificatif.</p>}
    <h2><MessageSquare size={20}/> Commentaire</h2><p className="abh-comment">{r.comment||'—'}</p>
   </section>
   <aside><section className="ab-card abh-circuit"><h3><Workflow size={26}/> Circuit de validation</h3><p className="abh-subtitle">Votre demande suit le circuit suivant :</p>
    <ol className="abh-steps">{steps.map((s,i)=>{const current=!['approved','rejected'].includes(r.status)&&r.validationStep===i+1;return <li className="abh-step" key={s} aria-current={current?'step':undefined}><div className="abh-step-rail" aria-hidden="true"><b>{i+1}</b>{i<steps.length-1&&<span><ArrowDown size={18}/></span>}</div><article><span className="abh-step-icon">{i===1?<UserRound size={25}/>:<Users size={25}/>}</span><div><strong>{s}</strong><p>{['Validation de la demande au niveau du département.','Examen et décision (validation, rejet ou demande de complément).','Validation finale.'][i]}</p>{current&&<small className="abh-current">Étape actuelle</small>}</div></article></li>})}</ol>
    <p className="ab-note">Consultation uniquement. Le traitement hiérarchique sera intégré ultérieurement.</p>
   </section><section className="ab-card abh-decisions"><h3><History size={24}/> Historique des décisions</h3>{r.decisions.length===0?<p>Aucune décision enregistrée.</p>:r.decisions.map((d,i)=><article className="abh-decision" key={i}><strong>{steps[d.step-1]??`Étape ${d.step}`} — {statuses[d.decision]??d.decision}</strong><p>{date(d.createdAt)}</p><p>{d.comment}</p></article>)}</section></aside>
  </div>}</div>
 }

 const data=list.data;const pages=Math.max(1,Math.ceil((data?.total??0)/20))
 return <section className="ab-card abh"><form className="abh-filters" onSubmit={e=>{e.preventDefault();setPage(1);setFilters({...draft});if(page===1&&JSON.stringify(draft)===JSON.stringify(filters))void list.refetch()}}><label>Recherche<input value={draft.q} maxLength={100} placeholder="Référence ou motif" onChange={e=>setDraft({...draft,q:e.target.value})}/></label><label>Statut<select value={draft.status} onChange={e=>setDraft({...draft,status:e.target.value})}><option value="">Tous</option>{Object.entries(statuses).map(([k,v])=><option key={k} value={k}>{v}</option>)}</select></label><label>Type<select value={draft.type} onChange={e=>setDraft({...draft,type:e.target.value})}><option value="">Tous</option><option value="hours">Heures</option><option value="days">Jours</option></select></label><label>Du<input type="date" value={draft.from} onChange={e=>setDraft({...draft,from:e.target.value})}/></label><label>Au<input type="date" min={draft.from} value={draft.to} onChange={e=>setDraft({...draft,to:e.target.value})}/></label><label>Tri<select value={draft.sort} onChange={e=>setDraft({...draft,sort:e.target.value})}><option value="recent">Plus récentes</option><option value="oldest">Plus anciennes</option></select></label><div className="abh-toolbar"><button className="ab-primary" type="submit"><Search size={16}/> Filtrer</button><button type="button" onClick={()=>{setDraft(initial);setFilters(initial);setPage(1)}}>Réinitialiser</button></div></form><div className="abh-toolbar"><strong>Historique des demandes</strong><button onClick={()=>void list.refetch()} disabled={list.isFetching}><RefreshCw size={16}/> Actualiser</button></div>{list.isFetching?<p role="status">Chargement…</p>:list.isError?<p role="alert">{list.error.message}</p>:!data?.items.length?<p role="status">Aucune demande trouvée.</p>:<div className="abh-scroll" tabIndex={0} aria-label="Liste des demandes"><table><thead><tr>{['Référence','Demandeur','Motif','Période','Durée','Statut','Action'].map(x=><th key={x} scope="col">{x}</th>)}</tr></thead><tbody>{data.items.map(r=><tr key={r.id}><td>{r.reference}</td><td>{r.requester}<small>{r.department}</small></td><td className="abh-reason">{r.reason}</td><td>{period(r)}</td><td>{duration(r)}</td><td><Status value={r.status}/></td><td><button onClick={()=>setSelected(r.id)} aria-label={`Consulter ${r.reference}`}>Consulter</button></td></tr>)}</tbody></table></div>}{data&&!list.isError&&!list.isFetching&&<div className="abh-toolbar abh-pagination"><span>{data.total} demande(s) · Page {page}/{pages}</span><div><button disabled={page<=1} onClick={()=>setPage(p=>p-1)} aria-label="Page précédente"><ChevronLeft size={16}/></button><button disabled={page>=pages||page>=9999} onClick={()=>setPage(p=>p+1)} aria-label="Page suivante"><ChevronRight size={16}/></button></div></div>}</section>
}
