import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { ShoppingCart, Plus, Search, RefreshCw, ChevronLeft, ChevronRight, FileText, Paperclip, List, ArrowLeft } from 'lucide-react'
import { usePermissions } from '../permissions/usePermissions'
import NeedCreate, {type NeedDetail} from './NeedCreate'
import './needs.css'
import '../absence/absenceHistory.css'
import './needsHistory.css'
interface NeedRow { id:number; reference:string|null; status:string; requester_name:string|null; project_name:string|null; department_name:string|null; beneficiary:string; first_item:string|null; created_at:string; submitted_at:string|null; known_total:string|null; amount_complete:number|string|boolean }
interface Page { items:NeedRow[]; page:number; hasMore:boolean; total:number }
const labels:Record<string,string>={draft:'Brouillon',submitted:'En attente',approved:'Approuvée',rejected:'Rejetée'}
export default function NeedsPage({currentId}:{currentId:number}) {
 const {canAny,can}=usePermissions()
 const [params,setParams]=useSearchParams()
 const creating=params.get('new')==='1'
 const [selected,setSelected]=useState<number|null>(null)
 const detail=useQuery({queryKey:['need-detail',currentId,selected],enabled:selected!==null,gcTime:0,retry:false,queryFn:async({signal})=>{const r=await fetch('/api/needs/'+selected,{credentials:'same-origin',cache:'no-store',signal});if(!r.ok)throw new Error('Demande inaccessible.');return await r.json() as NeedDetail}})
 const setCreating=(value:boolean)=>setParams(previous=>{const next=new URLSearchParams(previous);if(value)next.set('new','1');else next.delete('new');return next},{replace:true})
 const canCreate=can('request.create')
 const allowed=canAny(['request.view.own','request.view.department','request.view.all'])
 const [input,setInput]=useState(''),[query,setQuery]=useState(''),[status,setStatus]=useState(''),[page,setPage]=useState(1)
 const [from,setFrom]=useState(''),[to,setTo]=useState(''),[sort,setSort]=useState('recent')
 const [dates,setDates]=useState({from:'',to:'',sort:'recent'})
 const result=useQuery({queryKey:['needs',currentId,page,query,status,dates],enabled:allowed,gcTime:0,staleTime:0,retry:false,queryFn:async({signal})=>{
  const params=new URLSearchParams({page:String(page),q:query,status,...dates})
  const response=await fetch('/api/needs?'+params,{credentials:'same-origin',cache:'no-store',signal:AbortSignal.any([signal,AbortSignal.timeout(15000)])})
  if(!response.ok) throw new Error(response.status===401?'Session expirée.':response.status===403?'Consultation non autorisée.':'Impossible de charger les demandes.')
  const data=await response.json() as Page
  if(!Array.isArray(data.items)||typeof data.hasMore!=='boolean'||data.page!==page) throw new Error('Réponse du serveur invalide.')
  return data
 }})
 if(selected!==null){const d=detail.data;return <section className="needs-module"><div className="ws-heading need-create-heading need-r2-heading"><ShoppingCart size={36}/><div><h1>{d?.request.status==='draft'?'Modifier la demande de besoins':'Détail de la demande de besoins'}</h1><p>Consultez les informations de la demande.</p></div><button type="button" onClick={()=>setSelected(null)}><ArrowLeft size={17}/> Retour aux demandes</button></div>{detail.isPending?<p>Chargement…</p>:detail.isError?<p role="alert">{detail.error.message}</p>:d&&d.request.status==='draft'&&Number(d.request.requester_id)===currentId&&canCreate?<NeedCreate key={selected} initial={d} currentId={currentId} onClose={()=>setSelected(null)} onSaved={s=>{setSelected(null);setStatus(s);setPage(1);void result.refetch()}}/>:d&&<div className="need-r2-detail"><section className="ws-card"><h2><FileText size={22}/> Informations générales</h2><dl className="need-r2-data">{Object.entries({'N° de demande':d.request.reference??'Brouillon','Statut':labels[d.request.status]??d.request.status,'Bénéficiaire':d.request.beneficiary,'Responsable du projet':d.request.project_manager_name??'—','Date de création':d.request.created_at.slice(0,10)}).map(([k,v])=><div key={k}><dt>{k}</dt><dd>{v}</dd></div>)}</dl></section><section className="ws-card"><h2><List size={22}/> Éléments demandés</h2><div className="needs-table-wrap"><table><thead><tr><th>Article</th><th>Quantité</th><th>Unité</th><th>Prix unitaire (FCFA)</th></tr></thead><tbody>{d.items.map(i=><tr key={i.id}><td>{i.designation}</td><td>{Number(i.quantity).toLocaleString('fr-FR')}</td><td>{i.unit}</td><td>{i.unit_price===null?'—':Number(i.unit_price).toLocaleString('fr-FR')}</td></tr>)}</tbody></table></div></section><section className="ws-card"><h2><Paperclip size={22}/> Pièces jointes</h2>{d.attachments.length?d.attachments.map(a=><div className="need-file" key={a.id}><Paperclip size={17}/><span>{a.original_name}</span></div>):<p>Aucune pièce jointe.</p>}</section></div>}</section>}
 if(creating&&canCreate)return <section className="needs-module"><div className="ws-heading need-create-heading"><ShoppingCart size={42}/><div><h1>Nouvelle demande de besoins</h1><p>Formulez votre demande de besoins et renseignez les informations associées.</p></div></div><NeedCreate currentId={currentId} onClose={()=>setCreating(false)} onSaved={s=>{setCreating(false);setPage(1);setStatus(s);setQuery('');setInput('');void result.refetch()}}/></section>
 return <section className="needs-module"><div className="ws-heading needs-list-heading"><div><h1>Demandes de besoins</h1><p>Consultez et suivez les demandes de besoins.</p></div>{canCreate&&<button className="needs-primary needs-new" onClick={()=>setCreating(true)}><Plus size={20}/> Nouvelle demande</button>}</div>
 {!allowed?<section className="ws-card">Vous ne disposez pas du droit de consultation.</section>:<section className="ws-card needs-list abh need-history">
 <form className="abh-filters" onSubmit={e=>{e.preventDefault();setPage(1);setQuery(input.trim());setDates({from,to,sort});if(page===1&&query===input.trim()&&dates.from===from&&dates.to===to&&dates.sort===sort)void result.refetch()}}>
 <label>Recherche<input maxLength={100} value={input} onChange={e=>setInput(e.target.value)} placeholder="Référence ou article"/></label>
 <label>Statut<select value={status} onChange={e=>{setStatus(e.target.value);setPage(1)}}><option value="">Tous</option>{Object.entries(labels).map(([k,v])=><option key={k} value={k}>{v}</option>)}</select></label>
 <label>Du<input type="date" value={from} onChange={e=>setFrom(e.target.value)}/></label><label>Au<input type="date" min={from||undefined} value={to} onChange={e=>setTo(e.target.value)}/></label>
 <label>Tri<select value={sort} onChange={e=>setSort(e.target.value)}><option value="recent">Plus récentes</option><option value="oldest">Plus anciennes</option></select></label>
 <div className="abh-toolbar"><button className="needs-primary" type="submit"><Search size={16}/> Filtrer</button><button type="button" onClick={()=>{setInput('');setQuery('');setStatus('');setFrom('');setTo('');setSort('recent');setDates({from:'',to:'',sort:'recent'});setPage(1)}}>Réinitialiser</button></div></form>
 <div className="abh-toolbar"><strong>Historique des demandes</strong><button type="button" onClick={()=>void result.refetch()} disabled={result.isFetching}><RefreshCw size={16}/> Actualiser</button></div>
 {result.isError?<p role="alert">{result.error.message}</p>:result.isFetching?<p role="status">Chargement…</p>:!result.data?.items.length?<p role="status">Aucune demande trouvée.</p>:<div className="abh-scroll" tabIndex={0} aria-label="Liste des demandes de besoins"><table><thead><tr>{['Référence','Demandeur','Objet / article','Projet','Date','Statut','Action'].map(t=><th key={t} scope="col">{t}</th>)}</tr></thead><tbody>{result.data.items.map(row=><tr key={row.id}><td>{row.reference??'Brouillon'}</td><td>{row.requester_name??'Non renseigné'}<small>{row.department_name}</small></td><td className="abh-reason">{row.first_item??'Non renseigné'}</td><td>{row.project_name??'Non renseigné'}</td><td>{new Date((row.submitted_at??row.created_at).replace(' ','T')+'Z').toLocaleDateString('fr-FR',{timeZone:'Africa/Douala'})}</td><td><span className={'abh-status abh-'+row.status}>{labels[row.status]??row.status}</span></td><td><button type="button" onClick={()=>setSelected(Number(row.id))} aria-label={`Consulter ${row.reference??'le brouillon '+row.id}`}>Consulter</button></td></tr>)}</tbody></table></div>}
 {result.data&&!result.isError&&!result.isFetching&&<div className="abh-toolbar abh-pagination"><span>{result.data.total} demande(s) · Page {page}/{Math.max(1,Math.ceil(result.data.total/50))}</span><div><button type="button" disabled={page<=1} onClick={()=>setPage(p=>p-1)} aria-label="Page précédente"><ChevronLeft size={16}/></button><button type="button" disabled={!result.data.hasMore||page>=10000} onClick={()=>setPage(p=>p+1)} aria-label="Page suivante"><ChevronRight size={16}/></button></div></div>}
 </section>}</section>
}
