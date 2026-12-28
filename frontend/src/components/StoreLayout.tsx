import { useEffect, useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { Outlet, useLocation, useNavigationType } from 'react-router-dom'
import { useLang } from '../hooks/useLang'
import { useSite } from '../hooks/useSite'
import { initAnalytics, pageView } from '../lib/analytics'
import { trackVisit } from '../lib/visit'
import { waLink } from '../lib/format'
import { InstallBar } from './AppPrompt'
import Footer from './Footer'
import Header from './Header'
import { IconWhatsApp } from './Icons'
import Newsletter from './Newsletter'
import TopBar from './TopBar'

/** স্টোরের layout: টপ বার + হেডার + পেজ + নিউজলেটার + ফুটার + ভাসমান WhatsApp */
export default function StoreLayout() {
  const { t, i18n } = useTranslation()
  const lang = useLang()
  const { pathname } = useLocation()
  const navType = useNavigationType()
  const { data } = useSite()
  const wa = waLink(data?.settings.whatsapp_number, '')

  useEffect(() => {
    if (i18n.language !== lang) void i18n.changeLanguage(lang)
    document.documentElement.lang = lang
  }, [lang, i18n])

  useEffect(() => {
    if (navType !== 'POP') window.scrollTo(0, 0) // Back/Forward-এ আগের জায়গাতেই থাকে
  }, [pathname, navType])

  // Pixel / GTM / GA4 — সেটিংস এলে চালু, প্রতিটা পেজ বদলে একবার PageView
  useEffect(() => {
    initAnalytics(data?.settings)
  }, [data?.settings])
  const lastPath = useRef('')
  useEffect(() => {
    if (lastPath.current === pathname) return
    lastPath.current = pathname
    pageView(pathname)
    trackVisit(pathname, lang)
  }, [pathname, lang])

  return (
    <div className="flex min-h-screen flex-col">
      <a href="#main" className="sr-only-focusable absolute top-2 left-2 z-[60] rounded bg-white px-3 py-2">
        Skip to content
      </a>
      <TopBar />
      <Header />
      <main id="main" className="flex-1">
        <Outlet />
      </main>
      <Newsletter />
      <Footer />
      <InstallBar />
      {wa && (
        <a
          href={wa}
          target="_blank"
          rel="noopener noreferrer"
          aria-label={t('common.chat_whatsapp')}
          className="fixed right-5 bottom-5 z-40 flex h-14 w-14 items-center justify-center rounded-full bg-whatsapp text-white shadow-lg hover:scale-105 hover:text-white"
        >
          <IconWhatsApp size={28} />
        </a>
      )}
    </div>
  )
}
