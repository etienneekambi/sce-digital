import type { LucideIcon } from 'lucide-react'
import './referential-actions.css'
export function ActionButton({icon:Icon,label,tone='edit',disabled,onClick}:{icon:LucideIcon;label:string;tone?:'edit'|'delete'|'manage'|'warning'|'success';disabled?:boolean;onClick:()=>void}){
 return <span title={label}><button type="button" className={`adm-ref-icon adm-ref-${tone}`} disabled={disabled} aria-label={label} onClick={onClick}><Icon size={23} aria-hidden="true"/></button></span>
}
