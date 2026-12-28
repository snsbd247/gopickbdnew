import { useQuery } from '@tanstack/react-query'
import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import PaymentStatus from '../components/PaymentStatus'
import { ErrorState, Loading } from '../components/States'
import { useDocumentTitle } from '../hooks/useDocumentTitle'
import { useLang, useLp } from '../hooks/useLang'
import { purchase } from '../lib/analytics'
import { api, ApiError } from '../lib/api'
import { qText } from '../lib/qty'
import { formatPrice } from '../lib/format'

export default function ThankYouPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('thanks.title'))
  const lang = useLang()
  const lp = useLp()
  const { orderNo = '' } = useParams()
  const [params] = useSearchParams()
  const token = params.get('t') ?? ''

  const q = useQuery({
    queryKey: ['order-summary', orderNo, token, lang],
    queryFn: () => api.orderSummary(lang, orderNo, token),
    retry: (n, e) => !(e instanceof ApiError && e.status === 404) && n < 2,
  })

  // Purchase (event_id = অর্ডার নম্বর; সার্ভারের CAPI-র সাথে মিলিয়ে ডুপ্লিকেট বাদ)
  useEffect(() => {
    const o = q.data?.data
    if (o) purchase(o.order_no, o.total, o.items.map((i) => ({ id: i.product_id ?? i.name, name: i.name, price: i.unit_price, qty: i.qty, variant: i.variant })))
  }, [q.data])

  if (q.isLoading) return <Loading className="py-40" />
  if (q.error instanceof ApiError && q.error.status === 404) {
    return <p className="container-x py-24 text-center text-muted">{t('thanks.not_found')}</p>
  }
  if (q.isError || !q.data) return <ErrorState onRetry={() => void q.refetch()} />

  const o = q.data.data
  // VAT দামের ভেতরেই থাকলে সেটা আলাদা যোগ নয়
  const vatInside = Math.abs(o.subtotal - o.discount + o.delivery_charge - o.total) < 0.01

  return (
    <div className="container-x max-w-2xl py-12">
      <div className="flex flex-col items-center gap-3 text-center">
        <span className="flex h-16 w-16 items-center justify-center rounded-full bg-[#DDF1E4] text-3xl text-[#14663A]" aria-hidden>
          ✓
        </span>
        <h1 className="heading text-2xl sm:text-3xl">{t('thanks.title')}</h1>
        <p className="text-muted">{t('thanks.message')}</p>
        <p className="rounded-full bg-pink-50 px-5 py-2 text-lg">
          {t('thanks.order_no')}: <strong className="text-brand">{o.order_no}</strong>
        </p>
      </div>

      <PaymentStatus order={o} token={token} result={params.get('payment')} lang={lang} />

      <div className="mt-8 rounded-xl border border-line p-5">
        <h2 className="heading mb-3 text-lg">{t('thanks.items')}</h2>
        <ul className="flex flex-col gap-2">
          {o.items.map((i, k) => (
            <li key={k} className="flex justify-between gap-3 text-[15px]">
              <span>
                {i.name}
                {i.variant ? ` (${i.variant})` : ''} × {qText(i.qty)}
              </span>
              <span className="font-semibold">{formatPrice(i.line_total, lang)}</span>
            </li>
          ))}
        </ul>
        <dl className="mt-4 flex flex-col gap-1.5 border-t border-line pt-3 text-[15px]">
          <div className="flex justify-between"><dt>{t('cart.subtotal')}</dt><dd>{formatPrice(o.subtotal, lang)}</dd></div>
          {(o.vat ?? 0) > 0 && <div className="flex justify-between"><dt>{vatInside ? t('checkout.vat_included') : t('checkout.vat')}</dt><dd>{formatPrice(o.vat!, lang)}</dd></div>}
          {o.discount > 0 && <div className="flex justify-between"><dt>{t('checkout.discount')}</dt><dd>−{formatPrice(o.discount, lang)}</dd></div>}
          <div className="flex justify-between"><dt>{t('checkout.delivery')}</dt><dd>{formatPrice(o.delivery_charge, lang)}</dd></div>
          <div className="flex justify-between pt-1 text-lg font-extrabold text-brand"><dt>{t('thanks.total')}</dt><dd>{formatPrice(o.total, lang)}</dd></div>
        </dl>
        <p className="mt-4 text-sm text-muted">
          {o.name} · {o.phone}
          <br />
          {o.address}
        </p>
      </div>

      <div className="mt-8 text-center">
        <Link to={lp('/')} className="btn-pill">
          {t('thanks.shop_more')}
        </Link>
      </div>
    </div>
  )
}
