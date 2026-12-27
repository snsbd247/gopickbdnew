export type Lang = 'en' | 'bn'

export interface Category {
  id: number
  slug: string
  name: string
  image: string | null
  image_sm?: string | null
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
  /** কার্ডের জন্য ছোট WebP — না থাকলে null */
  image_sm?: string | null
  price: number
  final_price: number
  discount_percent: number
  in_stock: boolean
  has_variants: boolean
  /** Pre-order (মডিউল preorder): স্টক না থাকলেও কেনা যায় */
  preorder?: { ships_on: string | null } | null
  /** Flash sale (মডিউল offers) */
  flash?: { price: number; was: number; ends_at: string | null; name: string; left: number | null } | null
  /** ওজনে বিক্রি (plan.md §১৪.ঙ-ক) */
  unit?: string | null
  weighed?: boolean
  qty_min?: number | null
  qty_step?: number | null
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
  /** লগইন করা ডিলারের দাম (মডিউল wholesale) */
  dealer_price?: number | null
}

export interface ProductDetail extends ProductCard {
  sku: string | null
  short_description: string | null
  description: string | null
  stock: number
  require_advance: boolean
  /** লগইন করা ডিলার হলে (মডিউল wholesale) */
  dealer?: { price: number | null; min_qty: number | null } | null
  brand: { name: string; slug: string } | null
  /** মাল্টি-ভেন্ডর (ফেজ ১৫): ভেন্ডরের প্রোডাক্টে */
  sold_by: { name: string; slug: string } | null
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
  /** 800px আর 1200px চওড়া কপি — না থাকলে null */
  image_sm?: string | null
  image_md?: string | null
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
  /** প্রোডাক্ট পেজের অর্ডার বাটন: '0' = বন্ধ */
  product_whatsapp?: string | null
  product_call?: string | null
  email: string | null
  address_en: string | null
  address_bn: string | null
  facebook_url: string | null
  messenger_url: string | null
  instagram_url: string | null
  youtube_url: string | null
  tiktok_url: string | null
  default_locale: string | null
  about_en: string | null
  about_bn: string | null
  pixel_id: string | null
  gtm_id: string | null
  ga4_id: string | null
  purchase_on: 'placed' | 'confirmed' | null
}

export interface Brand {
  name: string
  logo: string | null
  logo_round: string | null
  /** ছোট WebP কপি — না থাকলে null */
  logo_sm?: string | null
  logo_round_sm?: string | null
  /** চওড়া লোগোর আসল মাপ [চওড়া, উঁচু] */
  logo_size?: [number, number] | null
  favicon: string
  /** ফুটারের কপিরাইটে "Developed by …" (config app.developed_by) */
  developed_by?: string | null
}

export interface Bootstrap {
  settings: SiteSettings
  brand: Brand
  categories: Category[]
  /** চালু পেজ (ফুটার); role = slug দেখে return/contact/privacy/terms/about */
  pages?: { slug: string; title: string; role: string | null }[]
  locale: Lang
  /** Customer app (PWA, v1.31.0): মডিউল চালু থাকলে, push-এর পাবলিক key */
  app?: { push_key: string | null } | null
  /** ওয়েবসাইটে ওয়ারেন্টি চেক (মডিউল serials, v1.33.0) */
  warranty_check?: boolean
  /** মেরামতের অবস্থা /repair (মডিউল repairs, v1.45.0) */
  repair_check?: boolean
}

/** /warranty — সিরিয়াল নম্বরের ওয়ারেন্টি (কাস্টমারের তথ্য ছাড়া) */
export interface WarrantyInfo {
  serial: string
  product: string | null
  sold_on: string | null
  warranty_months: number | null
  warranty_until: string | null
  days_left: number | null
  state: 'active' | 'expired' | 'not_started' | 'none'
  claim: { no: string; status: string } | null
}

export interface HomeData {
  /** অ্যাডমিন থেকে সেকশন চালু/বন্ধ */
  title?: string
  show?: { categories: boolean; popular: boolean }
  hero: Banner[]
  promos: Banner[]
  categories: Category[]
  popular: ProductCard[]
  /** Flash sale (মডিউল offers) */
  flash?: { ends_at: string | null; products: ProductCard[] } | null
  sections: { id: number; title: string; slug: string; products: ProductCard[] }[]
  reviews: Review[]
}

export interface Paginated<T> {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
  /** ?vendor= দিলে ভেন্ডরের দোকানের তথ্য */
  vendor?: { name: string; slug: string; logo: string | null; description: string | null }
}

export interface DeliveryZone {
  id: number
  name: string
  area_type: string
  charge: number
  free_above: number | null
}

/** cod + অনলাইন: bKash, আর মডিউল more_gateways চালু থাকলে SSLCommerz / Nagad */
export type PayMethod = 'cod' | 'bkash' | 'sslcommerz' | 'nagad'

export interface CheckoutConfig {
  zones: DeliveryZone[]
  payment_methods: { code: PayMethod; enabled: boolean }[]
}

export interface QuoteLine {
  product_id: number
  variant_id: number | null
  name?: string
  slug?: string
  variant_label?: string | null
  image?: string | null
  unit_price?: number
  qty: number
  line_total?: number
  stock?: number
  unit?: string | null
  weighed?: boolean
  available: boolean
  preorder?: { ships_on: string | null } | null
  /** ডিলারের দাম খেটেছে (মডিউল wholesale) */
  wholesale?: boolean
  retail_price?: number | null
  /** অফার (মডিউল offers): flash দাম বা ফ্রি গিফট */
  offer_id?: number | null
  offer_name?: string | null
  flash_was?: number | null
  gift?: boolean
}

export interface AppliedOffer {
  id: number
  name: string
  type: 'flash' | 'bogo' | 'combo' | 'gift'
  saving: number
}

export interface Quote {
  lines: QuoteLine[]
  subtotal: number
  delivery_charge: number
  discount: number
  vat?: number
  vat_inclusive?: boolean
  total: number
  coupon: { code: string } | null
  coupon_message: string | null
  offer_discount?: number
  offers?: AppliedOffer[]
  require_advance: boolean
  /** হোম ডেলিভারি (plan.md §১৪.ঙ-ঘ) */
  min_order?: number | null
  min_order_short?: number
  free_delivery_over?: number | null
  free_delivery_short?: number
  errors: Record<string, string>
}

export interface OrderSummary {
  order_no: string
  status: string
  name: string
  phone: string
  address: string
  payment_method: string
  payment_status: 'unpaid' | 'partial' | 'paid' | 'refunded'
  advance_paid: number
  cod_amount: number
  payment_due: { purpose: string; amount: number } | null
  payment_label?: string
  subtotal: number
  delivery_charge: number
  discount: number
  vat?: number
  total: number
  items: { product_id: number | null; name: string; variant: string | null; qty: number; unit_price: number; line_total: number }[]
  created_at: string
}

export interface LandingSection {
  type: 'hero' | 'gallery' | 'video' | 'features' | 'reviews' | 'countdown' | 'faq' | 'rich_text' | 'order_form' | 'cta'
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  data: Record<string, any>
}

export interface LandingPackage {
  label: string
  note: string | null
  qty: number
  price: number
  free_delivery: boolean
}

export interface LandingData {
  id: number
  slug: string
  locale: Lang
  title: string
  theme: { primary: string; accent: string }
  countdown_ends_at: string | null
  pixel_id: string | null
  free_delivery: boolean
  require_advance: boolean
  bkash_enabled: boolean
  gateways?: ('sslcommerz' | 'nagad')[]
  sections: LandingSection[]
  packages: LandingPackage[]
  product: {
    id: number
    name: string
    image: string | null
    images: string[]
    regular_price: number
    unit_price: number
    in_stock: boolean
    has_variants: boolean
    variants: { id: number; label: string; in_stock: boolean }[]
  }
  zones: { id: number; name: string; charge: number; free_above: number | null }[]
}

export interface LandingQuote {
  qty: number
  subtotal: number
  delivery_charge: number
  vat?: number
  vat_inclusive?: boolean
  total: number
  free_delivery: boolean
  errors: Record<string, string>
}

export interface ProductPageData {
  data: ProductDetail
  related: ProductCard[]
  reviews: Review[]
}
