export type Lang = 'en' | 'bn'

export interface Category {
  id: number
  slug: string
  name: string
  image: string | null
  tile_color: string | null
  parent_id: number | null
  children?: Category[]
  seo?: { title: string; description: string | null }
}

export interface ProductCard {
  id: number
  slug: string
  name: string
  image: string | null
  price: number
  final_price: number
  discount_percent: number
  in_stock: boolean
  has_variants: boolean
  rating: number | null
  reviews_count: number
  category: { slug: string; name: string } | null
}

export interface Variant {
  id: number
  options: Record<string, string>
  label: string
  price: number
  final_price: number
  in_stock: boolean
}

export interface ProductDetail extends ProductCard {
  sku: string | null
  short_description: string | null
  description: string | null
  stock: number
  require_advance: boolean
  brand: { name: string; slug: string } | null
  images: { url: string; alt: string }[]
  variants: Variant[]
  seo: { title: string; description: string }
}

export interface Banner {
  id: number
  position: 'hero' | 'promo'
  kicker: string | null
  title: string
  subtitle: string | null
  button_text: string | null
  badge_text: string | null
  link: string | null
  image: string
  bg_color: string | null
}

export interface Review {
  id: number
  name: string
  avatar: string | null
  rating: number
  comment: string
  date: string | null
}

export interface SiteSettings {
  site_name: string | null
  tagline_en: string | null
  tagline_bn: string | null
  phone: string | null
  whatsapp_number: string | null
  email: string | null
  address_en: string | null
  address_bn: string | null
  facebook_url: string | null
  messenger_url: string | null
  instagram_url: string | null
  youtube_url: string | null
  tiktok_url: string | null
  default_locale: string | null
}

export interface Bootstrap {
  settings: SiteSettings
  categories: Category[]
  locale: Lang
}

export interface HomeData {
  hero: Banner[]
  promos: Banner[]
  categories: Category[]
  popular: ProductCard[]
  new_arrivals: ProductCard[]
  reviews: Review[]
}

export interface Paginated<T> {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

export interface ProductPageData {
  data: ProductDetail
  related: ProductCard[]
  reviews: Review[]
}
