import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useLp } from '../../hooks/useLang'
import type { Banner } from '../../lib/types'
import { BANNER_SIZES, bannerSrcSet } from '../../lib/banner'
import { IconArrowRight, IconChevronLeft, IconChevronRight } from '../Icons'

/** রেফারেন্স ডিজাইনের হিরো: বামে গোলাপি ব্যাকগ্রাউন্ড + পাতার নকশা + লেখা, ডানে বড় ছবি */
function Leaves() {
  return (
    <svg width="230" height="430" viewBox="0 0 230 430" aria-hidden className="pointer-events-none absolute top-0 left-0 hidden h-full w-auto md:block">
      <path d="M-10 420 C 60 330, 70 220, 150 120" style={{ stroke: "var(--color-brand-border)" }} strokeWidth="3" fill="none" />
      <ellipse cx="40" cy="350" rx="10" ry="24" style={{ fill: "var(--color-brand-border)" }} transform="rotate(-40 40 350)" />
      <ellipse cx="78" cy="300" rx="10" ry="24" style={{ fill: "var(--color-brand-soft)" }} transform="rotate(35 78 300)" />
      <ellipse cx="70" cy="250" rx="9" ry="22" style={{ fill: "var(--color-brand-border)" }} transform="rotate(-35 70 250)" />
      <ellipse cx="112" cy="205" rx="9" ry="22" style={{ fill: "var(--color-brand-soft)" }} transform="rotate(40 112 205)" />
      <ellipse cx="110" cy="160" rx="8" ry="20" style={{ fill: "var(--color-brand-border)" }} transform="rotate(-30 110 160)" />
      <ellipse cx="150" cy="118" rx="8" ry="19" style={{ fill: "var(--color-brand-soft)" }} transform="rotate(30 150 118)" />
      <path d="M-10 110 C 40 80, 70 40, 90 -10" style={{ stroke: "var(--color-brand-border)" }} strokeWidth="2.5" fill="none" />
      <ellipse cx="30" cy="80" rx="7" ry="17" style={{ fill: "var(--color-line-strong)" }} transform="rotate(50 30 80)" />
      <ellipse cx="62" cy="40" rx="7" ry="17" style={{ fill: "var(--color-line-strong)" }} transform="rotate(-20 62 40)" />
    </svg>
  )
}

/**
 * ছবির বাঁ আর ডান কিনারার রং (উপর→নিচে) → দুই পাশের ব্যাকগ্রাউন্ড, যাতে চওড়া স্ক্রিনে ব্যানার পাশ পর্যন্ত
 * ছড়ানো মনে হয়। অন্য ডোমেইনের ছবিতে (canvas আটকে যায়) null — তখন সাধারণ ব্যাকগ্রাউন্ড।
 */
function edgeBackground(img: HTMLImageElement): string | null {
  try {
    const w = 48, h = 16
    const c = document.createElement('canvas')
    c.width = w
    c.height = h
    const ctx = c.getContext('2d', { willReadFrequently: true })
    if (!ctx) return null
    ctx.drawImage(img, 0, 0, w, h)
    // প্রতি পাশে উপর→নিচে সারি ধরে রং, যাতে কিনারার সাথে মিলে যায়
    const column = (x: number) => {
      const d = ctx.getImageData(x, 0, 1, h).data
      const stops: string[] = []
      for (let y = 0; y < h; y++) stops.push(`rgb(${d[y * 4]},${d[y * 4 + 1]},${d[y * 4 + 2]})`)
      return `linear-gradient(to bottom, ${stops.join(', ')})`
    }
    return `${column(0)} left / 50% 100% no-repeat, ${column(w - 1)} right / 50% 100% no-repeat`
  } catch {
    return null
  }
}

/** একটা স্লাইড: শিরোনাম না থাকলে শুধু ছবি (লেখা ছবির ভেতরেই), নইলে রেফারেন্স ডিজাইনের লেখা + ছবি */
function Slide({ s, active, first }: { s: Banner; active: boolean; first: boolean }) {
  const { t } = useTranslation()
  const lp = useLp()
  const titleLines = s.title.split('\n')
  const href = s.link ? lp(s.link) : lp('/products')
  const imageOnly = !s.title.trim() && !s.kicker && !s.subtitle
  const [edges, setEdges] = useState<string | null>(null)
  // প্রথম স্লাইড LCP — আগে লোড; বাকিগুলো দরকার হলে। মাপ ব্যানারের 1200×378 অনুপাত (CLS নয়)
  const imgProps = first
    ? ({ fetchPriority: 'high', decoding: 'async', width: 1200, height: 378 } as const)
    : ({ loading: 'lazy', decoding: 'async', width: 1200, height: 378 } as const)

  if (imageOnly) {
    return (
      <Link to={href} className="block h-full w-full" style={edges ? { background: edges } : undefined} tabIndex={active ? 0 : -1} draggable={false}>
        {/* চওড়া স্ক্রিনে উচ্চতা সীমিত — ব্যানার পুরোটা মাঝখানে (কাটা পড়ে না), দুই পাশে ছবির কিনারার রং */}
        <img src={s.image} srcSet={bannerSrcSet(s)} sizes={BANNER_SIZES} alt={s.button_text || t('home.banner')} draggable={false} {...imgProps}
          onLoad={(e) => setEdges(edgeBackground(e.currentTarget))}
          className="block h-full w-full object-contain" />
      </Link>
    )
  }
  return (
    <div className="relative h-full bg-pink-50">
      <img src={s.image} srcSet={bannerSrcSet(s)} sizes={BANNER_SIZES} alt={titleLines.join(' ')} draggable={false} {...imgProps}
        className="absolute top-0 right-0 h-full w-[56%] object-cover md:w-[64%]" />
      {/* মোবাইলেও ডেস্কটপের মতো পাশাপাশি — বাঁয়ে লেখা, ডানে ছবি (মালিক 2026-12-11: প্রথম স্ক্রিনে পণ্য দেখা যাক) */}
      <div aria-hidden className="absolute inset-0"
        style={{ background: 'linear-gradient(90deg,var(--color-pink-50) 0%,var(--color-pink-50) 34%,color-mix(in srgb,var(--color-pink-50) 85%,transparent) 40%,color-mix(in srgb,var(--color-pink-50) 0%,transparent) 52%)' }} />
      <Leaves />
      <div className="relative flex h-full max-w-[62%] flex-col justify-center gap-0.5 py-3 pl-4 sm:gap-1 sm:pl-6 md:max-w-none md:py-0 md:pl-[110px]">
        {s.kicker && <span className="font-heading text-xs font-bold text-ink-soft sm:text-lg md:text-[30px]">{s.kicker}</span>}
        <h2 className="font-heading text-[17px] leading-[1.1] font-extrabold text-hero sm:text-3xl md:text-[56px]">
          {titleLines.map((l, k) => <span key={k} className="block">{l}</span>)}
        </h2>
        {s.subtitle && <p className="mt-2.5 mb-5 hidden max-w-md text-base leading-relaxed whitespace-pre-line text-ink-soft sm:block md:text-[19px]">{s.subtitle}</p>}
        {s.button_text && (
          <Link to={href} tabIndex={active ? 0 : -1} className="btn-pill mt-2 h-8 self-start px-3.5 text-xs sm:mt-0 sm:h-auto sm:px-7 sm:text-base md:text-lg">
            {s.button_text} <IconArrowRight size={14} className="sm:h-[18px] sm:w-[18px]" />
          </Link>
        )}
      </div>
    </div>
  )
}

/**
 * হিরো স্লাইডার — পেজের চওড়ায় (container), গোল কোণা, স্লাইড সরে বদলায়,
 * মোবাইলে সোয়াইপ, মাউস রাখলে থামে। শুধু-ছবি ব্যানার 1200×378 অনুপাতে, পুরো চওড়া কিন্তু সর্বোচ্চ ৩৯০px উঁচু —
 * চওড়া স্ক্রিনে ব্যানার মাঝখানে, দুই পাশে ঝাপসা ছবি (মালিকের নির্দেশ 2026-12-11)।
 */
export default function HeroSlider({ slides }: { slides: Banner[] }) {
  const { t } = useTranslation()
  const [i, setI] = useState(0)
  const [paused, setPaused] = useState(false)
  const [drag, setDrag] = useState(0)
  const start = useRef<number | null>(null)
  const n = slides.length

  useEffect(() => {
    if (n < 2 || paused) return
    const id = window.setInterval(() => setI((v) => (v + 1) % n), 6000)
    return () => window.clearInterval(id)
  }, [n, paused])

  if (n === 0) return null
  const go = (k: number) => setI(((k % n) + n) % n)
  const allImages = slides.every((s) => !s.title.trim() && !s.kicker && !s.subtitle)

  const onDown = (x: number) => { if (n > 1) start.current = x }
  const onMove = (x: number) => { if (start.current !== null) setDrag(x - start.current) }
  const onUp = () => {
    if (start.current === null) return
    if (Math.abs(drag) > 50) go(i + (drag < 0 ? 1 : -1))
    start.current = null
    setDrag(0)
  }

  return (
    <section className="container-x pt-2.5 md:pt-6" aria-roledescription="carousel" aria-label={t('home.banner')}>
      <div
        className={`group relative mx-auto overflow-hidden rounded-2xl bg-pink-50 shadow-[0_10px_30px_-12px_rgba(0,0,0,.25)] md:rounded-3xl`}
        onMouseEnter={() => setPaused(true)}
        onMouseLeave={() => { setPaused(false); onUp() }}
        onTouchStart={(e) => onDown(e.touches[0].clientX)}
        onTouchMove={(e) => onMove(e.touches[0].clientX)}
        onTouchEnd={onUp}
        onMouseDown={(e) => onDown(e.clientX)}
        onMouseMove={(e) => onMove(e.clientX)}
        onMouseUp={onUp}
      >
        <div
          className={`flex select-none ${drag ? '' : 'transition-transform duration-700 ease-out motion-reduce:transition-none'} ${allImages ? 'aspect-[1200/378] max-h-[390px] w-full' : 'h-[190px] sm:h-[300px] md:h-[360px]'}`}
          style={{ transform: `translateX(calc(${-i * 100}% + ${drag}px))` }}
        >
          {slides.map((s, k) => (
            <div key={s.id} className="h-full w-full shrink-0" aria-hidden={k !== i} role="group" aria-roledescription="slide" aria-label={`${k + 1} / ${n}`}>
              <Slide s={s} active={k === i} first={k === 0} />
            </div>
          ))}
        </div>

        {n > 1 && (
          <>
            <button type="button" onClick={() => go(i - 1)} aria-label={t('home.prev')}
              className="btn-glass absolute top-1/2 left-3 hidden h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-ink opacity-0 shadow-md transition group-hover:opacity-100 focus-visible:opacity-100 md:flex">
              <IconChevronLeft size={18} />
            </button>
            <button type="button" onClick={() => go(i + 1)} aria-label={t('home.next')}
              className="btn-glass absolute top-1/2 right-3 hidden h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-brand opacity-0 shadow-md transition group-hover:opacity-100 focus-visible:opacity-100 md:flex">
              <IconChevronRight size={18} />
            </button>
          </>
        )}
      </div>
      {n > 1 && (
        <div className="mt-px flex justify-center md:mt-1">
          {slides.map((b, k) => (
            <button key={b.id} type="button" aria-label={`${k + 1} / ${n}`} aria-current={k === i} onClick={() => go(k)}
              className="group/dot flex h-6 min-w-6 items-center justify-center">
              <span className={`h-2.5 rounded-full transition-all duration-300 ${k === i ? 'mx-1 w-8 bg-brand' : 'w-2.5 bg-line-strong group-hover/dot:bg-brand/50'}`} />
            </button>
          ))}
        </div>
      )}
    </section>
  )
}
