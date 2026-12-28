import { useTranslation } from 'react-i18next'
import { useLang } from '../hooks/useLang'
import type { Tracking } from '../lib/api'
import { qText } from '../lib/qty'
import { formatPrice, toLocaleDigits } from '../lib/format'

function fmtDate(iso: string | null, lang: 'en' | 'bn'): string {
  if (!iso) return ''
  const d = new Date(iso)
  const s = d.toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true })
  return toLocaleDigits(s, lang)
}

/** অর্ডারের ধাপ (টাইমলাইন) + কুরিয়ার + আইটেম — ট্র্যাকিং পেজ আর অ্যাকাউন্ট দুই জায়গায় */
export default function TrackingView({ data }: { data: Tracking }) {
  const { t } = useTranslation()
  const lang = useLang()

  return (
    <div className="flex flex-col gap-5 rounded-2xl border border-line p-5 shadow-[0_2px_8px_color-mix(in_srgb,var(--color-brand)_6%,transparent)]">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <div className="text-sm text-muted">{t('track.order_no')}</div>
          <div className="text-lg font-bold">{data.order_no}</div>
        </div>
        <span className="rounded-full bg-pink-50 px-3 py-1 text-sm font-bold text-brand">
          {data.is_closed ? (data.status === 'returned' ? t('track.returned') : t('track.cancelled')) : t(`track.status_${data.steps.find((s) => s.current)?.status ?? 'pending'}`)}
        </span>
      </div>

      {data.is_closed ? (
        <p role="status" className="rounded-xl bg-[#FDE4E2] p-3 font-semibold text-[#B3261E]">
          {data.status === 'returned' ? t('track.returned') : t('track.cancelled')}
        </p>
      ) : (
        <ol className="flex flex-col">
          {data.steps.map((s, i) => (
            <li key={s.status} className="flex gap-3.5">
              <div className="flex flex-col items-center">
                <span className={`h-4 w-4 shrink-0 rounded-full ${s.done ? 'bg-brand' : 'border-2 border-line-strong bg-white'} ${s.current ? 'ring-4 ring-pink-50' : ''}`} aria-hidden />
                {i < data.steps.length - 1 && <span className={`min-h-7 w-0.5 flex-1 ${data.steps[i + 1].done ? 'bg-brand' : 'bg-line-strong'}`} aria-hidden />}
              </div>
              <div className="flex flex-col pb-4">
                <span className={s.done ? 'font-semibold' : 'text-muted'}>{t(`track.status_${s.status}`)}</span>
                {s.done && s.at && <span className="text-xs text-muted">{fmtDate(s.at, lang)}</span>}
              </div>
            </li>
          ))}
        </ol>
      )}

      <div className="rounded-xl bg-pink-25 p-4 text-sm">
        {data.courier ? (
          <div className="flex flex-col gap-2">
            <div className="flex justify-between"><span className="text-muted">{t('track.courier')}</span><span className="font-semibold">{data.courier.name}</span></div>
            <div className="flex justify-between"><span className="text-muted">{t('track.tracking_code')}</span><span className="font-mono font-bold">{data.courier.tracking_code}</span></div>
            {data.courier.tracking_url && (
              <a href={data.courier.tracking_url} target="_blank" rel="noopener noreferrer" className="btn-pill-outline mt-1 py-2">
                {t('track.courier_site')} →
              </a>
            )}
          </div>
        ) : (
          <span className="text-muted">{t('track.courier_pending')}</span>
        )}
      </div>

      <div>
        <h3 className="mb-2 font-semibold">{t('track.items')}</h3>
        <ul className="flex flex-col gap-1.5 text-[15px]">
          {data.items.map((i, k) => (
            <li key={k} className="flex justify-between gap-3">
              <span>{i.name}{i.variant ? ` (${i.variant})` : ''} × {qText(i.qty)}</span>
              <span className="font-semibold">{formatPrice(i.line_total, lang)}</span>
            </li>
          ))}
        </ul>
        <div className="mt-2 flex justify-between border-t border-line pt-2 text-sm"><span>{t('checkout.delivery')}</span><span>{formatPrice(data.delivery_charge, lang)}</span></div>
        {data.discount > 0 && <div className="flex justify-between text-sm"><span>{t('checkout.discount')}</span><span>−{formatPrice(data.discount, lang)}</span></div>}
        <div className="mt-1 flex justify-between text-lg font-extrabold text-brand"><span>{t('track.total')}</span><span>{formatPrice(data.total, lang)}</span></div>
      </div>
    </div>
  )
}
