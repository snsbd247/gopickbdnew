import { useMutation, useQuery } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useParams, useSearchParams } from 'react-router-dom'
import CancelOrderBox from '../components/CancelOrderBox'
import { ErrorState, Loading } from '../components/States'
import TrackingView from '../components/TrackingView'
import { useDocumentTitle } from '../hooks/useDocumentTitle'
import { useLang } from '../hooks/useLang'
import { accountApi, ApiError, type Tracking } from '../lib/api'

/**
 * /track-order — অর্ডার নম্বর + সেই অর্ডারের মোবাইল নম্বর (দুটোই মিলতে হবে)
 * /cancel-order — একই খোঁজা, বাতিলের ফর্ম খোলা অবস্থায়
 * /track/:orderNo?t= — মেসেজের সই করা লিংক
 */
export default function TrackPage({ mode = 'track' }: { mode?: 'track' | 'cancel' }) {
  const { t } = useTranslation()
  useDocumentTitle(mode === 'cancel' ? t('cancel.page_title') : t('track.title'))
  const lang = useLang()
  const { orderNo } = useParams()
  const [params] = useSearchParams()
  const token = params.get('t')
  const [q, setQ] = useState(params.get('order') ?? '')
  const [phone, setPhone] = useState('')
  const [results, setResults] = useState<Tracking[] | null>(null)
  const [searched, setSearched] = useState('')
  const [done, setDone] = useState<string | null>(null)

  const signed = useQuery({
    queryKey: ['track', orderNo, token, lang],
    queryFn: () => accountApi.trackSigned(orderNo!, token!, lang),
    enabled: !!orderNo && !!token,
    retry: false,
  })
  const lookup = useMutation({
    mutationFn: (v: { q: string; phone: string }) => accountApi.search(v.q, v.phone, lang),
    onSuccess: (r, v) => { setResults(r.data); setSearched(v.phone); setDone(null) },
    onError: () => setResults(null),
  })

  const submit = (e: FormEvent) => {
    e.preventDefault()
    if (q.trim() && phone.trim()) lookup.mutate({ q: q.trim(), phone: phone.trim() })
  }

  const replace = (data: Tracking) => {
    setResults((list) => list?.map((o) => (o.order_no === data.order_no ? data : o)) ?? [data])
    setDone(data.order_no)
  }

  const lookupErr = lookup.error instanceof ApiError ? Object.values(lookup.error.errors)[0]?.[0] ?? t('common.error') : lookup.error ? t('common.error') : null
  const input = 'h-12 w-full rounded-xl border border-line-strong bg-white px-4 outline-none focus:border-brand'
  const cancelMode = mode === 'cancel'

  return (
    <div className="container-x max-w-xl py-10">
      <h1 className="heading text-3xl">{cancelMode ? t('cancel.page_title') : t('track.title')}</h1>
      {!orderNo && (
        <form onSubmit={submit} className="mt-5 flex flex-col gap-3 rounded-2xl bg-pink-50 p-5">
          <label className="flex flex-col gap-1.5 font-semibold">
            {t('track.q_label')}
            <input
              required
              value={q}
              onChange={(e) => setQ(e.target.value)}
              placeholder={t('track.q_ph')}
              autoComplete="off"
              className={`${input} font-normal`}
            />
          </label>
          <label className="flex flex-col gap-1.5 font-semibold">
            {t('track.phone_label')}
            <input
              required
              type="tel"
              inputMode="tel"
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              placeholder={t('track.phone_ph')}
              autoComplete="tel"
              className={`${input} font-normal`}
            />
          </label>
          {cancelMode && <p className="text-sm text-muted">{t('cancel.subtitle')}</p>}
          {lookupErr && <p role="alert" className="text-sm text-hero">{lookupErr}</p>}
          <button type="submit" disabled={lookup.isPending} className="btn-pill h-12 disabled:opacity-60">
            {t('track.submit')} →
          </button>
        </form>
      )}
      <div className="mt-6 flex flex-col gap-6">
        {signed.isLoading && <Loading />}
        {signed.isError && <ErrorState />}
        {signed.data?.data && <TrackingView data={signed.data.data} />}
        {signed.data?.data.can_cancel && (
          <CancelOrderBox orderNo={signed.data.data.order_no} guest onDone={() => void signed.refetch()} />
        )}
        {results && results.length > 1 && <p className="font-semibold">{t('track.results_n', { n: results.length })}</p>}
        {results?.map((o) => (
          <div key={o.order_no} className="flex flex-col gap-3">
            {done === o.order_no && <p role="status" className="rounded-xl bg-[#E3F5EA] p-3 font-semibold text-[#1E7B45]">{t('cancel.done')}</p>}
            <TrackingView data={o} />
            {o.can_cancel && (
              <CancelOrderBox
                orderNo={o.order_no}
                guest
                defaultPhone={searched}
                initialOpen={cancelMode && results.length === 1}
                onDone={replace}
              />
            )}
          </div>
        ))}
      </div>
    </div>
  )
}
