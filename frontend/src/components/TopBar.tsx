import { useTranslation } from 'react-i18next'
import { useLocation } from 'react-router-dom'
import { switchLangPath, useLang } from '../hooks/useLang'
import { useSite } from '../hooks/useSite'
import { waLink } from '../lib/format'
import { IconPhone, IconShield, IconSwap, IconTruck, IconWhatsApp } from './Icons'

export default function TopBar() {
  const { t } = useTranslation()
  const { data } = useSite()
  const s = data?.settings
  const wa = waLink(s?.whatsapp_number, '')
  const lang = useLang()
  const location = useLocation()
  const langLink = (l: 'en' | 'bn', label: string) =>
    l === lang ? (
      <span aria-current="true" className="rounded-full bg-white px-2 py-px font-semibold text-brand sm:px-2.5 sm:py-0">{label}</span>
    ) : (
      <a href={switchLangPath(location.pathname, location.search, l)} lang={l} className="rounded-full px-2 py-px text-white no-underline hover:bg-white/15 hover:text-white sm:px-2.5 sm:py-0">
        {label}
      </a>
    )

  return (
    <div className="bg-brand text-xs text-white sm:text-[13px]">
      {/* মোবাইলে এক লাইনে, ছোট (মালিক 2026-12-11: প্রথম স্ক্রিনেই ৩-৪টা পণ্য) */}
      <div className="container-x flex items-center justify-between gap-2 py-1 sm:gap-4 sm:py-1">
        <div className="hidden items-center gap-5 md:flex">
          <span className="flex items-center gap-2">
            <IconTruck size={18} />
            {t('topbar.delivery')}
          </span>
          <span aria-hidden className="opacity-50">|</span>
          <span className="flex items-center gap-2">
            <IconShield size={18} />
            {t('topbar.safe')}
          </span>
          <span aria-hidden className="hidden opacity-50 lg:inline">|</span>
          <span className="hidden items-center gap-2 lg:flex">
            <IconSwap size={18} />
            {t('topbar.returns')}
          </span>
        </div>
        <span className="min-w-0 truncate whitespace-nowrap md:hidden">{t('topbar.delivery')}</span>
        <div className="flex shrink-0 items-center gap-2.5 sm:gap-5">
          {/* ভাষা বদল — টপ বারে (মালিকের নির্দেশ, 2026-12-02) */}
          <div role="group" aria-label={t('common.language_label')} className="flex items-center gap-0.5 rounded-full border border-white/30 p-0.5 text-[11px] sm:text-[13px]">
            {langLink('en', 'English')}
            {langLink('bn', 'বাংলা')}
          </div>
          {s?.phone && (
            <a href={`tel:${s.phone}`} className="flex items-center gap-2 text-white no-underline hover:text-white">
              <IconPhone size={15} />
              <span className="hidden sm:inline">{s.phone}</span>
            </a>
          )}
          {wa && (
            <a
              href={wa}
              target="_blank"
              rel="noopener noreferrer"
              className="flex items-center gap-2 text-white no-underline hover:text-white"
            >
              <span className="flex h-5 w-5 items-center justify-center rounded-full bg-whatsapp">
                <IconWhatsApp size={12} strokeWidth={2.4} />
              </span>
              <span className="hidden sm:inline">{t('topbar.whatsapp')}</span>
            </a>
          )}
        </div>
      </div>
    </div>
  )
}
