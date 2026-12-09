import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useLang, useLp } from '../hooks/useLang'
import { useSite } from '../hooks/useSite'
import { waLink } from '../lib/format'
import { IconMail, IconPhone, IconPin, IconWhatsApp } from './Icons'
import BrandLogo from './BrandLogo'

const YEAR = new Date().getFullYear()

export default function Footer() {
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const { data } = useSite()
  const s = data?.settings
  const address = lang === 'bn' ? s?.address_bn || s?.address_en : s?.address_en
  const wa = waLink(s?.whatsapp_number, '')
  const linkCls = 'text-on-dark no-underline hover:text-white'
  // পেজের slug কোডে বাঁধা নয় — অ্যাডমিনের চালু পেজ থেকে (bootstrap API)
  const pages = data?.pages ?? []
  const pageOf = (role: string) => pages.find((p) => p.role === role)?.slug
  const returnSlug = pageOf('return')
  const contactSlug = pageOf('contact')

  const socials = [
    { href: s?.facebook_url, label: 'Facebook', bg: '#1877F2', text: 'f' },
    { href: s?.instagram_url, label: 'Instagram', bg: '#D62976', text: 'IG' },
    { href: s?.youtube_url, label: 'YouTube', bg: '#FF0000', text: '▶' },
    { href: s?.tiktok_url, label: 'TikTok', bg: '#111111', text: '♪' },
  ].filter((x) => x.href)

  return (
    <footer className="bg-brand-dark text-[15px] text-on-dark">
      <div className="container-x grid grid-cols-1 gap-8 py-10 sm:grid-cols-2 lg:grid-cols-5">
        <div className="flex flex-col gap-3">
          <BrandLogo variant="round" light imgClassName="h-28 w-28 rounded-full object-cover" />
          <p className="leading-relaxed">{(lang === 'bn' ? s?.about_bn : s?.about_en) || t('footer.about')}</p>
          {socials.length > 0 && (
            <div className="flex gap-2.5">
              {socials.map((x) => (
                <a
                  key={x.label}
                  href={x.href!}
                  target="_blank"
                  rel="noopener noreferrer"
                  aria-label={x.label}
                  className="flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold text-white no-underline hover:text-white"
                  style={{ background: x.bg }}
                >
                  {x.text}
                </a>
              ))}
            </div>
          )}
        </div>

        <div className="flex flex-col gap-2">
          <h2 className="mb-1 font-heading text-lg font-bold text-white">{t('footer.links')}</h2>
          {pages.map((p) => (
            <Link key={p.slug} to={lp(`/page/${p.slug}`)} className={linkCls}>{p.title}</Link>
          ))}
        </div>

        <div className="flex flex-col gap-2">
          <h2 className="mb-1 font-heading text-lg font-bold text-white">{t('footer.service')}</h2>
          <Link to={lp('/track-order')} className={linkCls}>{t('footer.track')}</Link>
          <Link to={lp('/cancel-order')} className={linkCls}>{t('footer.cancel_order')}</Link>
          {returnSlug && <Link to={lp(`/page/${returnSlug}`)} className={linkCls}>{t('footer.faq')}</Link>}
          {contactSlug && <Link to={lp(`/page/${contactSlug}`)} className={linkCls}>{t('footer.support')}</Link>}
          {wa && <a href={wa} target="_blank" rel="noopener noreferrer" className={linkCls}>{t('footer.wa_order')}</a>}
          {s?.phone && <a href={`tel:${s.phone}`} className={linkCls}>{t('footer.call_order')}</a>}
        </div>

        <div className="flex flex-col gap-2">
          <h2 className="mb-1 font-heading text-lg font-bold text-white">{t('footer.categories')}</h2>
          {(data?.categories ?? []).map((c) => (
            <Link key={c.id} to={lp(`/category/${c.slug}`)} className={linkCls}>
              {c.name}
            </Link>
          ))}
        </div>

        <div className="flex flex-col gap-2.5">
          <h2 className="mb-1 font-heading text-lg font-bold text-white">{t('footer.contact_us')}</h2>
          {s?.phone && (
            <a href={`tel:${s.phone}`} className={`flex items-center gap-2.5 ${linkCls}`}>
              <IconPhone size={16} /> {s.phone}
            </a>
          )}
          {wa && (
            <a href={wa} target="_blank" rel="noopener noreferrer" className={`flex items-center gap-2.5 ${linkCls}`}>
              <span className="flex h-[18px] w-[18px] items-center justify-center rounded-full bg-whatsapp text-white">
                <IconWhatsApp size={11} strokeWidth={2.6} />
              </span>
              {t('topbar.whatsapp')}
            </a>
          )}
          {s?.email && (
            <a href={`mailto:${s.email}`} className={`flex items-center gap-2.5 ${linkCls}`}>
              <IconMail size={16} /> {s.email}
            </a>
          )}
          {address && (
            <span className="flex items-start gap-2.5">
              <IconPin size={16} className="mt-1 shrink-0" /> {address}
            </span>
          )}
        </div>
      </div>
      <div className="border-t border-white/10 py-4 text-center text-sm text-on-dark-2">
        © {YEAR} {data?.brand?.name ?? s?.site_name}. {t('footer.rights')}
      </div>
    </footer>
  )
}
