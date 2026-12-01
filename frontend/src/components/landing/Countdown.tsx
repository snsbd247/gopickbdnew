import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useLang } from '../../hooks/useLang'
import { toLocaleDigits } from '../../lib/format'
import type { Lang } from '../../lib/types'

function parts(target: number) {
  const ms = Math.max(0, target - Date.now())
  return {
    done: ms <= 0,
    d: Math.floor(ms / 86_400_000),
    h: Math.floor((ms / 3_600_000) % 24),
    m: Math.floor((ms / 60_000) % 60),
    s: Math.floor((ms / 1000) % 60),
  }
}

function useCountdown(endsAt: string | null) {
  const target = endsAt ? new Date(endsAt).getTime() : 0
  const [p, setP] = useState(() => parts(target))
  useEffect(() => {
    if (!target) return
    const id = window.setInterval(() => setP(parts(target)), 1000)
    return () => window.clearInterval(id)
  }, [target])
  return target ? p : null
}

const pad = (n: number, lang: Lang) => toLocaleDigits(String(n).padStart(2, '0'), lang)

/** উপরের পাতলা বার: "অফার শেষ হতে বাকি: ০২ দিন ১৪ ঘণ্টা ৩৫ মিনিট" */
export function CountdownBar({ endsAt, lang }: { endsAt: string | null; lang: Lang }) {
  const { t } = useTranslation()
  const p = useCountdown(endsAt)
  if (!p || p.done) return null
  return (
    <div className="bg-brand px-3 py-2 text-center text-sm font-semibold text-white" role="timer" aria-live="off">
      🔥 {t('landing.offer_ends')}: {pad(p.d, lang)} {t('landing.days')} {pad(p.h, lang)} {t('landing.hours')} {pad(p.m, lang)} {t('landing.minutes')}
    </div>
  )
}

/** বড় কাউন্টডাউন সেকশন (বাক্স সহ) */
export function CountdownBlock({ title, endsAt }: { title?: string; endsAt: string | null }) {
  const { t } = useTranslation()
  const lang = useLang()
  const p = useCountdown(endsAt)
  if (!p || p.done) return null
  const box = (v: number, label: string) => (
    <div className="flex w-[70px] flex-col items-center rounded-xl bg-white py-2 shadow-sm">
      <span className="font-heading text-3xl leading-none font-extrabold text-brand">{pad(v, lang)}</span>
      <span className="mt-1 text-xs text-muted">{label}</span>
    </div>
  )
  return (
    <section className="bg-pink-50 px-4 py-6 text-center">
      {title && <h2 className="heading mb-4 text-xl">{title}</h2>}
      <div className="flex justify-center gap-2" role="timer" aria-live="off">
        {box(p.d, t('landing.days'))}
        {box(p.h, t('landing.hours'))}
        {box(p.m, t('landing.minutes'))}
        {box(p.s, t('landing.seconds'))}
      </div>
    </section>
  )
}
