import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useLang } from '../hooks/useLang'
import { accountApi, ApiError, type ReturnInfo } from '../lib/api'
import { formatPrice } from '../lib/format'
import { qText } from '../lib/qty'

/** অ্যাকাউন্টের অর্ডার পাতায় রিটার্ন (ফেজ ১২): আগের অনুরোধ + নতুন অনুরোধের ফর্ম */
export default function ReturnBox({ orderNo, info }: { orderNo: string; info: ReturnInfo }) {
  const { t } = useTranslation()
  const lang = useLang()
  const qc = useQueryClient()
  const [open, setOpen] = useState(false)
  const [qty, setQty] = useState<Record<number, number>>({})
  const [reason, setReason] = useState('')
  const [note, setNote] = useState('')
  const [photos, setPhotos] = useState<File[]>([])
  const [error, setError] = useState<string | null>(null)
  const [done, setDone] = useState(false)

  const send = useMutation({
    mutationFn: (f: FormData) => accountApi.requestReturn(orderNo, f),
    onSuccess: () => {
      setDone(true)
      setOpen(false)
      void qc.invalidateQueries({ queryKey: ['account', 'order', orderNo] })
    },
    onError: (e) => setError(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : String(e)),
  })

  if (!info.can_return && info.returns.length === 0) return null

  const submit = (e: FormEvent) => {
    e.preventDefault()
    setError(null)
    const chosen = Object.entries(qty).filter(([, q]) => q > 0)
    if (chosen.length === 0) {
      setError(t('returns.pick_one'))
      return
    }
    const f = new FormData()
    chosen.forEach(([id, q], i) => {
      f.append(`items[${i}][order_item_id]`, id)
      f.append(`items[${i}][qty]`, String(q))
    })
    f.append('reason', reason)
    if (note) f.append('note', note)
    photos.slice(0, 3).forEach((p) => f.append('photos[]', p))
    send.mutate(f)
  }

  const reasons = info.return_reasons ?? ['damaged', 'wrong_item', 'not_as_described', 'quality', 'changed_mind', 'other']

  return (
    <section className="flex flex-col gap-4 rounded-2xl border border-line p-5" aria-labelledby="returns-title">
      <h2 id="returns-title" className="heading text-xl">{t('returns.title')}</h2>

      {info.returns.map((r) => (
        <div key={r.return_no} className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-pink-25 p-3 text-sm">
          <div>
            <b className="font-mono">{r.return_no}</b> · {r.items.map((i) => `${i.name} × ${qText(i.qty)}`).join(', ')}
          </div>
          <div className="flex items-center gap-3">
            <span className="rounded-full bg-white px-3 py-1 font-semibold text-brand">{t(`returns.status.${r.status}`, r.status)}</span>
            {r.status === 'completed' && r.refund_amount > 0 && <span>{t('returns.refund')}: {formatPrice(r.refund_amount, lang)}</span>}
          </div>
        </div>
      ))}

      {done && <p role="status" className="rounded-xl bg-[#DDF1E4] p-3 text-sm text-[#14663A]">{t('returns.sent')}</p>}

      {info.can_return && !open && (
        <div className="flex flex-wrap items-center gap-3">
          <button type="button" onClick={() => setOpen(true)} className="btn-pill-outline py-2.5">{t('returns.request')}</button>
          {info.return_window_days ? <span className="text-sm text-muted">{t('returns.window', { n: info.return_window_days })}</span> : null}
        </div>
      )}

      {info.can_return && open && (
        <form onSubmit={submit} className="flex flex-col gap-4">
          <fieldset className="flex flex-col gap-2">
            <legend className="mb-1 font-semibold">{t('returns.which')}</legend>
            {info.returnable.map((i) => (
              <label key={i.order_item_id} className="flex items-center justify-between gap-3 rounded-lg border border-line p-3 text-sm">
                <span>{i.name}{i.variant ? ` — ${i.variant}` : ''}</span>
                <span className="flex items-center gap-2">
                  {t('returns.qty')}
                  {Number.isInteger(Number(i.max_qty)) ? (
                    <select
                      value={qty[i.order_item_id] ?? 0}
                      onChange={(e) => setQty({ ...qty, [i.order_item_id]: Number(e.target.value) })}
                      className="h-10 rounded-lg border border-line-strong px-2"
                    >
                      {Array.from({ length: Number(i.max_qty) + 1 }, (_, n) => <option key={n} value={n}>{n}</option>)}
                    </select>
                  ) : (
                    // ওজনের পণ্য (0.75 kg): দশমিক লেখা যায়
                    <input
                      type="number"
                      inputMode="decimal"
                      min={0}
                      max={i.max_qty}
                      step="0.001"
                      value={qty[i.order_item_id] ?? ''}
                      placeholder={`0 – ${qText(i.max_qty)}`}
                      onChange={(e) => setQty({ ...qty, [i.order_item_id]: Math.min(Number(i.max_qty), Math.max(0, Number(e.target.value))) })}
                      className="h-10 w-28 rounded-lg border border-line-strong px-2"
                    />
                  )}
                </span>
              </label>
            ))}
          </fieldset>
          <label className="flex flex-col gap-1 text-sm font-semibold">
            {t('returns.reason')}
            <select required value={reason} onChange={(e) => setReason(e.target.value)} className="h-11 rounded-lg border border-line-strong px-3 font-normal">
              <option value="" disabled>—</option>
              {reasons.map((r) => <option key={r} value={r}>{t(`returns.reasons.${r}`, r)}</option>)}
            </select>
          </label>
          <label className="flex flex-col gap-1 text-sm font-semibold">
            {t('returns.note')}
            <textarea value={note} onChange={(e) => setNote(e.target.value)} maxLength={1000} rows={3} className="rounded-lg border border-line-strong p-3 font-normal" />
          </label>
          <label className="flex flex-col gap-1 text-sm font-semibold">
            {t('returns.photos')}
            <input type="file" accept="image/*" multiple onChange={(e) => setPhotos(Array.from(e.target.files ?? []).slice(0, 3))} className="text-sm font-normal" />
          </label>
          {error && <p role="alert" className="text-sm text-hero">{error}</p>}
          <div className="flex gap-3">
            <button type="submit" disabled={send.isPending} className="btn-pill py-2.5 disabled:opacity-60">{send.isPending ? t('returns.sending') : t('returns.submit')}</button>
            <button type="button" onClick={() => setOpen(false)} className="btn-pill-outline py-2.5">{t('returns.cancel')}</button>
          </div>
        </form>
      )}
    </section>
  )
}
