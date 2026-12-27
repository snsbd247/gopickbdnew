import { useState, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useLp } from '../../hooks/useLang'
import type { Banner, Category, ProductCard as PC, Review } from '../../lib/types'
import { IconArrowRight, IconBadge, IconCard, IconChevronLeft, IconChevronRight, IconSwap, IconTruck, Sprig } from '../Icons'
import Countdown from '../Countdown'
import ProductCard from '../ProductCard'

export function SectionHeading({ children, center, action }: { children: ReactNode; center?: boolean; action?: ReactNode }) {
  if (center) {
    return (
      <div className="mb-3 flex items-center justify-center gap-3.5 md:mb-6">
        <Sprig />
        <h2 className="heading text-center text-xl md:text-[32px]">{children}</h2>
        <Sprig flip />
      </div>
    )
  }
  return (
    <div className="mb-3 flex flex-wrap items-center justify-between gap-2 md:mb-4 md:gap-3">
      <h2 className="heading text-xl md:text-[28px]">{children}</h2>
      {action}
    </div>
  )
}

export function TrustStrip() {
  const { t } = useTranslation()
  const items = [
    { Icon: IconTruck, title: t('trust.delivery_title'), sub: t('trust.delivery_sub') },
    { Icon: IconBadge, title: t('trust.quality_title'), sub: t('trust.quality_sub') },
    { Icon: IconSwap, title: t('trust.return_title'), sub: t('trust.return_sub') },
    { Icon: IconCard, title: t('trust.payment_title'), sub: t('trust.payment_sub') },
  ]
  return (
    <section className="bg-pink-25">
      {/* মালিকের নির্দেশ (2026-12-11): ৪টা ছোট করে সব স্ক্রিনে এক লাইনে; মোবাইলে আইকন উপরে, লেখা নিচে */}
      <ul className="container-x grid grid-cols-4 py-2 sm:py-3.5">
        {items.map(({ Icon, title, sub }, k) => (
          <li key={title} className={`flex min-w-0 flex-col items-center gap-0.5 px-1 text-center sm:flex-row sm:justify-center sm:gap-2.5 sm:px-2 sm:text-left ${k < 3 ? 'border-r border-line-strong' : ''}`}>
            <Icon size={26} strokeWidth={1.4} className="h-5 w-5 shrink-0 text-brand sm:h-[26px] sm:w-[26px]" />
            <div className="flex min-w-0 flex-col">
              <span className="font-heading text-[10px] leading-tight font-bold sm:text-sm">{title}</span>
              <span className="hidden text-xs leading-tight text-muted sm:block">{sub}</span>
            </div>
          </li>
        ))}
      </ul>
    </section>
  )
}

export function CategoryTiles({ categories }: { categories: Category[] }) {
  const { t } = useTranslation()
  const lp = useLp()
  if (categories.length === 0) return null
  return (
    <section className="container-x pt-4 pb-1 md:pt-9 md:pb-3">
      <SectionHeading center>{t('home.popular_categories')}</SectionHeading>
      {/* মোবাইলে এক লাইনে ছোট টাইল, পাশে স্ক্রল (মালিক 2026-12-11: প্রথম স্ক্রিনে পণ্য দেখা যাক); sm থেকে আগের গ্রিড */}
      <div className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:grid sm:grid-cols-3 sm:gap-3 sm:overflow-visible sm:px-0 sm:pb-0 md:grid-cols-5 lg:grid-cols-7 wide:2xl:grid-cols-9">
        {categories.slice(0, 14).map((c) => (
          <Link
            key={c.id}
            to={lp(`/category/${c.slug}`)}
            className="group block w-[88px] shrink-0 overflow-hidden rounded-xl no-underline sm:w-auto"
            style={{ background: c.tile_color ?? 'var(--color-pink-50)' }}
          >
            <div className="aspect-[5/4] overflow-hidden">
              {c.image && <img src={c.image_sm ?? c.image} alt="" loading="lazy" decoding="async" width={160} height={128} className="h-full w-full object-cover transition duration-300 group-hover:scale-105" />}
            </div>
            <span className="flex min-h-[2.3rem] items-center justify-center gap-1.5 px-1 py-1 text-center text-[11px] leading-tight font-semibold text-ink sm:min-h-[3.1rem] sm:px-1.5 sm:py-2 sm:text-[15px]">
              <span className="line-clamp-2">
                {c.name}
                <IconArrowRight size={14} className="ml-1 hidden align-[-2px] sm:inline" />
              </span>
            </span>
          </Link>
        ))}
      </div>
    </section>
  )
}

export function PopularProducts({ products, categories }: { products: PC[]; categories: Category[] }) {
  const { t } = useTranslation()
  const lp = useLp()
  const [tab, setTab] = useState<string>('all')
  if (products.length === 0) return null
  const tabs = [{ slug: 'all', name: t('home.all_products') }, ...categories.filter((c) => products.some((p) => p.category?.slug === c.slug))]
  const shown = tab === 'all' ? products : products.filter((p) => p.category?.slug === tab)

  return (
    <section className="container-x pt-4 pb-3 md:pt-8">
      <SectionHeading
        action={
          <div className="-mx-4 flex w-[calc(100%+2rem)] gap-1.5 overflow-x-auto px-4 [scrollbar-width:none] sm:mx-0 sm:w-auto sm:flex-wrap sm:gap-2 sm:overflow-visible sm:px-0" role="tablist" aria-label={t('home.popular_products')}>
            {tabs.map((c) => (
              <button
                key={c.slug}
                type="button"
                role="tab"
                aria-selected={tab === c.slug}
                onClick={() => setTab(c.slug)}
                className={`h-8 shrink-0 rounded-full px-3.5 text-[13px] whitespace-nowrap sm:h-9 sm:px-4 sm:text-sm ${tab === c.slug ? 'bg-brand font-semibold text-white' : 'border border-line-strong bg-white text-ink hover:border-brand'}`}
              >
                {c.name}
              </button>
            ))}
          </div>
        }
      >
        {t('home.popular_products')}
      </SectionHeading>
      {/* মোবাইলেও সব (মালিক: "sob products aei page e nai"), নিচে পুরো তালিকার লিংক (পেজ ভাগ করা) */}
      <ProductGrid products={shown} mobileAll />
      <div className="mt-5 flex justify-center">
        <Link to={lp(tab === 'all' ? '/products' : `/category/${tab}`)} className="btn-pill-outline flex items-center gap-1.5 py-2.5 no-underline">
          {t('home.view_all_products')} <IconArrowRight size={16} />
        </Link>
      </div>
    </section>
  )
}

/** এক লাইনে ৫টা × ২ লাইন (১০টা); মোবাইলে/ট্যাবলেটে প্রথম ৬টা — বাকিগুলো "View all"-এ (`mobileAll` হলে সব) */
export function ProductGrid({ products, mobileAll = false }: { products: PC[]; mobileAll?: boolean }) {
  return (
    <div className="grid grid-cols-2 gap-3 m3:max-sm:grid-cols-3 m3:max-sm:gap-2 sm:grid-cols-3 sm:gap-4 lg:grid-cols-5 wide:xl:grid-cols-6 wide:2xl:grid-cols-7">
      {products.slice(0, 10).map((p, i) => (
        <div key={p.id} className={i >= 6 && !mobileAll ? 'hidden lg:block' : undefined}>
          <ProductCard product={p} />
        </div>
      ))}
    </div>
  )
}

/** অ্যাডমিন থেকে বাছাই করা ক্যাটাগরির সেকশন (Settings → Homepage) */
/** Flash sale সেকশন (মডিউল offers): কাউন্টডাউনসহ */
export function FlashSale({ flash }: { flash?: { ends_at: string | null; products: PC[] } | null }) {
  const { t } = useTranslation()
  if (!flash || flash.products.length === 0) return null
  return (
    <section className="container-x pt-8 pb-3">
      <SectionHeading
        action={flash.ends_at ? (
          <span className="flex items-center gap-2 rounded-full bg-[#FFE4E8] px-3 py-1.5 text-sm text-hero">
            {t('offers.ends_in')} <Countdown to={flash.ends_at} />
          </span>
        ) : undefined}
      >
        ⚡ {t('offers.flash_sale')}
      </SectionHeading>
      <ProductGrid products={flash.products} />
    </section>
  )
}

export function CategorySection({ title, slug, products }: { title: string; slug: string; products: PC[] }) {
  const { t } = useTranslation()
  const lp = useLp()
  if (products.length === 0) return null
  return (
    <section className="container-x pt-8 pb-3">
      <SectionHeading
        action={
          <Link to={lp(`/category/${slug}`)} className="flex items-center gap-1.5 font-semibold no-underline">
            {t('home.view_all')} <IconArrowRight size={16} />
          </Link>
        }
      >
        {title}
      </SectionHeading>
      <ProductGrid products={products} />
    </section>
  )
}

export function PromoBanners({ promos }: { promos: Banner[] }) {
  const lp = useLp()
  if (promos.length === 0) return null
  return (
    <section className="container-x grid grid-cols-1 gap-[18px] py-6 md:grid-cols-2">
      {promos.map((b) => {
        const lines = b.title.split('\n')
        return (
          <div key={b.id} className="relative flex min-h-40 items-center overflow-hidden rounded-[14px]" style={{ background: b.bg_color ?? '#FCEBEA' }}>
            <img src={b.image_sm ?? b.image} alt="" loading="lazy" decoding="async" className="h-40 w-[44%] shrink-0 object-cover" />
            <div className={`flex flex-1 flex-col gap-0.5 py-4 pl-4 sm:pl-6 ${b.badge_text ? 'pt-24 pr-4 sm:pt-4 sm:pr-24' : 'pr-4 sm:pr-6'}`}>
              {b.kicker && <span className="font-heading text-lg font-bold text-ink-soft sm:text-[22px]">{b.kicker}</span>}
              <span className="font-heading text-2xl leading-tight font-extrabold text-brand sm:text-[30px]">
                {lines.map((l, k) => (
                  <span key={k} className="block">
                    {l}
                  </span>
                ))}
              </span>
              {b.button_text && (
                <Link to={b.link ? lp(b.link) : lp('/products')} className="btn-pill mt-3 self-start px-5 py-2 text-[15px]">
                  {b.button_text} <IconArrowRight size={15} />
                </Link>
              )}
            </div>
            {b.badge_text && (
              <div className="absolute top-3 right-3.5 flex h-[82px] w-[82px] flex-col items-center justify-center rounded-full bg-hero text-center leading-tight text-white">
                {b.badge_text.split('\n').map((l, k) => (
                  <span key={k} className={k === 0 ? 'text-[13px] font-semibold' : 'text-2xl font-extrabold'}>
                    {l}
                  </span>
                ))}
              </div>
            )}
          </div>
        )
      })}
    </section>
  )
}

export function Reviews({ reviews }: { reviews: Review[] }) {
  const { t } = useTranslation()
  const [start, setStart] = useState(0)
  if (reviews.length === 0) return null
  const visible = [0, 1, 2].map((k) => reviews[(start + k) % reviews.length]).slice(0, Math.min(3, reviews.length))

  return (
    <section className="container-x pt-6 pb-10">
      <SectionHeading
        action={
          reviews.length > 3 ? (
            <div className="flex gap-2">
              <button type="button" aria-label={t('home.prev')} onClick={() => setStart((v) => (v - 1 + reviews.length) % reviews.length)} className="btn-glass flex h-9 w-9 items-center justify-center rounded-full border border-line-strong bg-white">
                <IconChevronLeft size={14} />
              </button>
              <button type="button" aria-label={t('home.next')} onClick={() => setStart((v) => (v + 1) % reviews.length)} className="btn-glass flex h-9 w-9 items-center justify-center rounded-full border border-line-strong bg-white">
                <IconChevronRight size={14} />
              </button>
            </div>
          ) : undefined
        }
      >
        {t('home.reviews')}
      </SectionHeading>
      <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
        {visible.map((r) => (
          <figure key={r.id} className="relative flex gap-4 rounded-xl border border-line bg-white p-5">
            {r.avatar ? (
              <img src={r.avatar} alt="" loading="lazy" className="h-14 w-14 shrink-0 rounded-full object-cover" />
            ) : (
              <span className="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-pink-50 font-bold text-brand">{r.name.charAt(0)}</span>
            )}
            <div className="flex flex-col gap-1">
              <figcaption className="font-bold">{r.name}</figcaption>
              <span role="img" aria-label={`${r.rating} / 5`} className="tracking-[2px] text-star">
                {'★'.repeat(r.rating)}
              </span>
              <blockquote className="text-[15px] leading-relaxed text-ink-body">{r.comment}</blockquote>
            </div>
            <span aria-hidden className="absolute top-1.5 right-4 font-serif text-5xl leading-none text-brand-soft">
              “
            </span>
          </figure>
        ))}
      </div>
    </section>
  )
}
