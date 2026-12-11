import { useEffect, useRef, useState } from 'react'
import { ApiError, getSession, reportActivity } from '../api/auth'

export function useSessionActivity(userId: number | null, onExpire: () => void) {
  const [remaining, setRemaining] = useState<number | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const renew = useRef<() => void>(() => {})
  useEffect(() => {
    if (userId === null) return
    let stopped = false, pending = false, deadline = 0, lastSignal = -Infinity
    let warned = false
    const channel = typeof BroadcastChannel !== 'undefined' ? new BroadcastChannel('sce-session-v1') : null
    const expire = () => { if (!stopped) { stopped = true; onExpire() } }
    async function sync(activity = false) {
      if (stopped || pending) return
      pending = true
      if (activity) { lastSignal = performance.now(); setBusy(true) }
      const start = performance.now()
      try {
        const status = await (activity ? reportActivity() : getSession())
        if (stopped) return
        deadline = start + status.remainingSeconds * 1000
        const left = Math.max(0, Math.ceil((deadline-performance.now())/1000))
        warned = left <= 60
        setRemaining(left); setError('')
        if (activity) channel?.postMessage({type:'activity', userId})
      } catch (e) {
        if (stopped) return
        if (e instanceof ApiError && e.status === 401) expire()
        else setError('Vérification de session impossible. Réessayez.')
      } finally { pending = false; if (!stopped) setBusy(false) }
    }
    const interact = (event: Event) => {
      if (!event.isTrusted || document.visibilityState !== 'visible' || warned || !deadline) return
      if (performance.now()-lastSignal >= 30000) void sync(true)
    }
    const visible = () => { if (document.visibilityState === 'visible') void sync() }
    const events = ['pointerdown','keydown','wheel','touchstart','input']
    events.forEach(name => window.addEventListener(name,interact,{passive:true}))
    document.addEventListener('visibilitychange',visible)
    if (channel) channel.onmessage = (event) => { if (event.data?.userId === userId && event.data?.type === 'activity') void sync() }
    renew.current = () => { void sync(true) }
    const timer = window.setInterval(() => {
      if (stopped) return
      if (!deadline) return
      const left = Math.max(0, Math.ceil((deadline-performance.now())/1000))
      warned = left <= 60
      setRemaining(left)
      // Read-only checks recover missed cross-tab signals and never renew the session.
      if (left === 0 && !pending) { void sync() }
    },1000)
    const poll = window.setInterval(() => { void sync() },30000)
    void sync()
    return () => {
      stopped = true; renew.current = () => {}; channel?.close()
      window.clearInterval(timer); window.clearInterval(poll)
      events.forEach(name => window.removeEventListener(name,interact))
      document.removeEventListener('visibilitychange',visible)
    }
  },[userId,onExpire])
  return {remaining: userId === null ? null : remaining, error: userId === null ? '' : error, busy: userId !== null && busy, renew: () => renew.current()}
}
