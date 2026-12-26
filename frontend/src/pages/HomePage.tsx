import { useQuery } from '@tanstack/react-query'
import HeroSlider from '../components/home/HeroSlider'
import { CategorySection, CategoryTiles, FlashSale, PopularProducts, PromoBanners, Reviews, TrustStrip } from '../components/home/Sections'
import { ErrorState, Loading } from '../components/States'
import { useLang } from '../hooks/useLang'
import { api } from '../lib/api'

/** হোমপেজ — মালিকের নির্দেশ (UI.md §২.ক): হিরো → ট্রাস্ট → ক্যাটাগরি ৭×২ → Popular ৫×২ → প্রোমো → ক্যাটাগরি সেকশন ৫×২ → রিভিউ */
export default function HomePage() {
  const lang = useLang()
  const { data, isLoading, isError, refetch } = useQuery({ queryKey: ['home', lang], queryFn: () => api.home(lang) })

  // পুরো স্ক্রিন উঁচু — ডেটা আসার আগে ফুটার/নিউজলেটার উপরে উঠে পরে লাফিয়ে নামবে না (CLS)
  if (isLoading) return <Loading className="min-h-[100svh] py-40" />
  if (isError || !data) return <ErrorState onRetry={() => void refetch()} />

  return (
    <>
      {/* SEO: হোমপেজের একমাত্র H1 (দেখা যায় না, ব্যানারই দৃশ্যমান শিরোনাম) — সার্ভারের টাইটেলের সাথে মিল */}
      {data.title && <h1 className="sr-only">{data.title}</h1>}
      <HeroSlider slides={data.hero} />
      <TrustStrip />
      {data.show?.categories !== false && <CategoryTiles categories={data.categories} />}
      <FlashSale flash={data.flash} />
      {data.show?.popular !== false && <PopularProducts products={data.popular} categories={data.categories} />}
      <PromoBanners promos={data.promos} />
      {data.sections.map((s) => (
        <CategorySection key={s.id} title={s.title} slug={s.slug} products={s.products} />
      ))}
      <Reviews reviews={data.reviews} />
    </>
  )
}
