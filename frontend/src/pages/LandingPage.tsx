import { useQuery } from '@tanstack/react-query'
import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { IconPhone, IconWhatsApp } from '../components/Icons'
import { CountdownBar } from '../components/landing/Countdown'
import LandingOrderForm from '../components/landing/OrderForm'
import { LandingSectionView } from '../components/landing/Sections'
import { ErrorState, Loading } from '../components/States'
import { useSite } from '../hooks/useSite'
import { useDocumentTitle } from '../hooks/useDocumentTitle'
import { api, ApiError } from '../lib/api'
import { waLink } from '../lib/format'
import { initAnalytics, pageView, viewItem } from '../lib/analytics'
import { trackVisit } from '../lib/visit'
import type { LandingData } from '../lib/types'
import { themeStyle } from '../components/landing/theme'
import BrandLogo from '../components/BrandLogo'

/** ল্যান্ডিং পেজের নিজস্ব layout: স্টোরের হেডার/মেনু/কার্ট নেই */
export function LandingShell({ page, children }: { page?: LandingData; children: React.ReactNode }) {
  const { t } = useTranslation()
  const { data } = useSite()
  const s = data?.settings
  const wa = waLink(s?.whatsapp_number, page ? page.product.name : '')

  return (
    <div className="lp min-h-screen bg-pink-100" style={themeStyle(page)}>
      <div className="mx-auto flex min-h-screen max-w-[560px] flex-col bg-white shadow-[0_0_40px_color-mix(in_srgb,var(--color-brand)_8%,transparent)]">
        {page && <CountdownBar endsAt={page.countdown_ends_at} lang={page.locale} />}
        <header className="flex justify-center border-b border-line px-4 py-2.5">
          <BrandLogo imgClassName="h-14 w-auto" />
        </header>
        <main className="flex-1">{children}</main>
        <footer className="mt-4 flex items-center justify-between gap-3 bg-brand-dark px-4 py-4 text-sm text-on-dark">
          {s?.phone ? (
            <a href={`tel:${s.phone}`} className="flex flex-col text-white no-underline hover:text-white">
              <span className="text-xs text-on-dark">{t('landing.call_us')}</span>
              <span className="flex items-center gap-1.5 text-base font-bold"><IconPhone size={15} /> {s.phone}</span>
            </a>
          ) : <span />}
          {wa && (
            <a href={wa} target="_blank" rel="noopener noreferrer" className="btn-glass flex items-center gap-2 rounded-full bg-whatsapp px-4 py-2.5 font-semibold text-white no-underline hover:text-white">
              <IconWhatsApp size={18} /> WhatsApp
            </a>
          )}
        </footer>
      </div>
    </div>
  )
}

export default function LandingPage() {
  const { slug = '' } = useParams()
  const [params] = useSearchParams()
  const preview = params.get('preview')
  const site = useSite()
  const { t, i18n } = useTranslation()

  const q = useQuery({
    queryKey: ['landing', slug, preview],
    queryFn: () => api.landing(slug, preview),
    retry: (n, e) => !(e instanceof ApiError && e.status === 404) && n < 2,
  })
  const page = q.data?.data
  // page_view-এর আগে শিরোনাম (এই effect আগে চলে)
  useDocumentTitle(page?.title)

  // পেজের ভাষা
  useEffect(() => {
    if (page && i18n.language !== page.locale) void i18n.changeLanguage(page.locale)
    if (page) document.documentElement.lang = page.locale
  }, [page, i18n])

  // পিক্সেল: পেজের নিজের Pixel ID, না থাকলে সাইটের (সাইটের সেটিংস আসার পরে চালু)
  useEffect(() => {
    if (page && !site.isLoading) initAnalytics(site.data?.settings ?? {}, page.pixel_id)
  }, [page, site.isLoading, site.data])

  // ভিজিট গণনা (সেশনে একবার) + PageView/ViewContent
  useEffect(() => {
    if (!page) return
    pageView(window.location.pathname)
    trackVisit(window.location.pathname, page.locale)
    viewItem({ id: page.product.id, name: page.product.name, price: page.product.unit_price })
    const key = `nr_lp_visit_${page.slug}`
    if (!preview && !sessionStorage.getItem(key)) {
      sessionStorage.setItem(key, '1')
      void api.landingVisit(page.slug).catch(() => undefined)
    }
  }, [page, preview])

  if (q.isLoading) return <LandingShell><Loading className="py-40" /></LandingShell>
  if (q.error instanceof ApiError && q.error.status === 404) {
    return (
      <LandingShell>
        <div className="flex flex-col items-center gap-4 px-6 py-24 text-center">
          <p className="text-muted">{t('landing.not_found')}</p>
          <Link to="/" className="btn-pill">{t('landing.visit_shop')}</Link>
        </div>
      </LandingShell>
    )
  }
  if (q.isError || !page) return <LandingShell><ErrorState onRetry={() => void q.refetch()} /></LandingShell>

  const defaultCta = t('landing.order_now')

  return (
    <LandingShell page={page}>
      {preview && <div className="bg-amber-100 px-4 py-2 text-center text-sm font-semibold text-amber-900">PREVIEW — draft page</div>}
      {page.sections.map((s, k) =>
        s.type === 'order_form' ? (
          <LandingOrderForm key={k} page={page} title={s.data.title} buttonText={s.data.button_text} />
        ) : (
          <LandingSectionView key={k} section={s} page={page} defaultCta={defaultCta} />
        ),
      )}
    </LandingShell>
  )
}
