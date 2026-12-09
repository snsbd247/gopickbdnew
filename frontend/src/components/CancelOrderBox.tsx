import { useMutation } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useLang } from '../hooks/useLang'
import { accountApi, ApiError, type Tracking } from '../lib/api'

const REASONS = ['changed_mind', 'ordered_by_mistake', 'better_price', 'delivery_time', 'change_order', 'other'] as const

/**
 * কাস্টমারের নিজে অর্ডার বাতিল (কনফার্মের আগে) — কারণ বাধ্যতামূলক।
 * গেস্ট হলে অর্ডারের মোবাইল নম্বর দিতে হয়; অ্যাকাউন্ট থেকে হলে লাগে না।
 */
export default function CancelOrderBox({ orderNo, guest, defaultPhone = '', initialOpen = false, onDone }: {
  orderNo: string
  guest: boolean
  defaultPhone?: string
  initialOpen?: boolean
  onDone: (data: Tracking) => void
}) {
  const { t } = useTranslation()
  const lang = useLang()
  const [open, setOpen] = useState(initialOpen)
  const [reason, setReason] = useState('')
  const [note, setNote] = useState('')
  const [phone, setPhone] = useState(defaultPhone)

  const m = useMutation({
    mutationFn: () => {
      const body = { reason, note: note.trim() || undefined, ...(guest ? { phone: phone.trim() } : {}) }
      return guest ? accountApi.cancelGuest(orderNo, body, lang) : accountApi.cancelMine(orderNo, body, lang)
    },
    onSuccess: (r) => onDone(r.data),
  })
  const err = m.error instanceof ApiError ? Object.values(m.error.errors)[0]?.[0] ?? m.error.message : m.error ? t('common.error') : null
  const input = 'w-full rounded-xl border border-line-strong bg-white px-4 outline-none focus:border-brand'

  if (!open) {
    return (
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line p-4">
        <p className="text-sm text-muted">{t('cancel.hint')}</p>
        <button type="button" onClick={() => setOpen(true)} className="btn-pill-outline py-2 text-hero">
          {t('cancel.button')}
        </button>
      </div>
    )
  }

  return (
    <form
      onSubmit={(e: FormEvent) => { e.preventDefault(); m.mutate() }}
      className="flex flex-col gap-3 rounded-2xl border border-hero/30 bg-[#FFF7F6] p-5"
    >
      <h2 className="text-lg font-bold">{t('cancel.title_order', { no: orderNo })}</h2>
      <fieldset className="flex flex-col gap-2">
        <legend className="mb-1 font-semibold">{t('cancel.reason_label')}</legend>
        {REASONS.map((r) => (
          <label key={r} className="flex items-center gap-2.5">
            <input type="radio" name={`reason-${orderNo}`} value={r} required checked={reason === r} onChange={() => setReason(r)} className="h-4.5 w-4.5 accent-brand" />
            {t(`cancel.reasons.${r}`)}
          </label>
        ))}
      </fieldset>
      <label className="flex flex-col gap-1.5 font-semibold">
        {t('cancel.note')}{reason === 'other' && <span className="text-xs font-normal text-hero"> {t('cancel.note_required')}</span>}
        <textarea rows={2} maxLength={500} required={reason === 'other'} value={note} onChange={(e) => setNote(e.target.value)} className={`${input} py-2.5 font-normal`} />
      </label>
      {guest && (
        <label className="flex flex-col gap-1.5 font-semibold">
          {t('cancel.phone')}
          <input required type="tel" inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="01XXXXXXXXX" className={`${input} h-12 font-normal`} />
        </label>
      )}
      {err && <p role="alert" className="text-sm text-hero">{err}</p>}
      <div className="flex flex-wrap gap-2">
        <button type="submit" disabled={m.isPending} className="btn-pill h-11 disabled:opacity-60">{t('cancel.confirm')}</button>
        <button type="button" onClick={() => setOpen(false)} className="btn-pill-outline h-11">{t('cancel.keep')}</button>
      </div>
    </form>
  )
}
