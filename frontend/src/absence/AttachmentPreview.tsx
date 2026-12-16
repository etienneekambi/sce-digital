import { useEffect, useRef, useState } from 'react'
import { Download, Eye, FileText, Image, Printer, X, ZoomIn, ZoomOut, RotateCcw } from 'lucide-react'
import './attachmentPreview.css'
type Attachment={name:string;sizeBytes:number;mimeType:string}
export default function AttachmentPreview({id,file}:{id:number;file:Attachment}){
 const [open,setOpen]=useState(false),[url,setUrl]=useState(''),[error,setError]=useState(''),[zoom,setZoom]=useState(100)
 const dialog=useRef<HTMLDialogElement>(null),frame=useRef<HTMLIFrameElement>(null),trigger=useRef<HTMLButtonElement>(null)
 const pdf=file.mimeType==='application/pdf'
 useEffect(()=>{
  if(!open)return
  const d=dialog.current;d?.showModal();const controller=new AbortController();let objectUrl='';let active=true
  void (async()=>{try{
   if(!['application/pdf','image/jpeg','image/png'].includes(file.mimeType))throw new Error('Format non pris en charge.')
   const response=await fetch(`/api/absences/${id}/attachment`,{credentials:'same-origin',cache:'no-store',redirect:'error',signal:AbortSignal.any([controller.signal,AbortSignal.timeout(30000)])})
   if(!response.ok)throw new Error(response.status===401?'Session expirée.':response.status===404||response.status===403?'Justificatif inaccessible.':'Justificatif indisponible.')
   const blob=await response.blob();if(blob.size!==file.sizeBytes||blob.size>10*1024*1024)throw new Error('Taille du fichier inattendue.')
   if(!active)return;objectUrl=URL.createObjectURL(new Blob([blob],{type:file.mimeType}));setUrl(objectUrl)
  }catch(e){if(active)setError(e instanceof Error?e.message:'Prévisualisation indisponible.')}})()
  return ()=>{active=false;controller.abort();if(objectUrl)URL.revokeObjectURL(objectUrl);d?.close()}
 },[open,id,file.mimeType,file.sizeBytes])
 function close(){setOpen(false);setUrl('');setError('');setZoom(100);trigger.current?.focus()}
 function download(){if(!url)return;const a=document.createElement('a');a.href=url;a.download=file.name;document.body.append(a);a.click();a.remove();close()}
 function print(){if(!url)return;try{if(pdf){frame.current?.contentWindow?.focus();frame.current?.contentWindow?.print()}else{const w=window.open('','_blank');if(!w)throw new Error('Autorisez la fenêtre d’impression.');w.opener=null;const img=w.document.createElement('img');img.style.maxWidth='100%';img.style.maxHeight='95vh';img.style.objectFit='contain';w.document.body.append(img);img.onload=()=>{w.focus();w.print()};img.onerror=()=>{w.close();setError('Impression indisponible.')};img.src=url}}catch{setError('Utilisez la commande Imprimer de la visionneuse PDF ou autorisez les fenêtres d’impression.')}}
 return <><button ref={trigger} type="button" className="abh-download ap-trigger" onClick={()=>setOpen(true)}><span className={`abh-file-icon ${pdf?'abh-pdf':''}`}>{pdf?<FileText size={24}/>:<Image size={24}/>}</span><span className="abh-file-name"><strong>{file.name}</strong><small>{Math.ceil(file.sizeBytes/1024)} Ko · Prévisualiser</small></span><Eye size={20}/></button>{open&&<dialog ref={dialog} className="ap-dialog" aria-label="Prévisualisation du justificatif" onCancel={e=>{e.preventDefault();close()}}><header className="ap-header"><strong>{file.name}</strong><button type="button" className="ap-close" aria-label="Fermer" onClick={close}><X size={20}/></button></header>{!pdf&&url&&<div className="ap-zoom"><button onClick={()=>setZoom(z=>Math.max(25,z-25))} disabled={zoom<=25} aria-label="Zoom arrière"><ZoomOut size={20}/></button><span>{zoom} %</span><button onClick={()=>setZoom(z=>Math.min(400,z+25))} disabled={zoom>=400} aria-label="Zoom avant"><ZoomIn size={20}/></button><button onClick={()=>setZoom(100)} aria-label="Réinitialiser le zoom"><RotateCcw size={18}/></button></div>}<div className="ap-view" tabIndex={0} aria-label="Document à visualiser">{!url&&!error&&<p role="status">Chargement du justificatif…</p>}{url&&(pdf?<iframe ref={frame} title={file.name} src={url}/>:<img src={url} alt={file.name} style={{width:`${zoom}%`}}/>)}{error&&<p role="alert">{error}</p>}</div><footer className="ap-actions"><button disabled={!url} onClick={print}><Printer size={19}/> Imprimer</button><button disabled={!url} onClick={download}><Download size={19}/> Télécharger</button></footer></dialog>}</>
}
