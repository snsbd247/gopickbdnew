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
  const faqSlug = pages.find((p) => /faq/i.test(p.slug))?.slug ?? returnSlug
  const contactSlug = pageOf('contact')

  const socials = [
    { href: s?.facebook_url, label: 'Facebook', bg: '#1877F2', text: 'f' },
    { href: s?.instagram_url, label: 'Instagram', bg: '#D62976', text: 'IG' },
    { href: s?.youtube_url, label: 'YouTube', bg: '#FF0000', text: '▶' },
    { href: s?.tiktok_url, label: 'TikTok', bg: '#111111', text: '♪' },
  ].filter((x) => x.href)

  const about = (lang === 'bn' ? s?.about_bn || s?.tagline_bn : s?.about_en || s?.tagline_en) || ''

  return (
    <footer className="bg-brand-dark text-sm text-on-dark sm:text-[15px]">
      {/* মোবাইল (মালিকের নমুনা 2026-12-11): লোগোর পাশে লেখা, নিচে সোশ্যাল; লিংকের কলাম দুটো করে পাশাপাশি */}
      <div className="container-x grid grid-cols-2 gap-x-4 gap-y-6 py-7 sm:gap-8 sm:py-10 lg:grid-cols-5">
        <div className="col-span-2 flex flex-col gap-3 sm:col-span-1">
          <div className="flex items-center gap-3 sm:flex-col sm:items-start">
            <BrandLogo variant="round" light className="shrink-0" imgClassName="h-16 w-16 rounded-full object-cover sm:h-28 sm:w-28" />
            {/* About খালি হলে দোকানের tagline — কোডের কোনো দোকান-নির্দিষ্ট লেখা নয় (white-label) */}
            {about && <p className="text-xs leading-relaxed sm:text-[15px]">{about}</p>}
          </div>
          {socials.length > 0 && (
            <div className="flex flex-wrap gap-2.5">
              {socials.map((x) => (
                <a
                  key={x.label}
                  href={x.href!}
                  target="_blank"
                  rel="noopener noreferrer"
                  aria-label={x.label}
                  className="flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold text-white no-underline hover:text-white sm:h-8 sm:w-8"
                  style={{ background: x.bg }}
                >
                  {x.text}
                </a>
              ))}
            </div>
          )}
        </div>

        <div className="flex min-w-0 flex-col gap-1.5 sm:gap-2">
          <h2 className="mb-0.5 font-heading text-base font-bold text-white sm:mb-1 sm:text-lg">{t('footer.links')}</h2>
          {pages.map((p) => (
            <Link key={p.slug} to={lp(`/page/${p.slug}`)} className={linkCls}>{p.title}</Link>
          ))}
        </div>

        <div className="flex min-w-0 flex-col gap-1.5 sm:gap-2">
          <h2 className="mb-0.5 font-heading text-base font-bold text-white sm:mb-1 sm:text-lg">{t('footer.service')}</h2>
          <Link to={lp('/track-order')} className={linkCls}>{t('footer.track')}</Link>
          <Link to={lp('/cancel-order')} className={linkCls}>{t('footer.cancel_order')}</Link>
          {data?.warranty_check && <Link to={lp('/warranty')} className={linkCls}>{t('footer.warranty')}</Link>}
          {data?.repair_check && <a href="/repair" className={linkCls}>{t('footer.repair')}</a>}
          {faqSlug && <Link to={lp(`/page/${faqSlug}`)} className={linkCls}>{t('footer.faq')}</Link>}
          {contactSlug && <Link to={lp(`/page/${contactSlug}`)} className={linkCls}>{t('footer.support')}</Link>}
          {wa && <a href={wa} target="_blank" rel="noopener noreferrer" className={linkCls}>{t('footer.wa_order')}</a>}
          {s?.phone && <a href={`tel:${s.phone}`} className={linkCls}>{t('footer.call_order')}</a>}
        </div>

        <div className="flex min-w-0 flex-col gap-1.5 sm:gap-2">
          <h2 className="mb-0.5 font-heading text-base font-bold text-white sm:mb-1 sm:text-lg">{t('footer.categories')}</h2>
          {(data?.categories ?? []).map((c) => (
            <Link key={c.id} to={lp(`/category/${c.slug}`)} className={linkCls}>
              {c.name}
            </Link>
          ))}
        </div>

        <div className="flex min-w-0 flex-col gap-2 sm:gap-2.5">
          <h2 className="mb-0.5 font-heading text-base font-bold text-white sm:mb-1 sm:text-lg">{t('footer.contact_us')}</h2>
          {s?.phone && (
            <a href={`tel:${s.phone}`} className={`flex items-center gap-2.5 ${linkCls}`}>
              <IconPhone size={16} className="shrink-0" /> {s.phone}
            </a>
          )}
          {wa && (
            <a href={wa} target="_blank" rel="noopener noreferrer" className={`flex items-center gap-2.5 ${linkCls}`}>
              <span className="flex h-[18px] w-[18px] shrink-0 items-center justify-center rounded-full bg-whatsapp text-white">
                <IconWhatsApp size={11} strokeWidth={2.6} />
              </span>
              {t('topbar.whatsapp')}
            </a>
          )}
          {s?.email && (
            <a href={`mailto:${s.email}`} className={`flex items-center gap-2.5 ${linkCls}`}>
              <IconMail size={16} className="shrink-0" /> <span className="min-w-0 break-all">{s.email}</span>
            </a>
          )}
          {address && (
            <span className="flex items-start gap-2.5">
              <IconPin size={16} className="mt-1 shrink-0" /> {address}
            </span>
          )}
        </div>
      </div>
      {/* © বছর দোকান. All rights reserved. Developed by … — মোবাইলে দুই লাইনে; নিচে ফাঁক যাতে ভাসমান WhatsApp বাটন না ঢাকে */}
      <div className="border-t border-white/10 px-4 pt-4 pb-20 text-center text-xs leading-relaxed text-on-dark-2 sm:text-sm md:pb-4">
        <span>© {YEAR} {data?.brand?.name ?? s?.site_name}. {t('footer.rights')}</span>
        {data?.brand?.developed_by && (
          <span className="block sm:ml-1 sm:inline">{t('footer.developed_by', { name: data.brand.developed_by })}</span>
        )}
      </div>
    </footer>
  )
}
