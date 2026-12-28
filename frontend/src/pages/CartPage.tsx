import { useTranslation } from 'react-i18next'
import { Link, useLocation } from 'react-router-dom'
import { IconArrowRight, IconCart, IconClose } from '../components/Icons'
import { useCart } from '../context/CartContext'
import { useDocumentTitle } from '../hooks/useDocumentTitle'
import { useLang, useLp } from '../hooks/useLang'
import { ApiError } from '../lib/api'
import { useQuote } from '../hooks/useQuote'
import { qFmt, qMax, qStep } from '../lib/qty'
import { formatPrice, toLocaleDigits } from '../lib/format'

export default function CartPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('cart.title'))
  const lang = useLang()
  const lp = useLp()
  const cart = useCart()
  const quote = useQuote()
  // "Reorder" থেকে এলে: কোন পণ্য এখন পাওয়া যায়নি
  const notice = (useLocation().state as { notice?: string } | null)?.notice

  if (cart.items.length === 0) {
    return (
      <div className="container-x flex flex-col items-center gap-4 py-24 text-center">
        <IconCart size={56} strokeWidth={1.2} className="text-brand" />
        <h1 className="heading text-2xl">{t('cart.empty')}</h1>
        <Link to={lp('/products')} className="btn-pill">
          {t('cart.continue')}
        </Link>
      </div>
    )
  }

  const lineFor = (productId: number, variantId: number | null) =>
    quote.data?.lines.find((l) => l.product_id === productId && l.variant_id === variantId && !l.gift)
  const gifts = (quote.data?.lines ?? []).filter((l) => l.gift)
  const lineError = (productId: number, variantId: number | null) => {
    const idx = quote.data?.lines.findIndex((l) => l.product_id === productId && l.variant_id === variantId) ?? -1
    return idx >= 0 ? quote.data?.errors[`items.${idx}`] : undefined
  }
  const hasErrors = Object.keys(quote.data?.errors ?? {}).length > 0

  return (
    <div className="container-x py-8">
      <h1 className="heading mb-6 text-3xl">{t('cart.title')}</h1>
      {notice && <p role="status" className="mb-4 rounded-xl bg-[#FFF4DB] p-3 text-sm font-semibold text-[#8A5A00]">{notice}</p>}
      <div className="flex flex-wrap gap-6">
        <ul className="flex min-w-0 flex-[999_1_520px] flex-col gap-3">
          {cart.items.map((i) => {
            const line = lineFor(i.productId, i.variantId)
            const unit = line?.unit_price ?? i.price
            const err = lineError(i.productId, i.variantId)
            return (
              <li key={`${i.productId}-${i.variantId}`} className="flex gap-3 rounded-xl border border-line p-3 sm:gap-4">
                <Link to={lp(`/product/${i.slug}`)} className="shrink-0">
                  {i.image && <img src={i.image} alt="" loading="lazy" decoding="async" width={96} height={96} className="h-20 w-20 rounded-lg object-cover sm:h-24 sm:w-24" />}
                </Link>
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                  <div className="flex items-start justify-between gap-2">
                    <Link to={lp(`/product/${i.slug}`)} className="font-medium text-ink no-underline hover:text-brand">
                      {line?.name ?? i.name}
                    </Link>
                    <button
                      type="button"
                      onClick={() => cart.remove(i.productId, i.variantId)}
                      aria-label={t('cart.remove')}
                      className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-muted hover:bg-pink-50 hover:text-brand"
                    >
                      <IconClose size={18} />
                    </button>
                  </div>
                  {i.variantLabel && <span className="text-sm text-muted">{i.variantLabel}</span>}
                  {line?.wholesale && (
                    <span className="self-start rounded-full bg-[#ECFDF3] px-2.5 py-0.5 text-xs font-semibold text-[#067647]">
                      {t('dealer.price_tag')}{line.retail_price ? ' · ' + t('dealer.was', { price: formatPrice(line.retail_price, lang) }) : ''}
                    </span>
                  )}
                  {line?.flash_was && (
                    <span className="self-start rounded-full bg-[#FFE4E8] px-2.5 py-0.5 text-xs font-semibold text-hero">
                      ⚡ {line.offer_name} · {t('offers.was', { price: formatPrice(line.flash_was, lang) })}
                    </span>
                  )}
                  {line?.preorder && (
                    <span className="self-start rounded-full bg-[#EEF4FF] px-2.5 py-0.5 text-xs font-semibold text-[#3538CD]">
                      {t('product.preorder')}
                      {line.preorder.ships_on ? ' · ' + t('product.preorder_ships', { date: toLocaleDigits(new Date(line.preorder.ships_on).toLocaleDateString('en-GB'), lang) }) : ''}
                    </span>
                  )}
                  {err && (
                    <span role="alert" className="text-sm font-semibold text-hero">
                      {err}
                    </span>
                  )}
                  {i.qty >= qMax && <span role="status" className="text-sm text-muted">{t('product.max_qty', { n: qMax })}</span>}
                  <div className="mt-auto flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center rounded-full border border-line-strong" role="group" aria-label={t('product.quantity')}>
                      <button type="button" aria-label={t('product.decrease')} onClick={() => cart.setQty(i.productId, i.variantId, i.qty - qStep(i))} className="h-10 w-10 text-xl text-brand">
                        −
                      </button>
                      <span className={`${i.weighed ? 'min-w-16 px-1' : 'w-8'} text-center font-bold`}>{qFmt(i.qty, i.weighed ? i.unit : null, lang)}</span>
                      <button type="button" aria-label={t('product.increase')} disabled={i.qty >= qMax} onClick={() => cart.setQty(i.productId, i.variantId, i.qty + qStep(i))} className="h-10 w-10 text-xl text-brand disabled:opacity-30">
                        +
                      </button>
                    </div>
                    <span className="font-bold text-brand">{formatPrice(unit * i.qty, lang)}</span>
                  </div>
                </div>
              </li>
            )
          })}
        </ul>

        <aside className="flex-[1_1_280px] self-start rounded-xl bg-pink-25 p-5 lg:sticky lg:top-40">
          <div className="flex justify-between text-lg">
            <span>{t('cart.subtotal')}</span>
            <span className="font-bold">{formatPrice(quote.data?.subtotal ?? cart.items.reduce((s, i) => s + i.price * i.qty, 0), lang)}</span>
          </div>
          {(quote.data?.offers ?? []).filter((o) => o.type === 'bogo' || o.type === 'combo').map((o) => (
            <div key={o.id} className="mt-2 flex justify-between text-sm font-semibold text-[#14663A]">
              <span>🎉 {o.name}</span>
              <span>−{formatPrice(o.saving, lang)}</span>
            </div>
          ))}
          {gifts.map((g) => (
            <div key={`g${g.product_id}`} className="mt-2 flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm">
              {g.image && <img src={g.image} alt="" width={36} height={36} className="h-9 w-9 rounded object-cover" />}
              <span className="flex-1"><b>🎁 {t('offers.gift')}</b> {g.name} × {g.qty}</span>
              <span className="font-semibold text-[#14663A]">{t('offers.free')}</span>
            </div>
          ))}
          <p className="mt-1 text-xs text-muted">{t('cart.update_note')}</p>
          {/* সর্বনিম্ন অর্ডার আর ফ্রি ডেলিভারি (plan.md §১৪.ঙ-ঘ) */}
          {!!quote.data?.min_order_short && quote.data.min_order_short > 0 && (
            <p role="alert" className="mt-3 rounded-lg bg-white px-3 py-2 text-sm font-semibold text-hero">
              {t('cart.min_order', { amount: formatPrice(quote.data.min_order ?? 0, lang), more: formatPrice(quote.data.min_order_short, lang) })}
            </p>
          )}
          {!!quote.data?.free_delivery_over && (
            <p className="mt-3 rounded-lg bg-white px-3 py-2 text-sm font-semibold text-brand">
              {(quote.data.free_delivery_short ?? 0) > 0
                ? t('cart.free_delivery_more', { more: formatPrice(quote.data.free_delivery_short ?? 0, lang) })
                : t('cart.free_delivery_got')}
            </p>
          )}
          {quote.isError && !quote.isFetching && (
            <p role="alert" className="mt-3 text-sm font-semibold text-hero">
              {quote.error instanceof ApiError && quote.error.status === 422 ? Object.values(quote.error.errors)[0]?.[0] : t('common.error')}
            </p>
          )}
          <Link
            to={lp('/checkout')}
            aria-disabled={hasErrors}
            onClick={(e) => hasErrors && e.preventDefault()}
            className={`btn-pill mt-5 w-full ${hasErrors ? 'pointer-events-none opacity-50' : ''}`}
          >
            {t('cart.checkout')} <IconArrowRight size={16} />
          </Link>
          <Link to={lp('/products')} className="mt-3 block text-center text-sm">
            {t('cart.continue')}
          </Link>
        </aside>
      </div>
    </div>
  )
}
