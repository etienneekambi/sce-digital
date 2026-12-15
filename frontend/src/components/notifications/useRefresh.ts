import { useToast } from './useToast'
export function useRefresh(){const notify=useToast();return async (...jobs: (()=>Promise<{isError:boolean}>)[])=>{try{const results=await Promise.all(jobs.map(job=>job()));if(results.some(r=>r.isError))throw new Error();notify('info','Données actualisées.')}catch{notify('error','Impossible d’actualiser les données.')}}}
