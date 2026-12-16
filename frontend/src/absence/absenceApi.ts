export type AbsenceDraft = { mode:'days'|'hours'; start:string; end:string; from:string; to:string; resume:string; resumeTime:string; reason:string; comment:string }
type Common = { reason:string; comment:string; startDate:string; resumeDate:string; resumeTime:string }
export type AbsencePayload = Common & ({type:'days';endDate:string}|{type:'hours';startTime:string;endTime:string})
export type AbsenceRefs = { requester:{id:number;name:string;jobTitle:string|null};department:{name:string};timezone:'Africa/Douala';verifiedHolidayYears:number[] }
export type AbsenceReceipt = {id:number;reference:string;status:'submitted';workingDays:number|null;durationMinutes:number|null;attachment?:{name:string;mimeType:string;sizeBytes:number}}
export class AbsenceError extends Error {
 status:number
 uncertain:boolean
 constructor(message:string,status=0,uncertain=false){super(message);this.status=status;this.uncertain=uncertain}
}
const day=(s:string)=>Date.parse(s+'T00:00:00Z')/86400000
const date=(s:string)=>/^20\d{2}-\d{2}-\d{2}$/.test(s)&&Number.isFinite(day(s))&&new Date(day(s)*86400000).toISOString().slice(0,10)===s
const time=(s:string)=>/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(s)
export function payloadFor(d:AbsenceDraft):AbsencePayload {
 if(!d.reason.trim()||[d.reason,d.comment].some(s=>Array.from(s).length>2000||Array.from(s).some(c=>{const n=c.charCodeAt(0);return n<32&&![9,10,13].includes(n)||n===127})))throw new AbsenceError('Motif obligatoire et textes de 2 000 caractères maximum, sans caractères de contrôle.')
 if(!date(d.start)||!date(d.resume)||!time(d.resumeTime))throw new AbsenceError('Renseignez des dates et une heure de reprise valides (2000–2099).')
 const common={reason:d.reason.trim(),comment:d.comment.trim(),startDate:d.start,resumeDate:d.resume,resumeTime:d.resumeTime}
 if(d.mode==='days'){
  if(!date(d.end)||day(d.end)<day(d.start)||day(d.end)-day(d.start)>=366)throw new AbsenceError('Période invalide : maximum 366 jours calendaires.')
  if(d.resume<=d.end)throw new AbsenceError('La reprise doit intervenir après le dernier jour d’absence.')
  return {...common,type:'days',endDate:d.end}
 }
 if(!time(d.from)||!time(d.to)||d.to<=d.from)throw new AbsenceError('L’heure de fin doit être postérieure à l’heure de début.')
 if(d.resume<d.start||(d.resume===d.start&&d.resumeTime<d.to))throw new AbsenceError('La reprise doit suivre la période d’absence.')
 return {...common,type:'hours',startTime:d.from,endTime:d.to}
}
export function validFile(f:Pick<File,'name'|'size'|'type'>){return f.size>0&&f.size<=10*1024*1024&&/\.(pdf|jpe?g|png)$/i.test(f.name)&&(!f.type||['application/pdf','image/jpeg','image/png'].includes(f.type))}
const messages:Record<number,string>={400:'Données invalides. Vérifiez le formulaire.',401:'Session expirée. Reconnectez-vous.',403:'Action non autorisée ou jeton de sécurité invalide.',409:'Une demande active couvre déjà cette période.',413:'Le justificatif dépasse la taille autorisée.',415:'Format de transmission non accepté.',422:'Données non conformes. Vérifiez la période et le justificatif.',429:'Trop de tentatives. Réessayez ultérieurement.',503:'Service temporairement indisponible.'}
async function read(r:Response,posting=false):Promise<unknown>{
 if(!r.ok){let detail:unknown;try{detail=(await r.json()).error}catch{/* réponse non JSON */}const uncertain=posting&&(r.status>=500||r.status===408);throw new AbsenceError(uncertain?'Résultat de la soumission incertain. Faites vérifier son enregistrement avant toute nouvelle tentative.':([400,409,422].includes(r.status)&&typeof detail==='string'&&detail.length<=300?detail:messages[r.status]??'Service indisponible.'),r.status,uncertain)}
 try{return await r.json()}catch{throw new AbsenceError(posting?'Réponse de soumission illisible. Faites vérifier son enregistrement.':'Réponse serveur invalide.',r.status,posting)}
}
const opts={credentials:'same-origin',cache:'no-store',redirect:'error'} as const
export async function getAbsenceRefs(signal:AbortSignal):Promise<AbsenceRefs>{
 const r=await fetch('/api/absences/referentials',{...opts,headers:{Accept:'application/json'},signal:AbortSignal.any([signal,AbortSignal.timeout(15000)])})
 const x=await read(r) as AbsenceRefs
 if(!x||!Number.isInteger(x.requester?.id)||typeof x.requester.name!=='string'||typeof x.department?.name!=='string'||x.timezone!=='Africa/Douala'||!Array.isArray(x.verifiedHolidayYears)||!x.verifiedHolidayYears.every(Number.isInteger))throw new AbsenceError('Référentiels invalides.')
 return x
}
export async function submitAbsence(payload:AbsencePayload,file:File|null):Promise<AbsenceReceipt>{
 const csrf=await read(await fetch('/api/auth/csrf',{...opts,headers:{Accept:'application/json'},signal:AbortSignal.timeout(15000)})) as {token?:unknown}
 if(typeof csrf?.token!=='string'||!csrf.token)throw new AbsenceError('Jeton de sécurité indisponible.')
 const headers:Record<string,string>={Accept:'application/json','X-CSRF-Token':csrf.token}
 let body:BodyInit
 if(file){const form=new FormData();form.append('payload',JSON.stringify(payload));form.append('attachment',file);body=form}else{headers['Content-Type']='application/json';body=JSON.stringify(payload)}
 try{
  const r=await fetch('/api/absences',{...opts,method:'POST',headers,body,signal:AbortSignal.timeout(60000)})
  const x=await read(r,true) as AbsenceReceipt
  if(r.status!==201||!x||!Number.isInteger(x.id)||x.id<=0||!/^DP-\d{4}-\d{6}$/.test(x.reference)||x.status!=='submitted'||(payload.type==='days'?(!Number.isInteger(x.workingDays)||Number(x.workingDays)<=0):(!Number.isInteger(x.durationMinutes)||Number(x.durationMinutes)<=0))||(file&&(!x.attachment||x.attachment.sizeBytes!==file.size)))throw new AbsenceError('Confirmation serveur invalide. Faites vérifier l’enregistrement.',r.status,true)
  return x
 }catch(e){if(e instanceof AbsenceError)throw e;throw new AbsenceError('Connexion interrompue : résultat incertain. Faites vérifier l’enregistrement avant toute nouvelle tentative.',0,true)}
}
