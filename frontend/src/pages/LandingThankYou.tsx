import { useQuery } from '@tanstack/react-query'
import { useEffect, useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import PaymentStatus from '../components/PaymentStatus'
import { ErrorState, Loading } from '../components/States'
import { api } from '../lib/api'
import { qText } from '../lib/qty'
import { formatPrice } from '../lib/format'
import { initAnalytics, purchase } from '../lib/analytics'
import { useSite } from '../hooks/useSite'
import { LandingShell } from './LandingPage'

export default function LandingThankYou() {
  const { slug = '' } = useParams()
  const [params] = useSearchParams()
  const orderNo = params.get('o') ?? ''
  const token = params.get('t') ?? ''
  const { t, i18n } = useTranslation()
  const fired = useRef(false)
  const site = useSite()

  const page = useQuery({ queryKey: ['landing', slug, null], queryFn: () => api.landing(slug) })
  const lang = page.data?.data.locale ?? 'en'
  const order = useQuery({
    queryKey: ['order-summary', orderNo, token, lang],
    queryFn: () => api.orderSummary(lang, orderNo, token),
    enabled: !!page.data,
  })

  useEffect(() => {
    if (page.data && i18n.language !== lang) void i18n.changeLanguage(lang)
  }, [page.data, lang, i18n])

  // Purchase ইভেন্ট একবারই (রিফ্রেশে আবার না)
  useEffect(() => {
    const o = order.data?.data
    if (!o || fired.current || !page.data || site.isLoading) return
    fired.current = true
    initAnalytics(site.data?.settings ?? {}, page.data.data.pixel_id)
    purchase(o.order_no, o.total, o.items.map((i) => ({ id: i.product_id ?? page.data.data.product.id, name: i.name, price: i.unit_price, qty: i.qty, variant: i.variant })))
  }, [order.data, page.data, site.isLoading, site.data])

  if (page.isLoading || order.isLoading) return <LandingShell><Loading className="py-40" /></LandingShell>
  if (page.isError || order.isError || !order.data) return <LandingShell page={page.data?.data}><ErrorState /></LandingShell>

  const o = order.data.data

  return (
    <LandingShell page={page.data?.data}>
      <div className="flex flex-col items-center gap-3 px-5 pt-10 text-center">
        <span className="flex h-16 w-16 items-center justify-center rounded-full bg-[#DDF1E4] text-3xl text-[#14663A]" aria-hidden>✓</span>
        <h1 className="heading text-2xl">{t('landing.thanks_title')}</h1>
        <p className="text-muted">{t('landing.thanks_msg')}</p>
        <p className="rounded-full bg-pink-50 px-5 py-2">
          {t('thanks.order_no')}: <strong className="text-brand">{o.order_no}</strong>
        </p>
      </div>
      <div className="mx-4"><PaymentStatus order={o} token={token} result={params.get('payment')} lang={lang} /></div>
      <div className="mx-4 mt-6 rounded-xl border border-line p-4">
        {o.items.map((i, k) => (
          <div key={k} className="flex justify-between gap-3 text-[14px]">
            <span>{i.name}{i.variant ? ` (${i.variant})` : ''} × {qText(i.qty)}</span>
            <span className="font-semibold">{formatPrice(i.line_total, lang)}</span>
          </div>
        ))}
        <div className="mt-2 flex justify-between text-[14px]">
          <span>{t('landing.delivery')}</span>
          <span>{o.delivery_charge === 0 ? t('landing.free') : formatPrice(o.delivery_charge, lang)}</span>
        </div>
        <div className="mt-2 flex justify-between border-t border-line pt-2 text-lg font-extrabold text-brand">
          <span>{t('landing.total')}</span>
          <span>{formatPrice(o.total, lang)}</span>
        </div>
      </div>
      <div className="flex flex-col items-center gap-3 px-4 py-8">
        <Link to={`/lp/${slug}`} className="btn-pill-outline">{t('landing.back')}</Link>
        <Link to={lang === 'bn' ? '/bn' : '/'} className="text-sm">{t('landing.visit_shop')}</Link>
      </div>
    </LandingShell>
  )
}
