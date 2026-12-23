import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import ProductCard from '../components/ProductCard'
import { ErrorState, SkeletonGrid } from '../components/States'
import { useLang, useLp } from '../hooks/useLang'
import { useSite } from '../hooks/useSite'
import { useDocumentTitle } from '../hooks/useDocumentTitle'
import { api, ApiError } from '../lib/api'
import { formatNumber } from '../lib/format'
import NotFoundPage from './NotFoundPage'

/** ক্যাটাগরি পেজ (/category/:slug) আর সব প্রোডাক্ট/সার্চ (/products?q=) একই কম্পোনেন্ট */
export default function ListingPage() {
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const { slug } = useParams()
  const [params, setParams] = useSearchParams()
  const site = useSite()

  const filters = {
    category: slug,
    q: params.get('q') ?? undefined,
    sort: params.get('sort') ?? 'newest',
    min_price: params.get('min_price') ?? undefined,
    max_price: params.get('max_price') ?? undefined,
    in_stock: params.get('in_stock') ?? undefined,
    cats: params.get('cats') ?? undefined,
    vendor: params.get('vendor') ?? undefined,
    page: params.get('page') ?? undefined,
  }

  const category = useQuery({
    queryKey: ['category', lang, slug],
    queryFn: () => api.category(lang, slug!),
    enabled: !!slug,
    retry: (n, e) => !(e instanceof ApiError && e.status === 404) && n < 2,
  })
  const list = useQuery({
    queryKey: ['products', lang, filters],
    queryFn: () => api.products(lang, filters),
    placeholderData: keepPreviousData,
  })

  const [minP, setMinP] = useState(filters.min_price ?? '')
  const [maxP, setMaxP] = useState(filters.max_price ?? '')
  // URL-এর দামের ফিল্টার বদলালে (অন্য ক্যাটাগরি, ফিল্টার মোছা, back) ঘর দুটোও মিলিয়ে নেয়া (render-এর সময়)
  const priceKey = `${slug ?? ''}|${filters.min_price ?? ''}|${filters.max_price ?? ''}`
  const [shownPriceKey, setShownPriceKey] = useState(priceKey)
  if (priceKey !== shownPriceKey) {
    setShownPriceKey(priceKey)
    setMinP(filters.min_price ?? '')
    setMaxP(filters.max_price ?? '')
  }

  const shop = list.data?.vendor
  const title = slug
    ? category.data?.data.name ?? ''
    : shop
      ? t('listing.sold_by_shop', { name: shop.name })
      : filters.q
      ? t('listing.search_results', { q: filters.q })
      : t('listing.all_products')
  useDocumentTitle(title)

  if (slug && category.error instanceof ApiError && category.error.status === 404) return <NotFoundPage />

  const update = (patch: Record<string, string | null>) => {
    const next = new URLSearchParams(params)
    Object.entries(patch).forEach(([k, v]) => (v ? next.set(k, v) : next.delete(k)))
    if (!('page' in patch)) next.delete('page')
    setParams(next)
  }

  const applyPrice = (e: FormEvent) => {
    e.preventDefault()
    update({ min_price: minP || null, max_price: maxP || null })
  }

  const meta = list.data?.meta
  const children = category.data?.data.children ?? []
  // সাইডবারের ক্যাটাগরি টিক-মার্ক (একাধিক বাছাই করা যায়) — ক্যাটাগরি পেজে সাব-ক্যাটাগরি, /products-এ সব ক্যাটাগরি
  const options = slug ? children : site.data?.categories ?? []
  const picked = (filters.cats ?? '').split(',').filter(Boolean)
  const toggleCat = (s: string) => {
    const next = picked.includes(s) ? picked.filter((x) => x !== s) : [...picked, s]
    update({ cats: next.length ? next.join(',') : null })
  }

  return (
    <div className="container-x py-6 sm:py-8">
      <nav aria-label="Breadcrumb" className="mb-3 text-sm text-muted">
        <Link to={lp('/')} className="text-muted no-underline hover:text-brand">
          {t('header.home')}
        </Link>
        <span aria-hidden> › </span>
        <span className="text-brand">{title}</span>
      </nav>

      <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="heading text-3xl">{title}</h1>
          {meta && <p className="mt-1 text-sm text-muted">{t('listing.products_found', { n: formatNumber(meta.total, lang) })}</p>}
        </div>
        <label className="flex items-center gap-2 text-sm">
          <span className="text-muted">{t('listing.sort')}</span>
          <select
            value={filters.sort}
            onChange={(e) => update({ sort: e.target.value })}
            className="h-10 rounded-full border border-line-strong bg-white px-4 text-sm"
          >
            <option value="newest">{t('listing.sort_newest')}</option>
            <option value="popular">{t('listing.sort_popular')}</option>
            <option value="price_asc">{t('listing.sort_price_asc')}</option>
            <option value="price_desc">{t('listing.sort_price_desc')}</option>
          </select>
        </label>
      </div>

      <div className="flex flex-wrap gap-6">
        <aside className="w-full lg:w-60 lg:shrink-0">
          <div className="flex flex-col gap-5 rounded-xl border border-line p-4">
            {options.length > 0 && (
              <fieldset className="flex flex-col gap-1">
                <legend className="mb-2 text-sm font-semibold text-ink">{t('listing.categories')}</legend>
                {options.map((c) => (
                  <label key={c.id} className="flex cursor-pointer items-center gap-2 rounded-md px-1 py-1 text-sm text-ink hover:bg-pink-25">
                    <input type="checkbox" checked={picked.includes(c.slug)} onChange={() => toggleCat(c.slug)} className="h-4 w-4 shrink-0 accent-brand" />
                    <span className={picked.includes(c.slug) ? 'font-semibold text-brand' : ''}>{c.name}</span>
                  </label>
                ))}
                {picked.length > 0 && (
                  <button type="button" onClick={() => update({ cats: null })} className="mt-1 self-start text-xs text-brand underline">
                    {t('listing.clear')}
                  </button>
                )}
              </fieldset>
            )}
            <form onSubmit={applyPrice} className="flex flex-wrap items-end gap-2">
              <label className="flex w-[calc(50%-4px)] flex-col gap-1 text-xs text-muted">
                {t('listing.min_price')}
                <input inputMode="numeric" value={minP} onChange={(e) => setMinP(e.target.value.replace(/\D/g, ''))} className="h-10 rounded-lg border border-line-strong px-3 text-ink" />
              </label>
              <label className="flex w-[calc(50%-4px)] flex-col gap-1 text-xs text-muted">
                {t('listing.max_price')}
                <input inputMode="numeric" value={maxP} onChange={(e) => setMaxP(e.target.value.replace(/\D/g, ''))} className="h-10 rounded-lg border border-line-strong px-3 text-ink" />
              </label>
              <button type="submit" className="btn-pill w-full py-2 text-sm">
                {t('listing.apply')}
              </button>
            </form>
            <label className="flex items-center gap-2 text-sm">
              <input
                type="checkbox"
                checked={filters.in_stock === '1'}
                onChange={(e) => update({ in_stock: e.target.checked ? '1' : null })}
                className="h-5 w-5 accent-brand"
              />
              {t('listing.in_stock_only')}
            </label>
          </div>
        </aside>

        <div className="min-w-0 flex-[999_1_560px]">
          {list.isLoading ? (
            <SkeletonGrid n={8} />
          ) : list.isError ? (
            <ErrorState onRetry={() => void list.refetch()} />
          ) : list.data && list.data.data.length > 0 ? (
            <>
              <div className={`grid grid-cols-2 gap-3 m3:max-sm:grid-cols-3 m3:max-sm:gap-2 sm:gap-4 md:grid-cols-3 lg:grid-cols-4 wide:xl:grid-cols-5 wide:2xl:grid-cols-6 ${list.isPlaceholderData ? 'opacity-60' : ''}`}>
                {list.data.data.map((p) => (
                  <ProductCard key={p.id} product={p} />
                ))}
              </div>
              {meta && meta.last_page > 1 && (
                <nav className="mt-8 flex items-center justify-center gap-3" aria-label="Pagination">
                  <button type="button" disabled={meta.current_page <= 1} onClick={() => update({ page: String(meta.current_page - 1) })} className="btn-pill-outline py-2 disabled:opacity-40">
                    {t('listing.prev')}
                  </button>
                  <span className="text-sm text-muted">
                    {t('listing.page', { page: formatNumber(meta.current_page, lang), last: formatNumber(meta.last_page, lang) })}
                  </span>
                  <button type="button" disabled={meta.current_page >= meta.last_page} onClick={() => update({ page: String(meta.current_page + 1) })} className="btn-pill-outline py-2 disabled:opacity-40">
                    {t('listing.next')}
                  </button>
                </nav>
              )}
            </>
          ) : (
            <p className="rounded-xl bg-pink-25 py-16 text-center text-muted">{t('listing.empty')}</p>
          )}
        </div>
      </div>
    </div>
  )
}
