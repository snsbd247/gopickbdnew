import { useMutation, useQuery } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useParams, useSearchParams } from 'react-router-dom'
import { ErrorState, Loading } from '../components/States'
import TrackingView from '../components/TrackingView'
import { useLang } from '../hooks/useLang'
import { accountApi, ApiError } from '../lib/api'

/** /track-order (নম্বর + মোবাইল) আর /track/:orderNo?t= (মেসেজের লিংক) */
export default function TrackPage() {
  const { t } = useTranslation()
  const lang = useLang()
  const { orderNo } = useParams()
  const [params] = useSearchParams()
  const token = params.get('t')
  const [no, setNo] = useState(params.get('order') ?? '')
  const [phone, setPhone] = useState('')

  const signed = useQuery({
    queryKey: ['track', orderNo, token, lang],
    queryFn: () => accountApi.trackSigned(orderNo!, token!, lang),
    enabled: !!orderNo && !!token,
    retry: false,
  })
  const lookup = useMutation({ mutationFn: () => accountApi.track(no.trim(), phone.trim(), lang) })

  const submit = (e: FormEvent) => {
    e.preventDefault()
    lookup.mutate()
  }

  const data = signed.data?.data ?? lookup.data?.data
  const lookupErr = lookup.error instanceof ApiError ? Object.values(lookup.error.errors)[0]?.[0] ?? t('common.error') : null
  const input = 'h-12 w-full rounded-xl border border-line-strong bg-white px-4 outline-none focus:border-brand'

  return (
    <div className="container-x max-w-xl py-10">
      <h1 className="heading text-3xl">{t('track.title')}</h1>
      {!orderNo && (
        <form onSubmit={submit} className="mt-5 flex flex-col gap-3 rounded-2xl bg-pink-50 p-5">
          <p className="text-sm text-muted">{t('track.subtitle')}</p>
          <label className="flex flex-col gap-1.5 font-semibold">
            {t('track.order_no')}
            <input required value={no} onChange={(e) => setNo(e.target.value)} placeholder="NR-261201-0001" className={`${input} font-normal uppercase`} />
          </label>
          <label className="flex flex-col gap-1.5 font-semibold">
            {t('track.phone')}
            <input required type="tel" inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="01XXXXXXXXX" className={`${input} font-normal`} />
          </label>
          {lookupErr && <p role="alert" className="text-sm text-hero">{lookupErr}</p>}
          <button type="submit" disabled={lookup.isPending} className="btn-pill h-12 disabled:opacity-60">
            {t('track.submit')} →
          </button>
        </form>
      )}
      <div className="mt-6">
        {signed.isLoading && <Loading />}
        {signed.isError && <ErrorState />}
        {data && <TrackingView data={data} />}
      </div>
    </div>
  )
}
