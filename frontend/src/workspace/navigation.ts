import { LayoutDashboard, ClipboardList, CalendarDays, ListChecks, Archive, Users, UserRound } from 'lucide-react'
export const roleLabels: Record<string,string> = {ROLE_ADMIN:'Administrateur',ROLE_DG:'Directeur général',ROLE_DO:'Directeur des opérations',ROLE_DEPARTMENT_HEAD:'Chef de département',ROLE_ASSISTANT:'Assistante de direction',ROLE_ACCOUNTANT:'Comptable',ROLE_EMPLOYEE:'Employé'}
export const navigation = [
 {path:'',label:'Tableau de bord',icon:LayoutDashboard},
 {path:'besoins',label:'Demandes de besoins',icon:ClipboardList},
 {path:'permissions',label:'Demandes de permission',icon:CalendarDays},
 {path:'instructions',label:'Instructions',icon:ListChecks,roles:['ROLE_ASSISTANT']},
 {path:'archives',label:'Archives',icon:Archive,roles:['ROLE_ADMIN','ROLE_DG','ROLE_DO','ROLE_ASSISTANT']},
 {path:'utilisateurs',label:'Utilisateurs',icon:Users,roles:['ROLE_ADMIN']},
 {path:'profil',label:'Mon profil',icon:UserRound},
]
export const visibleNavigation = (roles:string[]) => navigation.filter(item=>!item.roles || item.roles.some(role=>roles.includes(role)))
