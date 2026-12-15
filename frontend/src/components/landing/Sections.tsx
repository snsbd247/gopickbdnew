import type { LandingData, LandingSection } from '../../lib/types'
import { IconArrowRight } from '../Icons'
import { CountdownBlock } from './Countdown'
import MediaSlider, { type Slide } from './MediaSlider'

const scrollToForm = () => document.getElementById('order')?.scrollIntoView({ behavior: 'smooth', block: 'start' })

function OrderButton({ text }: { text: string }) {
  return (
    <button type="button" onClick={scrollToForm} className="btn-pill w-full py-4 text-lg font-bold">
      {text} <IconArrowRight size={18} />
    </button>
  )
}

function Hero({ d, page, defaultCta }: { d: LandingSection['data']; page: LandingData; defaultCta: string }) {
  // নিজের ছবি না দিলে প্রোডাক্টের ছবিগুলো; তারপর আপলোড করা ভিডিও, তারপর YouTube/Facebook
  const photos: string[] = d.images?.length ? d.images : d.videos?.length || d.embed_url ? [] : page.product.images
  const slides: Slide[] = [
    ...[...new Set(photos)].map((src) => ({ kind: 'image' as const, src })),
    ...((d.videos ?? []) as string[]).map((src) => ({ kind: 'video' as const, src })),
    ...(d.embed_url ? [{ kind: 'embed' as const, src: d.embed_url as string }] : []),
  ]
  // ছোট শিরোনাম থাকলে: নাম বড় + মাঝখানে, তার নিচে ছোট শিরোনাম। লম্বা নাম একটু ছোট হয়, যাতে ৪-৫ লাইন না হয়
  const centered = Boolean(d.sub_title)
  const size = String(d.heading ?? '').length > 55 ? 'text-[22px] sm:text-[27px]' : 'text-[28px] sm:text-[34px]'
  return (
    <section className="relative overflow-hidden bg-pink-50 px-4 pt-6 pb-7">
      <div className="flex flex-col gap-3">
        {d.badge && <span className="self-start rounded-full bg-hero px-3 py-1 text-[12.5px] font-bold text-white">{d.badge}</span>}
        {d.kicker && <span className="font-heading text-xl font-bold text-ink-soft">{d.kicker}</span>}
        <h1 className={`-mt-1 font-heading leading-tight font-extrabold text-hero ${size} ${centered ? 'text-center' : ''}`}>{d.heading}</h1>
        {d.sub_title && <h2 className="text-center font-heading text-xl font-bold text-ink-soft sm:text-2xl">{d.sub_title}</h2>}
        {d.subheading && <p className="leading-relaxed whitespace-pre-line text-ink-soft">{d.subheading}</p>}
        {slides.length > 0 && <MediaSlider slides={slides} alt={page.product.name} />}
        <OrderButton text={d.button_text || defaultCta} />
      </div>
    </section>
  )
}

function Gallery({ d }: { d: LandingSection['data'] }) {
  const imgs: string[] = d.images ?? []
  if (!imgs.length) return null
  return (
    <section className="px-4 py-6">
      {d.title && <h2 className="heading mb-4 text-center text-2xl">{d.title}</h2>}
      <div className="grid grid-cols-2 gap-2.5">
        {imgs.map((src, k) => (
          <img key={k} src={src} alt="" loading="lazy" className={`w-full rounded-xl object-cover ${imgs.length % 2 === 1 && k === 0 ? 'col-span-2 aspect-video' : 'aspect-square'}`} />
        ))}
      </div>
    </section>
  )
}

function Video({ d }: { d: LandingSection['data'] }) {
  if (!d.embed_url) return null
  return (
    <section className="px-4 py-6">
      {d.title && <h2 className="heading mb-4 text-center text-2xl">{d.title}</h2>}
      <div className="aspect-video overflow-hidden rounded-2xl bg-black">
        <iframe src={d.embed_url} title={d.title || 'Video'} className="h-full w-full" allow="autoplay; encrypted-media; picture-in-picture" allowFullScreen loading="lazy" />
      </div>
    </section>
  )
}

function Features({ d }: { d: LandingSection['data'] }) {
  const items: string[] = (d.items ?? []).map((i: string | { text: string }) => (typeof i === 'string' ? i : i.text)).filter(Boolean)
  return (
    <section className="flex flex-col gap-3 px-4 py-6">
      {d.title && <h2 className="heading mb-1 text-center text-2xl">{d.title}</h2>}
      {items.map((txt, k) => (
        <div key={k} className="flex items-center gap-3 rounded-xl border border-line px-4 py-3">
          <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-pink-50 text-brand" aria-hidden>
            ✓
          </span>
          <span className="leading-snug">{txt}</span>
        </div>
      ))}
    </section>
  )
}

function Reviews({ d }: { d: LandingSection['data'] }) {
  const imgs: string[] = d.images ?? []
  if (!imgs.length) return null
  return (
    <section className="px-4 py-6">
      {d.title && <h2 className="heading mb-4 text-center text-2xl">{d.title}</h2>}
      <div className="flex snap-x gap-3 overflow-x-auto pb-2">
        {imgs.map((src, k) => (
          <img key={k} src={src} alt="" loading="lazy" className="h-72 w-auto shrink-0 snap-center rounded-xl border border-line object-contain" />
        ))}
      </div>
    </section>
  )
}

function Faq({ d }: { d: LandingSection['data'] }) {
  const items: { q: string; a: string }[] = d.items ?? []
  return (
    <section className="flex flex-col gap-2.5 px-4 py-6">
      {d.title && <h2 className="heading mb-1 text-center text-2xl">{d.title}</h2>}
      {items.map((it, k) => (
        <details key={k} className="group rounded-xl border border-line px-4 py-3">
          <summary className="cursor-pointer font-semibold marker:text-brand">{it.q}</summary>
          <p className="mt-2 leading-relaxed whitespace-pre-line text-ink-body">{it.a}</p>
        </details>
      ))}
    </section>
  )
}

function RichText({ d }: { d: LandingSection['data'] }) {
  // অ্যাডমিনের RichEditor কনটেন্ট (শুধু বিশ্বস্ত স্টাফ লেখে)
  return <section className="prose-rich px-4 py-5 leading-relaxed" dangerouslySetInnerHTML={{ __html: d.html ?? '' }} />
}

function Cta({ d, defaultCta }: { d: LandingSection['data']; defaultCta: string }) {
  return (
    <section className="flex flex-col gap-3 bg-pink-25 px-4 py-6 text-center">
      <p className="font-heading text-xl font-bold whitespace-pre-line">{d.text}</p>
      <OrderButton text={d.button_text || defaultCta} />
    </section>
  )
}

/** অর্ডার ফর্ম ছাড়া বাকি সেকশন; অর্ডার ফর্ম LandingPage নিজে রেন্ডার করে */
export function LandingSectionView({ section, page, defaultCta }: { section: LandingSection; page: LandingData; defaultCta: string }) {
  const d = section.data ?? {}
  switch (section.type) {
    case 'hero':
      return <Hero d={d} page={page} defaultCta={defaultCta} />
    case 'gallery':
      return <Gallery d={d} />
    case 'video':
      return <Video d={d} />
    case 'features':
      return <Features d={d} />
    case 'reviews':
      return <Reviews d={d} />
    case 'countdown':
      return <CountdownBlock title={d.title} endsAt={d.ends_at ? new Date(d.ends_at.replace(' ', 'T')).toISOString() : null} />
    case 'faq':
      return <Faq d={d} />
    case 'rich_text':
      return <RichText d={d} />
    case 'cta':
      return <Cta d={d} defaultCta={defaultCta} />
    default:
      return null
  }
}
