import { createContext } from 'react'
export type ConfirmOptions = { title:string; description:string; target?:string; label:string; tone?:'success'|'warning'|'danger'|'info' }
export const ConfirmContext = createContext<((options:ConfirmOptions, action:()=>Promise<unknown>)=>Promise<void>)|null>(null)
