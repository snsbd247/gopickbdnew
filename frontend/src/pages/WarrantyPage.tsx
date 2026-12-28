import { useMutation } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
import { useDocumentTitle } from '../hooks/useDocumentTitle'
import { useLang } from '../hooks/useLang'
import { useSite } from '../hooks/useSite'
import { api, ApiError } from '../lib/api'
import NotFoundPage from './NotFoundPage'

/** /warranty — সিরিয়াল নম্বর দিয়ে ওয়ারেন্টি দেখা (মডিউল serials; কাস্টমারের তথ্য দেখায় না) */
export default function WarrantyPage() {
  const { t, i18n } = useTranslation()
  useDocumentTitle(t('warranty.title'))
  const lang = useLang()
  const { data: site } = useSite()
  const [params] = useSearchParams()
  const [code, setCode] = useState(params.get('serial') ?? '')
  const check = useMutation({ mutationFn: (c: string) => api.warranty(lang, c) })

  if (site && !site.warranty_check) return <NotFoundPage />

  const submit = (e: FormEvent) => {
    e.preventDefault()
    if (code.trim()) check.mutate(code.trim())
  }
  const date = (d: string | null) => (d ? new Date(d).toLocaleDateString(i18n.language === 'bn' ? 'bn-BD' : 'en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—')
  const err = check.error instanceof ApiError ? Object.values(check.error.errors)[0]?.[0] ?? check.error.message : check.error ? t('common.error') : null
  const w = check.data?.data
  const tone = w?.state === 'active' ? 'bg-green-50 text-green-800 border-green-200' : w?.state === 'expired' ? 'bg-red-50 text-red-800 border-red-200' : 'bg-pink-50 text-ink border-line'

  return (
    <div className="container-x max-w-xl py-10">
      <h1 className="heading text-3xl">{t('warranty.title')}</h1>
      <p className="mt-2 text-muted">{t('warranty.subtitle')}</p>
      <form onSubmit={submit} className="mt-5 flex flex-col gap-3 rounded-2xl bg-pink-50 p-5">
        <label className="flex flex-col gap-1.5 font-semibold">
          {t('warranty.label')}
          <input
            required
            minLength={3}
            maxLength={100}
            value={code}
            onChange={(e) => setCode(e.target.value)}
            placeholder={t('warranty.ph')}
            autoComplete="off"
            className="h-12 w-full rounded-xl border border-line-strong bg-white px-4 font-normal outline-none focus:border-brand"
          />
        </label>
        {err && <p role="alert" className="text-sm text-hero">{err}</p>}
        <button type="submit" disabled={check.isPending} className="btn-pill h-12 disabled:opacity-60">
          {t('warranty.submit')} →
        </button>
      </form>
      {site?.repair_check && <a href="/repair" className="mt-4 inline-block font-semibold text-brand underline">{t('warranty.repair_link')}</a>}

      {w && (
        <div className={`mt-6 rounded-2xl border p-5 ${tone}`} aria-live="polite">
          <p className="text-sm opacity-80">S/N {w.serial}</p>
          <p className="mt-1 text-lg font-bold">{w.product}</p>
          <p className="mt-3 text-xl font-bold">
            {w.state === 'active' && t('warranty.active', { date: date(w.warranty_until), days: w.days_left })}
            {w.state === 'expired' && t('warranty.expired', { date: date(w.warranty_until) })}
            {w.state === 'not_started' && t('warranty.not_started', { months: w.warranty_months })}
            {w.state === 'none' && t('warranty.none')}
          </p>
          <dl className="mt-3 grid grid-cols-2 gap-2 text-sm">
            <dt className="opacity-75">{t('warranty.sold_on')}</dt>
            <dd className="font-semibold">{date(w.sold_on)}</dd>
            {w.warranty_months ? (
              <>
                <dt className="opacity-75">{t('warranty.period')}</dt>
                <dd className="font-semibold">{t('warranty.months', { count: w.warranty_months })}</dd>
              </>
            ) : null}
          </dl>
          {w.claim && <p className="mt-3 rounded-xl bg-white/70 p-3 text-sm">{t('warranty.claim', { no: w.claim.no, status: t(`warranty.claim_status.${w.claim.status}`) })}</p>}
        </div>
      )}
    </div>
  )
}
