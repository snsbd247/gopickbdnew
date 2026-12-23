import { useCallback, useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'

export interface Slide {
  kind: 'image' | 'video' | 'embed'
  src: string
}

const IMAGE_MS = 4000
const EMBED_MS = 8000

/**
 * ল্যান্ডিং পেজের Hero: একাধিক ছবি + ভিডিও, নিজে নিজে স্লাইড হয়; আঙুলে টেনে বা তীর/ডট দিয়েও বদলানো যায়।
 * ছবি কাটা হয় না (object-contain)। ভিডিও শেষ হলে পরের স্লাইড।
 */
export default function MediaSlider({ slides, alt }: { slides: Slide[]; alt: string }) {
  const { t } = useTranslation()
  const track = useRef<HTMLDivElement>(null)
  const [at, setAt] = useState(0)
  const [hold, setHold] = useState(false)
  const many = slides.length > 1
  const kind = slides[at]?.kind

  const go = useCallback((i: number) => {
    const el = track.current
    if (!el) return
    const n = (i + slides.length) % slides.length
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    el.scrollTo({ left: n * el.clientWidth, behavior: calm ? 'auto' : 'smooth' })
  }, [slides.length])

  // নিজে নিজে বদল: ছবি ৪ সেকেন্ড; আপলোড করা ভিডিও নিজের শেষে (onEnded); এমবেডে দর্শক প্লে করলে থামে
  useEffect(() => {
    if (!many || hold || kind === 'video' || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
    const id = window.setInterval(() => {
      if (document.hidden || document.activeElement?.tagName === 'IFRAME') return
      go(at + 1)
    }, kind === 'embed' ? EMBED_MS : IMAGE_MS)
    return () => window.clearInterval(id)
  }, [at, hold, many, kind, go])

  // শুধু সামনের ভিডিওটা চলে
  useEffect(() => {
    track.current?.querySelectorAll('video').forEach((v) => {
      if (Number(v.dataset.i) === at) void v.play().catch(() => undefined)
      else v.pause()
    })
  }, [at])

  const onScroll = () => {
    const el = track.current
    if (el && el.clientWidth) setAt(Math.min(slides.length - 1, Math.max(0, Math.round(el.scrollLeft / el.clientWidth))))
  }

  // একটাই ছবি: আসল অনুপাতে পুরোটা
  if (!many && slides[0].kind === 'image') {
    return <img src={slides[0].src} alt={alt} decoding="async" className="max-h-[80vh] w-full rounded-2xl bg-white object-contain" />
  }

  return (
    <div
      role="group"
      aria-roledescription="carousel"
      aria-label={alt}
      onPointerEnter={(e) => e.pointerType === 'mouse' && setHold(true)}
      onPointerLeave={() => setHold(false)}
    >
      <div className={`relative overflow-hidden rounded-2xl bg-white ${many || slides[0].kind === 'video' ? 'aspect-square' : 'aspect-video'}`}>
        <div ref={track} onScroll={onScroll} className="flex h-full snap-x snap-mandatory [scrollbar-width:none] overflow-x-auto [&::-webkit-scrollbar]:hidden">
          {slides.map((s, i) => (
            <div key={s.src} className={`flex h-full w-full shrink-0 snap-center items-center justify-center ${s.kind === 'image' ? '' : 'bg-black'}`} aria-hidden={i !== at}>
              {s.kind === 'image' && <img src={s.src} alt={i === 0 ? alt : ''} loading={i === 0 ? 'eager' : 'lazy'} decoding="async" width={800} height={800} className="h-full w-full object-contain" />}
              {s.kind === 'video' && (
                <video
                  data-i={i}
                  src={s.src}
                  muted
                  playsInline
                  controls
                  autoPlay={i === 0}
                  loop={!many}
                  preload={i === 0 ? 'auto' : 'metadata'}
                  onEnded={() => go(i + 1)}
                  onError={() => many && i === at && go(i + 1)}
                  tabIndex={i === at ? 0 : -1}
                  className="h-full w-full object-contain"
                />
              )}
              {s.kind === 'embed' && Math.abs(i - at) <= 1 && (
                <iframe src={s.src} title={alt} tabIndex={i === at ? 0 : -1} className="aspect-video w-full" allow="autoplay; encrypted-media; picture-in-picture" allowFullScreen loading="lazy" />
              )}
            </div>
          ))}
        </div>
        {many && (
          <>
            <Arrow side="left" label={t('home.prev')} onClick={() => go(at - 1)} />
            <Arrow side="right" label={t('home.next')} onClick={() => go(at + 1)} />
          </>
        )}
      </div>
      {many && (
        <div className="mt-2.5 flex justify-center gap-1">
          {slides.map((s, i) => (
            <button key={s.src} type="button" onClick={() => go(i)} aria-label={`${i + 1} / ${slides.length}`} aria-current={i === at} className="flex h-6 min-w-5 items-center justify-center">
              <span className={`h-2 rounded-full transition-all ${i === at ? 'w-5 bg-brand' : 'w-2 bg-line-strong'}`} />
            </button>
          ))}
        </div>
      )}
    </div>
  )
}

function Arrow({ side, label, onClick }: { side: 'left' | 'right'; label: string; onClick: () => void }) {
  return (
    <button
      type="button"
      aria-label={label}
      onClick={onClick}
      className={`absolute top-1/2 ${side === 'left' ? 'left-2' : 'right-2'} flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/85 text-2xl leading-none text-brand shadow`}
    >
      <span aria-hidden className="-mt-1">{side === 'left' ? '‹' : '›'}</span>
    </button>
  )
}
