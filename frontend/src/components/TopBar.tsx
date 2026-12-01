import { useTranslation } from 'react-i18next'
import { useSite } from '../hooks/useSite'
import { waLink } from '../lib/format'
import { IconPhone, IconShield, IconSwap, IconTruck, IconWhatsApp } from './Icons'

export default function TopBar() {
  const { t } = useTranslation()
  const { data } = useSite()
  const s = data?.settings
  const wa = waLink(s?.whatsapp_number, '')

  return (
    <div className="bg-brand text-sm text-white">
      <div className="container-x flex items-center justify-between gap-4 py-2">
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
        <span className="md:hidden">{t('topbar.delivery')}</span>
        <div className="flex items-center gap-5">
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
