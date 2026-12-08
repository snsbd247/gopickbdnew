import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useLp } from '../../hooks/useLang'
import type { Banner } from '../../lib/types'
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

export default function HeroSlider({ slides }: { slides: Banner[] }) {
  const { t } = useTranslation()
  const lp = useLp()
  const [i, setI] = useState(0)
  const n = slides.length

  useEffect(() => {
    if (n < 2) return
    const id = window.setInterval(() => setI((v) => (v + 1) % n), 6000)
    return () => window.clearInterval(id)
  }, [n])

  if (n === 0) return null
  const s = slides[i % n]
  const titleLines = s.title.split('\n')
  const href = s.link ? lp(s.link) : lp('/products')
  // শিরোনাম নেই = ছবিতেই লেখা আছে: পুরো ছবি, উপরে কিছু নয়
  const imageOnly = !s.title.trim() && !s.kicker && !s.subtitle

  return (
    <section className="relative overflow-hidden bg-pink-50" aria-roledescription="carousel" aria-label="Featured">
      {imageOnly ? (
        <Link to={href} className="block">
          <img src={s.image} alt={s.button_text || t('home.banner')} className="block h-auto w-full" />
        </Link>
      ) : (
      <div className="relative md:h-[430px]">
        <img
          src={s.image}
          alt={titleLines.join(' ')}
          className="h-56 w-full object-cover sm:h-72 md:absolute md:top-0 md:right-0 md:h-full md:w-[64%]"
        />
        <div
          aria-hidden
          className="absolute inset-0 hidden md:block"
          style={{ background: 'linear-gradient(90deg,var(--color-pink-50) 0%,var(--color-pink-50) 34%,color-mix(in srgb,var(--color-pink-50) 85%,transparent) 40%,color-mix(in srgb,var(--color-pink-50) 0%,transparent) 52%)' }}
        />
        <Leaves />
        <div className="relative container-x flex h-full flex-col justify-center gap-1 py-7 md:py-0 md:pl-[110px]">
          {s.kicker && <span className="font-heading text-xl font-bold text-ink-soft md:text-[30px]">{s.kicker}</span>}
          <h1 className="font-heading text-4xl leading-[1.08] font-extrabold text-hero md:text-[62px]">
            {titleLines.map((l, k) => (
              <span key={k} className="block">
                {l}
              </span>
            ))}
          </h1>
          {s.subtitle && (
            <p className="mt-2.5 mb-5 max-w-md text-base leading-relaxed whitespace-pre-line text-ink-soft md:text-[19px]">{s.subtitle}</p>
          )}
          {s.button_text && (
            <Link to={href} className="btn-pill self-start px-7 text-base md:text-lg">
              {s.button_text} <IconArrowRight size={18} />
            </Link>
          )}
        </div>
      </div>
      )}

      {n > 1 && (
        <>
          <button
            type="button"
            onClick={() => setI((v) => (v - 1 + n) % n)}
            aria-label={t('home.prev')}
            className="btn-glass absolute top-28 left-3 hidden h-11 w-11 items-center justify-center rounded-full bg-white text-ink shadow-md md:top-1/2 md:left-7 md:flex md:-translate-y-1/2"
          >
            <IconChevronLeft size={18} />
          </button>
          <button
            type="button"
            onClick={() => setI((v) => (v + 1) % n)}
            aria-label={t('home.next')}
            className="btn-glass absolute top-28 right-3 hidden h-11 w-11 items-center justify-center rounded-full bg-white text-brand shadow-md md:top-1/2 md:right-7 md:flex md:-translate-y-1/2"
          >
            <IconChevronRight size={18} />
          </button>
          <div className="absolute bottom-4 left-1/2 flex -translate-x-1/2 gap-2 max-md:top-48 max-md:bottom-auto">
            {slides.map((b, k) => (
              <button
                key={b.id}
                type="button"
                aria-label={`${k + 1} / ${n}`}
                aria-current={k === i}
                onClick={() => setI(k)}
                className={`h-3.5 w-3.5 rounded-full border-2 border-white ${k === i ? 'bg-brand' : 'bg-white'}`}
              />
            ))}
          </div>
        </>
      )}
    </section>
  )
}
