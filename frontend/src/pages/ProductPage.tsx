import Countdown from '../components/Countdown'
import { useQuery } from '@tanstack/react-query'
import { viewItem } from '../lib/analytics'
import { useEffect, useMemo, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { IconCard, IconHeart, IconMessenger, IconPhone, IconSwap, IconTruck, IconWhatsApp, Sprig } from '../components/Icons'
import ProductCard from '../components/ProductCard'
import { ErrorState, Loading } from '../components/States'
import { useCart } from '../context/CartContext'
import { useWishlist } from '../context/WishlistContext'
import { useLang, useLp } from '../hooks/useLang'
import { useSite } from '../hooks/useSite'
import { useDocumentTitle } from '../hooks/useDocumentTitle'
import { api, ApiError } from '../lib/api'
import { formatNumber, formatPrice, toLocaleDigits, waLink } from '../lib/format'
import { announce, flyToCart } from '../lib/flyToCart'
import type { Variant } from '../lib/types'
import { qClamp, qFmt, qMax, qMin, qStep } from '../lib/qty'
import NotFoundPage from './NotFoundPage'

type Tab = 'desc' | 'reviews' | 'delivery'

export default function ProductPage() {
  const { slug = '' } = useParams()
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const site = useSite()
  const cart = useCart()
  const wish = useWishlist()
  const navigate = useNavigate()

  const q = useQuery({
    queryKey: ['product', lang, slug],
    queryFn: () => api.product(lang, slug),
    retry: (n, e) => !(e instanceof ApiError && e.status === 404) && n < 2,
  })

  const [imgIdx, setImgIdx] = useState(0)
  const [variant, setVariant] = useState<Variant | null>(null)
  const [qty, setQty] = useState(1)
  const [tab, setTab] = useState<Tab>('desc')
  const mainImg = useRef<HTMLImageElement>(null)

  const p = q.data?.data
  useDocumentTitle(p?.name)

  // নতুন প্রোডাক্টে গেলে স্টেট রিসেট; প্রথম স্টকে-থাকা ভ্যারিয়েন্ট বাছাই (render-এর সময়, effect ছাড়া)
  const [shownId, setShownId] = useState<number | null>(null)
  if (p && shownId !== p.id) {
    setShownId(p.id)
    setImgIdx(0)
    setQty(qMin({ weighed: !!p.weighed, step: p.qty_step, min: p.qty_min }))
    setTab('desc')
    setVariant(p.variants.find((v) => v.in_stock) ?? p.variants[0] ?? null)
  }

  // ViewContent / view_item (প্রোডাক্ট বদলালে একবার)
  useEffect(() => {
    if (p) viewItem({ id: p.id, name: p.name, price: p.final_price })
  }, [p?.id]) // eslint-disable-line react-hooks/exhaustive-deps

  const optionKeys = useMemo(() => {
    const keys = new Set<string>()
    p?.variants.forEach((v) => Object.keys(v.options).forEach((k) => v.options[k] && keys.add(k)))
    return [...keys]
  }, [p])

  if (q.isLoading) return <Loading className="py-40" />
  if (q.error instanceof ApiError && q.error.status === 404) return <NotFoundPage />
  if (q.isError || !p) return <ErrorState onRetry={() => void q.refetch()} />

  const price = variant?.price ?? p.price
  // Flash sale (মডিউল offers): সাইজ/রং ছাড়া পণ্যে দাম এখানেই; সাইজ/রং থাকলে কার্টে হিসাব হয়
  const finalPrice = p.flash && !p.has_variants ? p.flash.price : (variant?.final_price ?? p.final_price)
  const inStock = variant ? variant.in_stock : p.in_stock
  // Pre-order (মডিউল preorder): স্টক শেষ হলেও কেনা যায়
  const pre = !inStock && !!p.preorder
  const canBuy = inStock || pre
  const rule = { weighed: !!p.weighed, step: p.qty_step, min: p.qty_min }
  const images = p.images.length ? p.images : p.image ? [{ url: p.image, alt: p.name }] : []
  const pageUrl = window.location.href
  const s = site.data?.settings
  const wa = waLink(s?.whatsapp_number, t('product.wa_text', { name: `${p.name}${variant ? ` (${variant.label})` : ''}`, url: pageUrl }))
  const liked = wish.has(p.id)

  const add = (fly: boolean) => {
    cart.add(
      {
        productId: p.id,
        variantId: variant?.id ?? null,
        slug: p.slug,
        name: p.name,
        image: images[0]?.url ?? null,
        variantLabel: variant?.label ?? null,
        price: finalPrice,
        unit: p.unit ?? null,
        weighed: !!p.weighed,
        step: p.qty_step ?? null,
        min: p.qty_min ?? null,
      },
      qty,
    )
    if (fly) {
      flyToCart(mainImg.current, images[imgIdx]?.url ?? images[0]?.url)
      announce(t('product.added'))
    }
  }

  const optionLabel = (k: string) => (k === 'size' ? t('product.size') : k === 'color' ? t('product.color') : k)

  return (
    <>
      <div className="bg-pink-25">
        <nav aria-label="Breadcrumb" className="container-x py-3 text-sm text-muted">
          <Link to={lp('/')} className="text-muted no-underline">{t('header.home')}</Link>
          {p.category && (
            <>
              <span aria-hidden> › </span>
              <Link to={lp(`/category/${p.category.slug}`)} className="text-muted no-underline">{p.category.name}</Link>
            </>
          )}
          <span aria-hidden> › </span>
          <span className="text-brand">{p.name}</span>
        </nav>
      </div>

      <div className="container-x flex flex-wrap gap-8 py-7 lg:gap-11">
        {/* গ্যালারি */}
        <div className="flex min-w-0 flex-[1_1_440px] flex-col gap-3">
          <div className="relative overflow-hidden rounded-[14px] border border-line bg-pink-25">
            {images[imgIdx] && <img ref={mainImg} src={images[imgIdx].url} alt={images[imgIdx].alt} fetchPriority="high" decoding="async" width={1000} height={800} className="aspect-square w-full object-cover sm:aspect-[5/4]" />}
            {finalPrice < price && (
              <span className="absolute top-3.5 left-3.5 rounded-full bg-sale px-3 py-0.5 text-sm font-bold text-white">
                -{formatNumber(Math.round((1 - finalPrice / price) * 100), lang)}%
              </span>
            )}
            <button
              type="button"
              onClick={() => wish.toggle(p.id)}
              aria-pressed={liked}
              aria-label={liked ? t('product.wishlist_remove') : t('product.wishlist_add')}
              className="absolute top-3 right-3 flex h-11 w-11 items-center justify-center rounded-full bg-white text-brand shadow"
            >
              <IconHeart size={20} filled={liked} />
            </button>
          </div>
          {images.length > 1 && (
            <div className="grid grid-cols-4 gap-2.5 sm:grid-cols-5">
              {images.map((img, k) => (
                <button
                  key={img.url}
                  type="button"
                  onClick={() => setImgIdx(k)}
                  aria-label={t('product.image_n', { n: k + 1 })}
                  aria-current={k === imgIdx}
                  className={`overflow-hidden rounded-[10px] ${k === imgIdx ? 'ring-2 ring-brand' : 'ring-1 ring-line'}`}
                >
                  <img src={img.url} alt="" className="aspect-square w-full object-cover" loading="lazy" decoding="async" width={200} height={200} />
                </button>
              ))}
            </div>
          )}
        </div>

        {/* তথ্য */}
        <div className="flex min-w-0 flex-[1_1_420px] flex-col gap-4">
          {p.flash && (
            <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-[#FFE4E8] px-4 py-2.5 text-hero">
              <span className="font-bold">⚡ {p.flash.name}{p.has_variants ? ` · ${t('offers.price_in_cart')}` : ''}</span>
              <span className="flex items-center gap-2 text-sm">
                {p.flash.left !== null && <span>{t('offers.left', { n: p.flash.left })}</span>}
                {p.flash.ends_at && <>{t('offers.ends_in')} <Countdown to={p.flash.ends_at} /></>}
              </span>
            </div>
          )}
          <span className={`self-start rounded-full px-3 py-0.5 text-[13px] font-semibold ${inStock ? 'bg-[#E3F1EE] text-[#14663A]' : pre ? 'bg-[#EEF4FF] text-[#3538CD]' : 'bg-[#FDE4E2] text-[#B3261E]'}`}>
            {inStock ? t('product.in_stock') : pre ? t('product.preorder') : t('product.out_of_stock')}
          </span>
          {pre && (
            <p className="-mt-2 text-sm text-[#3538CD]">
              {p.preorder?.ships_on
                ? t('product.preorder_ships', { date: toLocaleDigits(new Date(p.preorder.ships_on).toLocaleDateString('en-GB'), lang) })
                : t('product.preorder_hint')}
            </p>
          )}
          <h1 className="heading text-[28px] leading-tight sm:text-[34px]">{p.name}</h1>
          <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
            {p.rating !== null && p.reviews_count > 0 && (
              <span className="flex items-center gap-1">
                <span className="tracking-[1px] text-star" aria-hidden>★★★★★</span>
                {toLocaleDigits(p.rating.toFixed(1), lang)} ({t('product.reviews', { n: formatNumber(p.reviews_count, lang) })})
              </span>
            )}
            {p.sku && <span>SKU: {p.sku}</span>}
            {p.sold_by && (
              <span>
                {t('product.sold_by')}{' '}
                <Link to={lp(`/products?vendor=${encodeURIComponent(p.sold_by.slug)}`)} className="font-semibold text-brand">
                  {p.sold_by.name}
                </Link>
              </span>
            )}
          </div>
          <div className="flex flex-wrap items-baseline gap-3">
            <span className="text-[34px] font-bold text-brand">{formatPrice(finalPrice, lang)}{p.unit && <small className="text-lg font-semibold"> / {p.unit}</small>}</span>
            {finalPrice < price && (
              <>
                <span className="text-lg text-muted-2 line-through">{formatPrice(price, lang)}</span>
                <span className="text-sm font-semibold text-hero">{t('product.save', { amount: formatPrice(price - finalPrice, lang) })}</span>
              </>
            )}
          </div>
          {/* ডিলারের দাম (মডিউল wholesale) — শুধু লগইন করা ডিলার */}
          {p.dealer && (variant?.dealer_price ?? p.dealer.price) != null && (
            <p className="self-start rounded-xl bg-[#ECFDF3] px-4 py-2 text-[15px] text-[#067647]">
              <b>{t('dealer.your_price')}: {formatPrice((variant?.dealer_price ?? p.dealer.price) as number, lang)}</b>
              {p.dealer.min_qty && p.dealer.min_qty > 1 ? ' · ' + t('dealer.from_qty', { n: formatNumber(p.dealer.min_qty, lang) }) : ''}
            </p>
          )}
          {p.short_description && <p className="leading-relaxed text-ink-body">{p.short_description}</p>}

          {/* ভ্যারিয়েন্ট */}
          {p.variants.length > 0 && (
            <fieldset className="flex flex-col gap-2.5">
              <legend className="mb-2.5 font-semibold">
                {optionKeys.map(optionLabel).join(' / ') || t('product.variant')}:{' '}
                <span className="text-brand">{variant ? Object.values(variant.options).filter(Boolean).join(' / ') : ''}</span>
              </legend>
              <div className="flex flex-wrap gap-2.5">
                {p.variants.map((v) => (
                  <button
                    key={v.id}
                    type="button"
                    disabled={!v.in_stock && !p.preorder}
                    aria-pressed={variant?.id === v.id}
                    onClick={() => setVariant(v)}
                    className={`h-11 min-w-[84px] rounded-full px-5 text-[15px] disabled:cursor-not-allowed disabled:line-through disabled:opacity-40 ${
                      variant?.id === v.id ? 'bg-brand font-semibold text-white' : 'border border-line-strong bg-white text-ink hover:border-brand'
                    }`}
                  >
                    {Object.values(v.options).filter(Boolean).join(' / ')}
                  </button>
                ))}
              </div>
            </fieldset>
          )}

          {/* পরিমাণ + কার্ট */}
          <div className="flex flex-wrap items-center gap-3">
            <div className="flex items-center rounded-full border-[1.5px] border-line-strong" role="group" aria-label={t('product.quantity')}>
              <button type="button" aria-label={t('product.decrease')} onClick={() => setQty((v) => qClamp(rule, v - qStep(rule)))} className="h-[50px] w-12 text-2xl text-brand">
                −
              </button>
              <span className={`${p.weighed ? 'min-w-20 px-1' : 'w-9'} text-center text-lg font-bold`} aria-live="polite">{qFmt(qty, p.weighed ? p.unit : null, lang)}</span>
              <button type="button" aria-label={t('product.increase')} disabled={qty >= qMax} onClick={() => setQty((v) => qClamp(rule, v + qStep(rule)))} className="h-[50px] w-12 text-2xl text-brand disabled:opacity-30">
                +
              </button>
            </div>
            <button type="button" onClick={() => add(true)} disabled={!canBuy} className="btn-pill-outline h-[52px] flex-[1_1_150px] disabled:opacity-40">
              {t('product.add_to_cart')}
            </button>
            <button type="button" onClick={() => { add(false); navigate(lp('/checkout')) }} disabled={!canBuy} className="btn-pill h-[52px] flex-[1_1_150px] disabled:opacity-40">
              {pre ? t('product.preorder_now') : t('product.buy_now')} →
            </button>
          </div>

          {qty >= qMax && <p role="status" className="-mt-1 text-sm text-muted">{t('product.max_qty', { n: qMax })}</p>}

          {/* WhatsApp / Messenger / কল */}
          <div className="grid grid-cols-3 gap-2.5">
            {wa && s?.product_whatsapp !== '0' && (
              <a href={wa} target="_blank" rel="noopener noreferrer" className="btn-glass flex h-12 items-center justify-center gap-2 rounded-full bg-whatsapp text-[15px] font-semibold text-white no-underline hover:text-white">
                <IconWhatsApp size={18} /> {t('product.order_whatsapp')}
              </a>
            )}
            {s?.messenger_url && (
              <a href={s.messenger_url} target="_blank" rel="noopener noreferrer" className="btn-glass flex h-12 items-center justify-center gap-2 rounded-full bg-[#1877F2] text-[15px] font-semibold text-white no-underline hover:text-white">
                <IconMessenger size={18} /> {t('product.order_messenger')}
              </a>
            )}
            {s?.phone && s?.product_call !== '0' && (
              <a href={`tel:${s.phone}`} className="btn-glass flex h-12 items-center justify-center gap-2 rounded-full border-[1.5px] border-ink text-[15px] font-semibold text-ink no-underline">
                <IconPhone size={16} /> {t('product.order_call')}
              </a>
            )}
          </div>

          <ul className="grid grid-cols-1 gap-3 rounded-xl bg-pink-25 p-4 text-sm sm:grid-cols-2">
            <li className="flex items-center gap-2.5"><IconTruck size={26} strokeWidth={1.4} className="text-brand" /> {t('product.fast_delivery')}</li>
            <li className="flex items-center gap-2.5"><IconCard size={24} strokeWidth={1.4} className="text-brand" /> {t('product.cod_bkash')}</li>
            <li className="flex items-center gap-2.5"><IconSwap size={24} strokeWidth={1.4} className="text-brand" /> {t('product.easy_return')}</li>
          </ul>
        </div>
      </div>

      {/* ট্যাব */}
      <section className="container-x pb-9">
        <div role="tablist" className="mb-4 flex flex-wrap gap-2">
          {(
            [
              ['desc', t('product.description')],
              ['reviews', `${t('product.reviews_tab')} (${formatNumber(q.data!.reviews.length, lang)})`],
              ['delivery', t('product.delivery_returns')],
            ] as [Tab, string][]
          ).map(([k, label]) => (
            <button
              key={k}
              type="button"
              role="tab"
              aria-selected={tab === k}
              onClick={() => setTab(k)}
              className={`h-10 rounded-full px-5 text-[15px] ${tab === k ? 'bg-brand font-semibold text-white' : 'border border-line-strong bg-white'}`}
            >
              {label}
            </button>
          ))}
        </div>
        <div role="tabpanel" className="rounded-xl border border-line p-5 leading-relaxed text-ink-body sm:p-6">
          {tab === 'desc' &&
            (p.description ? (
              // অ্যাডমিনের RichEditor কনটেন্ট (শুধু বিশ্বস্ত স্টাফ লেখে)
              <div className="prose-rich" dangerouslySetInnerHTML={{ __html: p.description }} />
            ) : (
              <p>{p.short_description}</p>
            ))}
          {tab === 'reviews' &&
            (q.data!.reviews.length ? (
              <ul className="flex flex-col gap-4">
                {q.data!.reviews.map((r) => (
                  <li key={r.id} className="border-b border-line pb-3 last:border-0">
                    <div className="flex items-center gap-2 font-semibold">
                      {r.name} <span className="text-star" aria-label={`${r.rating}/5`}>{'★'.repeat(r.rating)}</span>
                    </div>
                    <p className="mt-1">{r.comment}</p>
                  </li>
                ))}
              </ul>
            ) : (
              <p>{t('product.no_reviews')}</p>
            ))}
          {tab === 'delivery' && <p>{t('product.delivery_info')}</p>}
        </div>
      </section>

      {q.data!.related.length > 0 && (
        <section className="container-x pb-12">
          <div className="mb-5 flex items-center justify-center gap-3.5">
            <Sprig />
            <h2 className="heading text-center text-2xl md:text-[28px]">{t('product.related')}</h2>
            <Sprig flip />
          </div>
          <div className="grid grid-cols-2 gap-3 m3:max-sm:grid-cols-3 m3:max-sm:gap-2 sm:gap-[18px] lg:grid-cols-4 wide:xl:grid-cols-5 wide:2xl:grid-cols-6">
            {q.data!.related.map((r) => (
              <ProductCard key={r.id} product={r} />
            ))}
          </div>
        </section>
      )}
    </>
  )
}
