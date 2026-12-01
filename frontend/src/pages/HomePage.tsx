import { useQuery } from '@tanstack/react-query'
import HeroSlider from '../components/home/HeroSlider'
import { CategoryTiles, NewArrivals, PopularProducts, PromoBanners, Reviews, TrustStrip } from '../components/home/Sections'
import { ErrorState, Loading } from '../components/States'
import { useLang } from '../hooks/useLang'
import { api } from '../lib/api'

/** হোমপেজ — মালিকের রেফারেন্স ডিজাইন (design/reference-homepage.png) এর ক্রম অনুযায়ী */
export default function HomePage() {
  const lang = useLang()
  const { data, isLoading, isError, refetch } = useQuery({ queryKey: ['home', lang], queryFn: () => api.home(lang) })

  if (isLoading) return <Loading className="py-40" />
  if (isError || !data) return <ErrorState onRetry={() => void refetch()} />

  return (
    <>
      <HeroSlider slides={data.hero} />
      <TrustStrip />
      <CategoryTiles categories={data.categories} />
      <PopularProducts products={data.popular} categories={data.categories} />
      <PromoBanners promos={data.promos} />
      <NewArrivals products={data.new_arrivals} />
      <Reviews reviews={data.reviews} />
    </>
  )
}
