import { useContext } from 'react'
import { ConfirmContext } from './ConfirmContext'
export function useConfirm(){const confirm=useContext(ConfirmContext);if(!confirm)throw new Error('ConfirmProvider absent');return confirm}
