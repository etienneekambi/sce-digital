import { useContext } from 'react'
import { ToastContext } from './ToastContext'
export function useToast(){const notify=useContext(ToastContext);if(!notify)throw new Error('ToastProvider manquant');return notify}
