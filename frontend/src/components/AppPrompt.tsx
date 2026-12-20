import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useAuth } from '../context/AuthContext'
import { useLang } from '../hooks/useLang'
import { useSite } from '../hooks/useSite'
import { api } from '../lib/api'

/**
 * Customer app (PWA, v1.31.0): "অ্যাপ ইনস্টল" বার (Android/Chrome-এ এক ট্যাপ, iPhone-এ নির্দেশনা) আর
 * অ্যাকাউন্টের নোটিফিকেশন সুইচ। মডিউল বন্ধ থাকলে bootstrap-এ app = null, কিছুই দেখায় না।
 */
interface InstallEvent extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

const DISMISS_KEY = 'app_prompt_dismissed'

function standalone(): boolean {
  return window.matchMedia?.('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true
}

function isIos(): boolean {
  return /iphone|ipad|ipod/i.test(navigator.userAgent) && !/crios|fxios/i.test(navigator.userAgent)
}

function keyToBytes(b64: string): Uint8Array<ArrayBuffer> {
  const pad = '='.repeat((4 - (b64.length % 4)) % 4)
  const raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'))
  const out = new Uint8Array(new ArrayBuffer(raw.length))
  for (let i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i)
  return out
}

function pushSupported(): boolean {
  return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window
}

/** স্টোরের নিচে ছোট বার — একবার বন্ধ করলে ৩০ দিন আর দেখায় না */
export function InstallBar() {
  const { t } = useTranslation()
  const { data } = useSite()
  const lang = useLang()
  const { user } = useAuth()
  const [evt, setEvt] = useState<InstallEvent | null>(null)
  const [ios] = useState(() => isIos() && !standalone())
  const [hidden, setHidden] = useState(() => {
    const d = Number(localStorage.getItem(DISMISS_KEY) || 0)
    return Date.now() - d < 30 * 86400_000
  })
  const on = !!data?.app

  useEffect(() => {
    if (!on || standalone()) return
    const h = (e: Event) => {
      e.preventDefault()
      setEvt(e as InstallEvent)
    }
    window.addEventListener('beforeinstallprompt', h)
    return () => window.removeEventListener('beforeinstallprompt', h)
  }, [on])

  // লগইন করলে আগের অনুমতি নিজের অ্যাকাউন্টে বাঁধা (অর্ডারের খবর পেতে)
  useEffect(() => {
    if (!on || !user || !pushSupported() || Notification.permission !== 'granted') return
    void navigator.serviceWorker.getRegistration('/').then(async (reg) => {
      const sub = await reg?.pushManager.getSubscription()
      if (sub) await api.pushSubscribe(lang, sub.toJSON()).catch(() => undefined)
    })
  }, [on, user, lang])

  if (!on || hidden || (!evt && !ios)) return null
  const close = () => {
    localStorage.setItem(DISMISS_KEY, String(Date.now()))
    setHidden(true)
  }
  const install = async () => {
    if (!evt) return
    await evt.prompt()
    await evt.userChoice.catch(() => undefined)
    setEvt(null)
    close()
  }

  return (
    <div role="region" aria-label={t('app.install')} className="fixed inset-x-3 bottom-3 z-50 mx-auto flex max-w-md items-center gap-3 rounded-2xl border border-line bg-white p-3 shadow-lg sm:bottom-5">
      <img src="/pwa-icon-192.png" alt="" width={44} height={44} className="h-11 w-11 shrink-0 rounded-xl" />
      <div className="min-w-0 flex-1 text-sm">
        <p className="font-semibold text-ink">{t('app.install_title', { name: data?.brand.name ?? '' })}</p>
        <p className="text-muted">{evt ? t('app.install_text') : t('app.ios_hint')}</p>
      </div>
      {evt && <button type="button" onClick={() => void install()} className="btn-pill shrink-0 px-4 py-2 text-sm">{t('app.install')}</button>}
      <button type="button" onClick={close} aria-label={t('app.close')} className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xl text-muted hover:bg-pink-50">×</button>
    </div>
  )
}

/** অ্যাকাউন্টে: নোটিফিকেশন চালু/বন্ধ */
export function NotificationSwitch() {
  const { t } = useTranslation()
  const { data } = useSite()
  const lang = useLang()
  const key = data?.app?.push_key
  const [state, setState] = useState<'loading' | 'on' | 'off' | 'blocked' | 'unsupported'>(() =>
    !pushSupported() ? 'unsupported' : Notification.permission === 'denied' ? 'blocked' : 'loading')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState<string | null>(null)

  useEffect(() => {
    if (!data?.app || state !== 'loading') return
    void navigator.serviceWorker.getRegistration('/').then(async (reg) => {
      setState((await reg?.pushManager.getSubscription()) ? 'on' : 'off')
    })
  }, [data?.app, state])

  if (!data?.app) return null
  const shown = !key && state !== 'blocked' ? 'unsupported' : state

  const turnOn = async () => {
    setBusy(true)
    setErr(null)
    try {
      const perm = await Notification.requestPermission()
      if (perm !== 'granted') {
        setState(perm === 'denied' ? 'blocked' : 'off')
        return
      }
      const reg = (await navigator.serviceWorker.getRegistration('/')) ?? (await navigator.serviceWorker.register('/sw.js', { scope: '/' }))
      await navigator.serviceWorker.ready
      const sub = (await reg.pushManager.getSubscription()) ?? (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyToBytes(key!) }))
      await api.pushSubscribe(lang, sub.toJSON())
      setState('on')
    } catch {
      setErr(t('app.push_failed'))
    } finally {
      setBusy(false)
    }
  }
  const turnOff = async () => {
    setBusy(true)
    try {
      const reg = await navigator.serviceWorker.getRegistration('/')
      const sub = await reg?.pushManager.getSubscription()
      if (sub) {
        await api.pushUnsubscribe(sub.endpoint).catch(() => undefined)
        await sub.unsubscribe()
      }
      setState('off')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="mt-8 max-w-md rounded-2xl border border-line p-5">
      <h2 className="mb-1 text-lg font-semibold">{t('app.notifications')}</h2>
      <p className="mb-4 text-sm text-muted">{t('app.notifications_text')}</p>
      {shown === 'unsupported' && <p className="text-sm text-muted">{t('app.unsupported')}</p>}
      {shown === 'blocked' && <p className="text-sm text-hero">{t('app.blocked')}</p>}
      {shown === 'on' && (
        <div className="flex flex-wrap items-center gap-3">
          <span className="text-sm font-semibold text-[#14663A]">✓ {t('app.on')}</span>
          <button type="button" disabled={busy} onClick={() => void turnOff()} className="rounded-full border border-line-strong px-4 py-2 text-sm hover:bg-pink-50">{t('app.turn_off')}</button>
        </div>
      )}
      {shown === 'off' && <button type="button" disabled={busy} onClick={() => void turnOn()} className="btn-pill">{t('app.turn_on')}</button>}
      {err && <p role="alert" className="mt-2 text-sm text-hero">{err}</p>}
    </div>
  )
}
