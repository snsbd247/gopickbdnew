import { useEffect, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import BrandLogo from './BrandLogo'
import { useCart } from '../context/CartContext'
import { useLang, useLp } from '../hooks/useLang'
import { useSite } from '../hooks/useSite'
import { formatNumber } from '../lib/format'
import {
  IconCart,
  IconChevronDown,
  IconClose,
  IconFlame,
  IconHeart,
  IconMenu,
  IconSearch,
  IconUser,
} from './Icons'

function SearchBox({ className = '' }: { className?: string }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const lp = useLp()
  const location = useLocation()
  const [q, setQ] = useState(() => new URLSearchParams(location.search).get('q') ?? '')

  const submit = (e: FormEvent) => {
    e.preventDefault()
    const term = q.trim()
    navigate(lp(term ? `/products?q=${encodeURIComponent(term)}` : '/products'))
  }

  return (
    <form role="search" onSubmit={submit} className={`flex h-10 overflow-hidden rounded-full md:h-[42px] border-[1.5px] border-brand-border-strong bg-white ${className}`}>
      <label htmlFor="site-search" className="sr-only">
        {t('header.search')}
      </label>
      <input
        id="site-search"
        type="search"
        aria-label={t('header.search')}
        value={q}
        onChange={(e) => setQ(e.target.value)}
        placeholder={t('header.search_placeholder')}
        className="min-w-0 flex-1 border-0 bg-transparent px-4 text-sm outline-none placeholder:text-muted-2 md:px-5 md:text-[15px]"
      />
      <button type="submit" aria-label={t('header.search')} className="btn-glass flex w-12 items-center justify-center bg-brand text-white hover:bg-brand-dark md:w-14">
        <IconSearch size={20} strokeWidth={2} />
      </button>
    </form>
  )
}

export default function Header() {
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const location = useLocation()
  const { data } = useSite()
  const { count } = useCart()
  const { user } = useAuth()
  const [open, setOpen] = useState(false)
  const [catsOpen, setCatsOpen] = useState(false)
  const categories = data?.categories ?? []

  useEffect(() => {
    if (!open && !catsOpen) return
    const esc = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      setOpen(false)
      setCatsOpen(false)
    }
    window.addEventListener('keydown', esc)
    return () => window.removeEventListener('keydown', esc)
  }, [open, catsOpen])

  // পেজ বদলালে মেনু বন্ধ (React-এর "prop বদলালে state ঠিক করা" প্যাটার্ন — effect ছাড়া)
  const pageKey = location.pathname + location.search
  const [menuPage, setMenuPage] = useState(pageKey)
  if (menuPage !== pageKey) {
    setMenuPage(pageKey)
    setOpen(false)
    setCatsOpen(false)
  }

  const navCls = ({ isActive }: { isActive: boolean }) =>
    `py-2.5 no-underline whitespace-nowrap ${isActive ? 'text-brand' : 'text-ink hover:text-brand'}`

  return (
    <header className="sticky top-0 z-40 bg-white shadow-[0_1px_0_var(--color-line)]">
      <div className="container-x flex items-center gap-3 py-1.5 sm:gap-4 sm:py-2 lg:gap-10">
        <button
          type="button"
          className="-ml-2 flex h-11 w-11 items-center justify-center text-ink lg:hidden"
          aria-label={t('header.menu')}
          aria-expanded={open}
          onClick={() => setOpen(true)}
        >
          <IconMenu size={24} />
        </button>

        <Link to={lp('/')} aria-label={data?.brand?.name ?? t('header.home')} className="flex shrink-0 items-center no-underline">
          <BrandLogo imgClassName="h-10 w-auto sm:h-[52px]" />
        </Link>

        <SearchBox className="hidden max-w-[470px] flex-1 md:flex" />

        <nav className="ml-auto flex items-center gap-1 sm:gap-5" aria-label="Account">
          <Link to={lp(user ? '/account' : '/login')} aria-label={user ? user.name : t('header.login')} className="flex h-11 items-center gap-2 text-[15px] text-ink no-underline hover:text-brand">
            <IconUser size={26} strokeWidth={1.6} />
            <span className="hidden max-w-36 truncate xl:inline">{user ? user.name : t('header.login')}</span>
          </Link>
          <Link to={lp(user ? '/account/wishlist' : '/wishlist')} className="hidden flex-col items-center text-[13px] text-ink no-underline hover:text-brand sm:flex">
            <IconHeart size={24} strokeWidth={1.6} />
            {t('header.wishlist')}
          </Link>
          <Link data-cart-target to={lp('/cart')} className="relative flex h-11 w-11 flex-col items-center justify-center text-[13px] text-ink no-underline hover:text-brand sm:h-auto sm:w-auto" aria-label={`${t('header.cart')}: ${count}`}>
            <IconCart size={26} strokeWidth={1.6} />
            <span className="hidden sm:inline">{t('header.cart')}</span>
            <span className="absolute -top-1 -right-1 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-brand px-1 text-[11px] font-bold text-white sm:-right-2">
              {formatNumber(count, lang)}
            </span>
          </Link>
        </nav>
      </div>

      <div className="container-x pb-2 md:hidden">
        <SearchBox />
      </div>

      {/* ডেস্কটপ নেভ */}
      <div className="hidden border-t border-line lg:block">
        <div className="container-x flex items-center gap-8 text-[15px] font-medium">
          <div className="relative mr-6">
            <button
              type="button"
              onClick={() => setCatsOpen((v) => !v)}
              aria-expanded={catsOpen}
              className="flex items-center gap-2.5 py-2.5 font-semibold text-ink"
            >
              <IconMenu size={20} />
              {t('header.all_categories')}
              <IconChevronDown size={12} />
            </button>
            {catsOpen && (
              <ul className="absolute top-full left-0 z-50 w-64 rounded-xl border border-line bg-white py-2 shadow-lg">
                {categories.map((c) => (
                  <li key={c.id}>
                    <Link to={lp(`/category/${c.slug}`)} className="block px-4 py-2.5 text-ink no-underline hover:bg-pink-50 hover:text-brand">
                      {c.name}
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </div>
          <NavLink to={lp('/')} end className={navCls}>
            {t('header.home')}
          </NavLink>
          {categories.slice(0, 5).map((c) => (
            <NavLink key={c.id} to={lp(`/category/${c.slug}`)} className={navCls}>
              {c.name}
            </NavLink>
          ))}
          <NavLink to={lp('/products?sort=popular')} className={navCls}>
            {t('header.offers')}
          </NavLink>
          <Link to={lp('/products?sort=popular')} className="ml-auto flex items-center gap-1.5 py-2.5 font-bold text-hero no-underline hover:text-brand-dark">
            <IconFlame />
            {t('header.special_offer')}
          </Link>
        </div>
      </div>

      {/* মোবাইল ড্রয়ার */}
      {open && (
        <div className="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label={t('header.menu')}>
          <button type="button" aria-label="Close menu" className="absolute inset-0 bg-black/40" onClick={() => setOpen(false)} tabIndex={-1} />
          <div className="absolute top-0 left-0 flex h-full w-[82%] max-w-xs flex-col overflow-y-auto bg-white">
            <div className="flex items-center justify-between border-b border-line px-4 py-3">
              <BrandLogo imgClassName="h-10 w-auto" className="text-xl sm:text-xl" />
              <button type="button" onClick={() => setOpen(false)} aria-label="Close" className="flex h-11 w-11 items-center justify-center">
                <IconClose size={22} />
              </button>
            </div>
            <nav className="flex flex-col py-2 text-base">
              <Link to={lp('/')} className="px-5 py-3 font-semibold text-ink no-underline">
                {t('header.home')}
              </Link>
              {categories.map((c) => (
                <Link key={c.id} to={lp(`/category/${c.slug}`)} className="px-5 py-3 text-ink no-underline hover:bg-pink-50">
                  {c.name}
                </Link>
              ))}
              <Link to={lp('/products?sort=popular')} className="flex items-center gap-2 px-5 py-3 font-bold text-hero no-underline">
                <IconFlame />
                {t('header.special_offer')}
              </Link>
              <Link to={lp(user ? '/account/wishlist' : '/wishlist')} className="border-t border-line px-5 py-3 text-ink no-underline hover:bg-pink-50">
                {t('header.wishlist')}
              </Link>
            </nav>
          </div>
        </div>
      )}
    </header>
  )
}
