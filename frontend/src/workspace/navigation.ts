import { LayoutDashboard, ClipboardList, CalendarDays, ListChecks, Archive, Users, UserRound, Database } from 'lucide-react'
export const roleLabels: Record<string,string> = {ROLE_ADMIN:'Administrateur',ROLE_DG:'Directeur général',ROLE_DO:'Directeur des opérations',ROLE_DEPARTMENT_HEAD:'Chef de département',ROLE_ASSISTANT:'Assistante de direction',ROLE_ACCOUNTANT:'Comptable',ROLE_EMPLOYEE:'Employé'}
import type { Permission } from '../permissions/types'
import type { LucideIcon } from 'lucide-react'
const requests: Permission[] = ['request.create','request.view.own','request.view.department','request.view.all']
export const navigation: {path:string;label:string;icon:LucideIcon;anyOf:readonly Permission[]}[] = [
 {path:'',label:'Tableau de bord',icon:LayoutDashboard,anyOf:['dashboard.view']},
 {path:'besoins',label:'Demandes de besoins',icon:ClipboardList,anyOf:requests},
 {path:'permissions',label:'Demandes de permission',icon:CalendarDays,anyOf:requests},
 {path:'instructions',label:'Instructions',icon:ListChecks,anyOf:['instruction.view']},
 {path:'archives',label:'Archives',icon:Archive,anyOf:['archive.view']},
 {path:'utilisateurs',label:'Utilisateurs',icon:Users,anyOf:['user.manage','permission.manage']},
 {path:'referentiels',label:'Référentiels',icon:Database,anyOf:['referential.manage']},
 {path:'profil',label:'Mon profil',icon:UserRound,anyOf:['profile.manage']},
]
export const visibleNavigation = (canAny:(permissions:readonly Permission[])=>boolean) => navigation.filter(item=>canAny(item.anyOf))
