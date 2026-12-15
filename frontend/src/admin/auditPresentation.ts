const actions: Record<string,string> = {
 DEPARTMENT_DELETE:'Suppression d’un département', DEPARTMENT_CREATE:'Création d’un département', DEPARTMENT_UPDATE:'Modification d’un département', PROJECT_DELETE:'Suppression d’un projet', PROJECT_CREATE:'Création d’un projet', PROJECT_UPDATE:'Modification d’un projet',
 ACCOUNT_CREATE:'Création d’un compte', ACCOUNT_PROFILE_UPDATE:'Modification des informations du compte', ACCOUNT_ROLES_UPDATE:'Modification des rôles', ACCOUNT_ACTIVATE:'Activation du compte', ACCOUNT_DEACTIVATE:'Désactivation du compte', ACCOUNT_PASSWORD_RESET:'Réinitialisation du mot de passe', ACCOUNT_DELETE:'Suppression logique du compte', ROLE_PERMISSION_UPDATE:'Modification des droits d’un rôle', ROLE_PERMISSION_RESTORE:'Restauration des droits d’un rôle', USER_PERMISSION_UPDATE:'Modification des droits individuels', USER_PERMISSION_RESTORE:'Restauration des droits individuels',
}
const fields: Record<string,string> = {code:'Code',name:'Intitulé',description:'Description',responsibleId:'Responsable',userId:'Identifiant du compte',roles:'Rôles',active:'État du compte',mustChangePassword:'Changement obligatoire du mot de passe',deletedAt:'Date de suppression',deletedBy:'Supprimé par',firstName:'Prénom',lastName:'Nom',email:'Adresse électronique',jobTitle:'Fonction',phonePrimary:'Téléphone principal',phoneSecondary:'Téléphone secondaire',departmentId:'Département (identifiant)',sessionTimeout:'Délai d’inactivité'}
export const actionLabel=(code:string)=>actions[code]??`Autre opération (${code})`
export function auditDate(value:string){
 const d=new Date(/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value)?value.replace(' ','T')+'Z':value)
 return Number.isNaN(d.getTime())?value:new Intl.DateTimeFormat('fr-FR',{dateStyle:'short',timeStyle:'medium',timeZone:'UTC'}).format(d)+' UTC'
}
function decode(value:unknown):unknown {
 for(let i=0;i<3&&typeof value==='string';i++){try{value=JSON.parse(value)}catch{break}}
 return value
}
function record(value:unknown):Record<string,unknown>|null {
 const v=decode(value)
 if(v===null||v===undefined||Array.isArray(v)&&v.length===0)return {}
 return typeof v==='object'&&!Array.isArray(v)?v as Record<string,unknown>:null
}
export function auditChanges(action:string,before:unknown,after:unknown,labels:Record<string,string>,roles:Record<string,string>,people:Record<string,string>){
 const rows:{label:string;before:string;after:string}[]=[]
 const permission=(code:string)=>labels[code]??code
 const role=(code:string)=>roles[code]??code
 const format=(v:unknown,key:string):string=>{
  if(v===undefined)return '—'
  if(v===null)return 'Non renseigné'
  if(key==='active'&&typeof v==='boolean')return v?'Actif':'Inactif'
  if(typeof v==='boolean')return v?'Oui':'Non'
  if(key==='roles'&&Array.isArray(v))return v.map(x=>role(String(x))).join(', ')||'Aucun rôle'
  if(key==='responsibleId')return people[String(v)]??`Identifiant ${String(v)}`
  if(key==='deletedBy')return people[String(v)]??`Identifiant ${String(v)}`
  if(key==='sessionTimeout')return `${String(v)} min`
  if(key==='deletedAt'&&typeof v==='string')return auditDate(v)
  if(v==='ALLOW')return 'Autoriser'
  if(v==='DENY')return 'Interdire'
  if(typeof v==='object')return 'Valeur structurée non prise en charge'
  return String(v)
 }
 if(action.startsWith('ROLE_PERMISSION_')){
  const a=decode(before),b=decode(after)
  if(!Array.isArray(a)||!Array.isArray(b)||![...a,...b].every(x=>typeof x==='string'))return null
  for(const code of new Set<string>([...a,...b]))if(a.includes(code)!==b.includes(code))rows.push({label:permission(code),before:a.includes(code)?'Accordée':'Non accordée',after:b.includes(code)?'Accordée':'Non accordée'})
  return rows
 }
 const a=record(before),b=record(after)
 if(!a||!b)return null
 const individual=action.startsWith('USER_PERMISSION_')
 for(const key of new Set([...Object.keys(a),...Object.keys(b)])){
  if(!individual&&!Object.hasOwn(fields,key))continue
  const av=a[key],bv=b[key]
  if(JSON.stringify(av)===JSON.stringify(bv))continue
  rows.push({label:individual?permission(key):fields[key],before:individual&&av===undefined?'Héritage':format(av,key),after:individual&&bv===undefined?'Héritage':format(bv,key)})
 }
 return rows
}

export function auditTargetName(before:unknown,after:unknown):string|undefined { const a=record(after),b=record(before);const n=a?.name??b?.name;return typeof n==='string'&&n.trim()?n:undefined }
