import { useMutation } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api } from '../lib/api'
import { formatPrice } from '../lib/format'
import type { Lang, OrderSummary } from '../lib/types'

/** থ্যাংক-ইউ পেজে বিকাশ পেমেন্টের ফলাফল + বাকি থাকলে "আবার পেমেন্ট" */
export default function PaymentStatus({ order, token, result, lang }: { order: Pick<OrderSummary, 'order_no' | 'payment_method' | 'payment_due' | 'payment_label' | 'advance_paid' | 'cod_amount'>; token: string; result: string | null; lang: Lang }) {
  const { t } = useTranslation()
  const retry = useMutation({
    mutationFn: () => api.payRetry(order.order_no, token),
    onSuccess: (r) => window.location.assign(r.payment_url),
  })

  const banner =
    result === 'success' ? { cls: 'bg-[#DDF1E4] text-[#14663A]', text: t('payment.success') } :
    result === 'failed' ? { cls: 'bg-[#FDE4E2] text-[#B3261E]', text: t('payment.failed') } :
    result === 'cancelled' ? { cls: 'bg-[#FFF3CC] text-[#7A5A00]', text: t('payment.cancelled') } : null

  // SSLCommerz / Nagad-এ পুরো টাকা (ডেলিভারি চার্জ অগ্রিম সবসময় বিকাশে)
  const viaGateway = order.payment_due?.purpose === 'full' && (order.payment_method === 'sslcommerz' || order.payment_method === 'nagad')

  if (!banner && !order.payment_due && order.advance_paid <= 0) return null

  return (
    <div className="mt-6 flex flex-col gap-3 rounded-xl border border-line p-4">
      {banner && <p role="status" className={`rounded-lg px-3 py-2 font-semibold ${banner.cls}`}>{banner.text}</p>}
      {order.advance_paid > 0 && (
        <p className="text-sm">
          ✓ {t('payment.paid')}: <strong>{formatPrice(order.advance_paid, lang)}</strong>
          {order.cod_amount > 0 && <> · {t('payment.cod_left', { amount: formatPrice(order.cod_amount, lang) })}</>}
        </p>
      )}
      {order.payment_due && (
        <>
          <p className="text-sm text-muted">{t('payment.due', { amount: formatPrice(order.payment_due.amount, lang) })}</p>
          <button type="button" onClick={() => retry.mutate()} disabled={retry.isPending} className={`btn-pill disabled:opacity-60 ${viaGateway ? '' : 'bg-[#E2136E] hover:bg-[#B80F59]'}`}>
            {retry.isPending
              ? (viaGateway ? t('payment.redirecting_gateway') : t('payment.redirecting'))
              : viaGateway
                ? t('payment.pay_now_via', { amount: formatPrice(order.payment_due.amount, lang), via: order.payment_label })
                : t('payment.pay_now', { amount: formatPrice(order.payment_due.amount, lang) })}
          </button>
          {retry.isError && <p role="alert" className="text-sm text-hero">{t('common.error')}</p>}
        </>
      )}
    </div>
  )
}
