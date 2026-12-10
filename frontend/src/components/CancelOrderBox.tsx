import { useMutation } from '@tanstack/react-query'
import { useEffect, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useLang } from '../hooks/useLang'
import { accountApi, ApiError, type Tracking } from '../lib/api'

const REASONS = ['changed_mind', 'ordered_by_mistake', 'better_price', 'delivery_time', 'change_order', 'other'] as const

/**
 * কাস্টমারের নিজে অর্ডার বাতিল (কনফার্মের আগে) — কারণ বাধ্যতামূলক।
 * গেস্ট হলে অর্ডারের মোবাইল নম্বর দিতে হয়; অ্যাকাউন্ট থেকে হলে লাগে না।
 * নিরাপত্তা: ধাপ ১-এ অর্ডারের মোবাইল নম্বরে OTP যায়, ধাপ ২-এ সেই কোড দিলে তবেই বাতিল।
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
  const [otp, setOtp] = useState('')
  const [sentTo, setSentTo] = useState<string | null>(null)
  const [wait, setWait] = useState(0)

  useEffect(() => {
    if (wait <= 0) return
    const id = setTimeout(() => setWait(wait - 1), 1000)
    return () => clearTimeout(id)
  }, [wait])

  const send = useMutation({
    mutationFn: () => (guest ? accountApi.cancelGuestOtp(orderNo, phone.trim(), lang) : accountApi.cancelMineOtp(orderNo, lang)),
    onSuccess: (r) => {
      setSentTo(r.phone_hint)
      setWait(60)
      if (r.debug_code) setOtp(r.debug_code)
    },
  })
  const m = useMutation({
    mutationFn: () => {
      const body = { reason, note: note.trim() || undefined, otp: otp.trim(), ...(guest ? { phone: phone.trim() } : {}) }
      return guest ? accountApi.cancelGuest(orderNo, body, lang) : accountApi.cancelMine(orderNo, body, lang)
    },
    onSuccess: (r) => onDone(r.data),
  })
  const error = m.error ?? send.error
  const err = error instanceof ApiError ? Object.values(error.errors)[0]?.[0] ?? error.message : error ? t('common.error') : null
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
      onSubmit={(e: FormEvent) => { e.preventDefault(); if (sentTo) m.mutate(); else send.mutate() }}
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
          <input required type="tel" inputMode="tel" readOnly={!!sentTo} value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="01XXXXXXXXX" className={`${input} h-12 font-normal read-only:bg-pink-25`} />
        </label>
      )}
      {sentTo ? (
        <div className="flex flex-col gap-2">
          <p className="text-sm text-muted" aria-live="polite">{t('cancel.otp_sent', { phone: sentTo })}</p>
          <label className="flex flex-col gap-1.5 font-semibold">
            {t('cancel.otp_label')}
            <input required autoFocus type="text" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6}
              value={otp} onChange={(e) => setOtp(e.target.value.replace(/\D/g, ''))} placeholder="••••••"
              className={`${input} h-12 max-w-48 text-center text-lg font-bold tracking-[0.4em]`} />
          </label>
          <button type="button" disabled={wait > 0 || send.isPending} onClick={() => send.mutate()}
            className="self-start text-sm font-semibold text-brand underline-offset-2 hover:underline disabled:text-muted disabled:no-underline">
            {wait > 0 ? t('cancel.resend_in', { s: wait }) : t('cancel.resend')}
          </button>
        </div>
      ) : (
        <p className="text-xs text-muted">{t('cancel.otp_why')}</p>
      )}
      {err && <p role="alert" className="text-sm text-hero">{err}</p>}
      <div className="flex flex-wrap gap-2">
        {sentTo
          ? <button type="submit" disabled={m.isPending} className="btn-pill h-11 disabled:opacity-60">{t('cancel.confirm')}</button>
          : <button type="submit" disabled={send.isPending} className="btn-pill h-11 disabled:opacity-60">{t('cancel.send_code')}</button>}
        <button type="button" onClick={() => setOpen(false)} className="btn-pill-outline h-11">{t('cancel.keep')}</button>
      </div>
    </form>
  )
}
