import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'

/** Flash sale-এর বাকি সময় (মডিউল offers) — দিন/ঘণ্টা:মিনিট:সেকেন্ড, শেষ হলে কিছু দেখায় না */
export default function Countdown({ to, className = '' }: { to: string | null | undefined; className?: string }) {
  const { t } = useTranslation()
  const end = to ? new Date(to).getTime() : 0
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => {
    if (!end) return
    const id = window.setInterval(() => setNow(Date.now()), 1000)
    return () => window.clearInterval(id)
  }, [end])
  const left = Math.max(0, Math.floor((end - now) / 1000))
  if (!end || left <= 0) return null
  const d = Math.floor(left / 86400)
  const pad = (n: number) => String(n).padStart(2, '0')
  const hms = `${pad(Math.floor((left % 86400) / 3600))}:${pad(Math.floor((left % 3600) / 60))}:${pad(left % 60)}`
  return (
    <span className={`inline-flex items-center gap-1 font-mono font-bold tabular-nums ${className}`} aria-label={t('offers.ends_in')}>
      {d > 0 ? `${t('offers.days', { count: d })} ` : ''}{hms}
    </span>
  )
}
