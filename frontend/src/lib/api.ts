import type {
  Bootstrap,
  Category,
  CheckoutConfig,
  HomeData,
  LandingData,
  LandingQuote,
  Lang,
  OrderSummary,
  Paginated,
  ProductCard,
  ProductPageData,
  Quote,
} from './types'

export class ApiError extends Error {
  status: number
  /** Laravel validation errors: { field: [message] } */
  errors: Record<string, string[]>
  constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
    super(message)
    this.status = status
    this.errors = errors
  }
}

async function request<T>(path: string, lang: Lang, init?: RequestInit): Promise<T> {
  const sep = path.includes('?') ? '&' : '?'
  const res = await fetch(`/api/${path}${sep}lang=${lang}`, {
    ...init,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(init?.headers ?? {}) },
  })
  if (!res.ok) {
    let body: { message?: string; errors?: Record<string, string[]> } = {}
    try {
      body = await res.json()
    } catch {
      /* JSON নয় */
    }
    throw new ApiError(res.status, body.message ?? `API ${res.status}`, body.errors ?? {})
  }
  return res.json() as Promise<T>
}

export interface ProductFilters {
  category?: string
  q?: string
  sort?: string
  min_price?: string
  max_price?: string
  in_stock?: string
  page?: string
}

export interface CartLineInput {
  product_id: number
  variant_id: number | null
  qty: number
}

export interface CheckoutInput {
  name: string
  phone: string
  email?: string
  address: string
  delivery_zone_id: number
  note?: string
  coupon?: string
  payment_method: 'cod'
  items: CartLineInput[]
  website: string
  utm_source?: string
  utm_medium?: string
  utm_campaign?: string
  fbclid?: string
}

const post = (body: unknown): RequestInit => ({ method: 'POST', body: JSON.stringify(body) })

export const api = {
  bootstrap: (lang: Lang) => request<Bootstrap>('bootstrap', lang),
  home: (lang: Lang) => request<HomeData>('home', lang),
  products: (lang: Lang, f: ProductFilters) => {
    const qs = new URLSearchParams(Object.entries(f).filter(([, v]) => v !== undefined && v !== '') as [string, string][])
    return request<Paginated<ProductCard>>(`products?${qs.toString()}`, lang)
  },
  product: (lang: Lang, slug: string) => request<ProductPageData>(`products/${encodeURIComponent(slug)}`, lang),
  category: (lang: Lang, slug: string) => request<{ data: Category }>(`categories/${encodeURIComponent(slug)}`, lang),
  page: (lang: Lang, slug: string) =>
    request<{ data: { slug: string; title: string; content: string | null } }>(`pages/${encodeURIComponent(slug)}`, lang),
  subscribe: (lang: Lang, email: string, website: string) => request<{ ok: boolean }>('newsletter', lang, post({ email, website })),

  checkoutConfig: (lang: Lang) => request<CheckoutConfig>('checkout/config', lang),
  quote: (lang: Lang, items: CartLineInput[], zoneId?: number | null, coupon?: string | null, phone?: string) =>
    request<Quote>('cart/quote', lang, post({ items, delivery_zone_id: zoneId ?? null, coupon: coupon || null, phone: phone || null })),
  checkout: (lang: Lang, input: CheckoutInput) =>
    request<{ order_no: string; token: string; total: number }>('checkout', lang, post(input)),
  landing: (slug: string, preview?: string | null) =>
    request<{ data: LandingData }>(`landing/${encodeURIComponent(slug)}${preview ? `?preview=${encodeURIComponent(preview)}` : ''}`, 'bn'),
  landingVisit: (slug: string) => request<{ ok: boolean }>(`landing/${encodeURIComponent(slug)}/visit`, 'bn', post({})),
  landingQuote: (slug: string, body: { package?: number | null; qty?: number; variant_id?: number | null; delivery_zone_id?: number | null }) =>
    request<LandingQuote>(`landing/${encodeURIComponent(slug)}/quote`, 'bn', post(body)),
  landingOrder: (slug: string, body: Record<string, unknown>) =>
    request<{ order_no: string; token: string; total: number }>(`landing/${encodeURIComponent(slug)}/order`, 'bn', post(body)),
  incomplete: (body: { phone: string; name?: string; address?: string; items?: { product_id: number; variant_id: number | null; qty: number; name?: string }[]; landing_slug?: string }) =>
    request<{ ok: boolean }>('incomplete-order', 'en', post({ ...body, website: '' })),
  orderSummary: (lang: Lang, orderNo: string, token: string) =>
    request<{ data: OrderSummary }>(`orders/${encodeURIComponent(orderNo)}/summary?t=${encodeURIComponent(token)}`, lang),
}

/** বিজ্ঞাপনের UTM/fbclid — প্রথম ল্যান্ডিংয়ে সেভ হয়, অর্ডারের সাথে যায় */
export function captureUtm(): void {
  const p = new URLSearchParams(window.location.search)
  const keys = ['utm_source', 'utm_medium', 'utm_campaign', 'fbclid'] as const
  const found = Object.fromEntries(keys.filter((k) => p.get(k)).map((k) => [k, p.get(k)!.slice(0, 255)]))
  if (Object.keys(found).length) sessionStorage.setItem('nr_utm', JSON.stringify(found))
}

export function getUtm(): Partial<Record<'utm_source' | 'utm_medium' | 'utm_campaign' | 'fbclid', string>> {
  try {
    return JSON.parse(sessionStorage.getItem('nr_utm') ?? '{}')
  } catch {
    return {}
  }
}

/** বাংলাদেশি মোবাইল নম্বর: +880 / 880 / বাংলা অঙ্ক → 01XXXXXXXXX, ভুল হলে null */
export function normalizePhone(raw: string): string | null {
  const bn = '০১২৩৪৫৬৭৮৯'
  let d = raw.replace(/[০-৯]/g, (c) => String(bn.indexOf(c))).replace(/\D/g, '')
  if (d.startsWith('880')) d = d.slice(2)
  return /^01[3-9]\d{8}$/.test(d) ? d : null
}
