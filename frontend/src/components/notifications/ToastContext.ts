import { createContext } from 'react'
export type ToastKind = 'success' | 'error' | 'warning' | 'info'
export const ToastContext = createContext<((kind: ToastKind, message: string) => void) | null>(null)
