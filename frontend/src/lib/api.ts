import type { CartItem } from '../context/CartContext'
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
  WarrantyInfo,
  PayMethod,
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

function readCookie(name: string): string | null {
  const m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'))
  return m ? decodeURIComponent(m[1]) : null
}

let csrfReady: Promise<void> | null = null
/** Sanctum SPA: POST/PUT/DELETE-এর আগে CSRF কুকি নিশ্চিত করা */
async function ensureCsrf(): Promise<void> {
  if (readCookie('XSRF-TOKEN')) return
  csrfReady ??= fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' }).then(() => undefined)
  await csrfReady
  csrfReady = null
}

async function request<T>(path: string, lang: Lang, init?: RequestInit): Promise<T> {
  const sep = path.includes('?') ? '&' : '?'
  const method = (init?.method ?? 'GET').toUpperCase()
  const headers: Record<string, string> = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
  // ছবি পাঠানোর ফর্ম (FormData): ব্রাউজার নিজে Content-Type (boundary সহ) দেয়
  if (init?.body instanceof FormData) delete headers['Content-Type']
  if (method !== 'GET') {
    await ensureCsrf()
    const xsrf = readCookie('XSRF-TOKEN')
    if (xsrf) headers['X-XSRF-TOKEN'] = xsrf
  }
  let res = await fetch(`/api/${path}${sep}lang=${lang}`, {
    ...init,
    credentials: 'same-origin',
    headers: { ...headers, ...((init?.headers as Record<string, string>) ?? {}) },
  })
  // CSRF মেয়াদ শেষ (419) → নতুন কুকি নিয়ে একবার আবার চেষ্টা
  if (res.status === 419 && method !== 'GET') {
    await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
    const xsrf = readCookie('XSRF-TOKEN')
    res = await fetch(`/api/${path}${sep}lang=${lang}`, {
      ...init,
      credentials: 'same-origin',
      headers: { ...headers, ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}), ...((init?.headers as Record<string, string>) ?? {}) },
    })
  }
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

/** রিটার্নের তথ্য (ফেজ ১২) — অ্যাকাউন্টের অর্ডার পাতায় */
export interface ReturnInfo {
  can_return: boolean
  return_window_days?: number
  returnable: { order_item_id: number; name: string; variant: string | null; max_qty: number }[]
  return_reasons?: string[]
  returns: { return_no: string; status: string; reason: string; created_at: string; refund_method: string | null; refund_amount: number; items: { name: string; qty: number }[] }[]
}

/** ওয়ালেট (ফেজ ১৩) */
export interface WalletInfo {
  enabled: boolean
  balance: number
  cashback_percent?: number
  /** লয়্যালটি পয়েন্ট আর রূপান্তরের রেট (সেটিং থেকে; 0 = বন্ধ) */
  points?: number
  points_rate?: number
  points_min?: number
  /** গিফট কার্ডের কোড দেয়া যায় (মডিউল gift_cards) */
  gift_cards?: boolean
  transactions: { amount: number; balance_after: number; type: string; note: string | null; created_at: string }[]
}

export interface ProductFilters {
  category?: string
  q?: string
  sort?: string
  min_price?: string
  max_price?: string
  in_stock?: string
  cats?: string
  page?: string
  ids?: string
  vendor?: string
}

export interface CartLineInput {
  product_id: number
  variant_id: number | null
  qty: number
}

export interface PlacedOrder {
  order_no: string
  token: string
  total: number
  payment_url: string | null
  payment_error: string | null
}

export interface CheckoutInput {
  name: string
  phone: string
  email?: string
  address: string
  delivery_zone_id: number
  note?: string
  coupon?: string
  payment_method: PayMethod
  use_wallet?: boolean
  items: CartLineInput[]
  website: string
  utm_source?: string
  utm_medium?: string
  utm_campaign?: string
  fbclid?: string
  request_key?: string
}

const post = (body: unknown): RequestInit => ({ method: 'POST', body: JSON.stringify(body) })
const put = (body: unknown): RequestInit => ({ method: 'PUT', body: JSON.stringify(body) })

export interface User {
  id: number
  name: string
  email: string | null
  phone: string | null
  phone_verified: boolean
}

export interface Address {
  id: number
  label: string | null
  name: string
  phone: string
  address: string
  delivery_zone_id: number | null
  is_default: boolean
}

export interface TrackStep {
  status: string
  done: boolean
  current: boolean
  at: string | null
}

export interface Tracking {
  order_no: string
  status: string
  is_closed: boolean
  created_at: string
  steps: TrackStep[]
  closed_at: string | null
  name: string
  phone: string
  address: string
  payment_method: string
  payment_status: string
  subtotal: number
  delivery_charge: number
  discount: number
  total: number
  items: { name: string; variant: string | null; qty: number; unit_price: number; line_total: number }[]
  courier: { name: string; tracking_code: string; tracking_url: string | null; status: string | null } | null
  track_token: string
  /** কনফার্মের আগে আর আগাম টাকা না থাকলে কাস্টমার নিজে বাতিল করতে পারে */
  can_cancel?: boolean
  /** "নিয়মিত পাঠান" দেখাবে কিনা (মডিউল preorder) */
  can_subscribe?: boolean
  /** অ্যাকাউন্টের অর্ডারে "Pay now" */
  payment?: { payment_due: { purpose: string; amount: number } | null; advance_paid: number; cod_amount: number; payment_label?: string; token: string }
}

/** ডিলার অ্যাকাউন্ট (মডিউল wholesale, v1.27.0) */
export interface DealerInfo {
  enabled: boolean
  can_apply?: boolean
  status?: 'pending' | 'approved' | 'rejected' | null
  business_name?: string | null
  min_order?: number | null
}

/** Affiliate প্যানেল (মডিউল affiliate, v1.44.0) */
export interface AffiliateInfo {
  enabled: boolean
  can_apply?: boolean
  status?: 'pending' | 'approved' | 'rejected' | 'suspended' | null
  min_payout?: number
  cookie_days?: number
  hold_days?: number
  methods?: Record<string, string>
  code?: string
  rate?: number
  payout_method?: string | null
  payout_account?: string | null
  stats?: { clicks: number; orders: number; pending: number; earned: number; available: number; paid: number; requested: number; balance: number }
  referrals?: { order_no: string | null; date: string | null; amount: number; status: string; status_label: string }[]
  payouts?: { date: string | null; amount: number; method: string; status: string; status_label: string; reference: string | null; note: string | null }[]
}

/** সাপোর্ট টিকিট (মডিউল helpdesk, v1.26.0) */
export type TicketStatus = 'open' | 'pending' | 'solved' | 'closed'
export interface TicketHead {
  no: string
  subject: string
  category: string
  status: TicketStatus
  order_no: string | null
  last_message_at: string | null
  created_at: string
}
export interface TicketFull extends TicketHead {
  messages: { from: 'me' | 'staff'; body: string; at: string }[]
}

/** সাবস্ক্রিপশন (মডিউল preorder, v1.25.0) */
export type SubEvery = 'week' | '2weeks' | 'month'
export interface SubscriptionInfo {
  id: number
  every: SubEvery
  status: 'active' | 'paused' | 'cancelled'
  next_on: string | null
  items: string
  orders_count: number
  from_order: string | null
  last_error: boolean
}

export interface CancelInput {
  reason: string
  note?: string
  phone?: string
  otp?: string
}

export interface CancelOtpSent {
  sent: boolean
  phone_hint: string
  debug_code?: string
}

/** কাস্টমার অ্যাকাউন্ট আর ট্র্যাকিং API */
export const accountApi = {
  me: () => request<{ user: User | null }>('session', 'en'),
  updateProfile: (b: { name: string; email: string | null }) => request<{ user: User }>('me', 'en', put(b)),
  sendOtp: (phone: string, purpose: 'register' | 'login' | 'reset', lang: Lang) =>
    request<{ sent: boolean; debug_code?: string }>('auth/otp', lang, post({ phone, purpose })),
  register: (b: Record<string, unknown>, lang: Lang) => request<{ user: User }>('auth/register', lang, post(b)),
  login: (login: string, password: string, lang: Lang) => request<{ user: User }>('auth/login', lang, post({ login, password })),
  otpLogin: (phone: string, otp: string, lang: Lang) => request<{ user: User }>('auth/otp-login', lang, post({ phone, otp })),
  logout: () => request<{ ok: boolean }>('auth/logout', 'en', post({})),
  otpReset: (b: { phone: string; otp: string; password: string }, lang: Lang) => request<{ message: string }>('auth/password/otp-reset', lang, post(b)),
  forgotEmail: (email: string, lang: Lang) => request<{ message: string }>('auth/password/forgot', lang, post({ email })),
  resetEmail: (b: { email: string; token: string; password: string }, lang: Lang) => request<{ message: string }>('auth/password/reset', lang, post(b)),
  orders: (page = 1) => request<{ data: { order_no: string; status: string; total: number; items_count: number; created_at: string; can_cancel?: boolean }[]; meta: { current_page: number; last_page: number; total: number } }>(`me/orders?page=${page}`, 'en'),
  order: (no: string) => request<{ data: Tracking & ReturnInfo }>(`me/orders/${encodeURIComponent(no)}`, 'en'),
  /** আগের অর্ডারের পণ্য — কার্টে যোগের জন্য (এখনকার দাম) */
  reorder: (no: string) => request<{ data: { items: (Omit<CartItem, 'qty'> & { qty: number })[]; skipped: string[] } }>(`me/orders/${encodeURIComponent(no)}/reorder`, 'en'),
  wallet: () => request<{ data: WalletInfo }>('me/wallet', 'en'),
  convertPoints: (points: number) => request<{ data: WalletInfo }>('me/wallet/convert-points', 'en', post({ points })),
  dealer: () => request<{ data: DealerInfo }>('me/dealer', 'en'),
  applyDealer: (b: { business_name: string; note?: string }) => request<{ data: DealerInfo }>('me/dealer', 'en', post(b)),
  affiliate: () => request<{ data: AffiliateInfo }>('me/affiliate', 'en'),
  applyAffiliate: (b: { payout_method: string; payout_account: string; note?: string }) => request<{ data: AffiliateInfo }>('me/affiliate', 'en', post(b)),
  affiliateAccount: (b: { payout_method: string; payout_account: string }) => request<{ data: AffiliateInfo }>('me/affiliate/account', 'en', post(b)),
  affiliatePayout: (amount: number) => request<{ data: AffiliateInfo }>('me/affiliate/payout', 'en', post({ amount })),
  tickets: () => request<{ enabled: boolean; categories: string[]; data: TicketHead[] }>('me/tickets', 'en'),
  ticket: (no: string) => request<{ data: TicketFull }>(`me/tickets/${encodeURIComponent(no)}`, 'en'),
  openTicket: (b: { subject: string; category: string; order_no?: string; body: string }) => request<{ data: TicketFull }>('me/tickets', 'en', post(b)),
  ticketReply: (no: string, b: { body?: string; action?: 'close' }) => request<{ data: TicketFull }>(`me/tickets/${encodeURIComponent(no)}`, 'en', post(b)),
  subscriptions: () => request<{ enabled: boolean; data: SubscriptionInfo[] }>('me/subscriptions', 'en'),
  subscribe: (no: string, every: SubEvery) => request<{ data: SubscriptionInfo }>(`me/orders/${encodeURIComponent(no)}/subscribe`, 'en', post({ every })),
  updateSubscription: (id: number, action: 'pause' | 'resume' | 'skip' | 'cancel' | 'every', every?: SubEvery) =>
    request<{ data: SubscriptionInfo }>(`me/subscriptions/${id}`, 'en', post({ action, every })),
  redeemGiftCard: (code: string) => request<{ data: WalletInfo; added: number }>('me/wallet/gift-card', 'en', post({ code })),
  requestReturn: (no: string, form: FormData) =>
    request<{ data: { return_no: string; status: string } }>(`me/orders/${encodeURIComponent(no)}/returns`, 'en', { method: 'POST', body: form }),
  addresses: () => request<{ data: Address[] }>('me/addresses', 'en'),
  saveAddress: (b: Partial<Address>, id?: number) => request<{ data: Address }>(id ? `me/addresses/${id}` : 'me/addresses', 'en', id ? put(b) : post(b)),
  deleteAddress: (id: number) => request<{ ok: boolean }>(`me/addresses/${id}`, 'en', { method: 'DELETE' }),
  syncWishlist: (add: number[], remove: number[] = []) => request<{ ids: number[] }>('me/wishlist/sync', 'en', post({ add, remove })),
  track: (orderNo: string, phone: string, lang: Lang) => request<{ data: Tracking }>('track', lang, post({ order_no: orderNo, phone })),
  /** অর্ডার নম্বর + সেই অর্ডারের মোবাইল — সীমিত তথ্য (নাম/ঠিকানা নয়); শুধু মোবাইলে খোঁজা বন্ধ (নিরাপত্তা) */
  search: (q: string, phone: string, lang: Lang) => request<{ data: Tracking[] }>('track', lang, post({ q, phone })),
  cancelGuestOtp: (orderNo: string, phone: string, lang: Lang) =>
    request<CancelOtpSent>(`orders/${encodeURIComponent(orderNo)}/cancel/otp`, lang, post({ phone })),
  cancelMineOtp: (orderNo: string, lang: Lang) =>
    request<CancelOtpSent>(`me/orders/${encodeURIComponent(orderNo)}/cancel/otp`, lang, post({})),
  cancelGuest: (orderNo: string, b: CancelInput, lang: Lang) =>
    request<{ message: string; data: Tracking }>(`orders/${encodeURIComponent(orderNo)}/cancel`, lang, post(b)),
  cancelMine: (orderNo: string, b: CancelInput, lang: Lang) =>
    request<{ message: string; data: Tracking }>(`me/orders/${encodeURIComponent(orderNo)}/cancel`, lang, post(b)),
  trackSigned: (orderNo: string, token: string, lang: Lang) => request<{ data: Tracking }>(`track/${encodeURIComponent(orderNo)}?t=${encodeURIComponent(token)}`, lang),
}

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
  warranty: (lang: Lang, code: string) => request<{ data: WarrantyInfo }>(`warranty?code=${encodeURIComponent(code)}`, lang),
  subscribe: (lang: Lang, email: string, website: string) => request<{ ok: boolean }>('newsletter', lang, post({ email, website })),

  checkoutConfig: (lang: Lang) => request<CheckoutConfig>('checkout/config', lang),
  quote: (lang: Lang, items: CartLineInput[], zoneId?: number | null, coupon?: string | null, phone?: string) =>
    request<Quote>('cart/quote', lang, post({ items, delivery_zone_id: zoneId ?? null, coupon: coupon || null, phone: phone || null })),
  checkout: (lang: Lang, input: CheckoutInput) =>
    request<PlacedOrder>('checkout', lang, post(input)),
  payRetry: (orderNo: string, token: string) =>
    request<{ payment_url: string }>(`orders/${encodeURIComponent(orderNo)}/pay?t=${encodeURIComponent(token)}`, 'en', post({})),
  landing: (slug: string, preview?: string | null) =>
    request<{ data: LandingData }>(`landing/${encodeURIComponent(slug)}${preview ? `?preview=${encodeURIComponent(preview)}` : ''}`, 'en'),
  visit: (b: { vid: string; sid: string; path: string; referrer?: string; utm_source?: string; utm_campaign?: string; lang?: string }) =>
    request<{ ok: boolean }>('visit', 'en', post(b)),
  landingVisit: (slug: string) => request<{ ok: boolean }>(`landing/${encodeURIComponent(slug)}/visit`, 'en', post({})),
  landingQuote: (slug: string, body: { package?: number | null; qty?: number; variant_id?: number | null; delivery_zone_id?: number | null }) =>
    request<LandingQuote>(`landing/${encodeURIComponent(slug)}/quote`, 'en', post(body)),
  landingOrder: (slug: string, body: Record<string, unknown>) =>
    request<PlacedOrder>(`landing/${encodeURIComponent(slug)}/order`, 'en', post(body)),
  incomplete: (body: { phone: string; name?: string; address?: string; items?: { product_id: number; variant_id: number | null; qty: number; name?: string }[]; landing_slug?: string }) =>
    request<{ ok: boolean }>('incomplete-order', 'en', post({ ...body, website: '' })),
  // Customer app (PWA, v1.31.0) — ফোনে নোটিফিকেশন
  pushSubscribe: (lang: Lang, sub: PushSubscriptionJSON) =>
    request<{ ok: boolean; orders: boolean }>('push/subscribe', lang, post({ endpoint: sub.endpoint, keys: sub.keys ?? {} })),
  pushUnsubscribe: (endpoint: string) => request<{ ok: boolean }>('push/unsubscribe', 'en', post({ endpoint })),
  orderSummary: (lang: Lang, orderNo: string, token: string) =>
    request<{ data: OrderSummary }>(`orders/${encodeURIComponent(orderNo)}/summary?t=${encodeURIComponent(token)}`, lang),
}

/** বিজ্ঞাপনের UTM/fbclid — প্রথম ল্যান্ডিংয়ে সেভ হয়, অর্ডারের সাথে যায় */
export function captureUtm(): void {
  const p = new URLSearchParams(window.location.search)
  const keys = ['utm_source', 'utm_medium', 'utm_campaign', 'fbclid'] as const
  const found = Object.fromEntries(keys.filter((k) => p.get(k)).map((k) => [k, p.get(k)!.slice(0, k === 'fbclid' ? 255 : 100)]))
  if (Object.keys(found).length) sessionStorage.setItem('nr_utm', JSON.stringify(found))
  // Affiliate লিংক ?ref=CODE (v1.44.0): শেষ ক্লিক করা লিংক মনে থাকে; মেয়াদ সার্ভার দেখে (ref_at)
  const ref = (p.get('ref') ?? '').replace(/[^0-9A-Za-z]/g, '').slice(0, 16).toUpperCase()
  if (ref) {
    try {
      localStorage.setItem('nr_ref', JSON.stringify({ code: ref, at: Math.floor(Date.now() / 1000) }))
      if (sessionStorage.getItem('nr_ref_click') !== ref) {
        sessionStorage.setItem('nr_ref_click', ref)
        void request<{ ok: boolean }>('aff/click', 'en', post({ code: ref })).catch(() => undefined)
      }
    } catch {
      /* storage বন্ধ — লিংক মনে থাকবে না */
    }
  }
}

function getRef(): { ref?: string; ref_at?: number } {
  try {
    const r = JSON.parse(localStorage.getItem('nr_ref') ?? 'null') as { code?: string; at?: number } | null
    return r?.code ? { ref: r.code, ref_at: r.at } : {}
  } catch {
    return {}
  }
}

export function getUtm(): Partial<Record<'utm_source' | 'utm_medium' | 'utm_campaign' | 'fbclid', string>> & { ref?: string; ref_at?: number } {
  let utm = {}
  try {
    utm = JSON.parse(sessionStorage.getItem('nr_utm') ?? '{}')
  } catch {
    utm = {}
  }
  return { ...utm, ...getRef() }
}

/**
 * একই চেকআউট দুবার পাঠালে (উত্তর না এলে আবার চাপা) সার্ভার যেন একটাই অর্ডার করে: একই ফর্ম = একই নম্বর, কিছু বদলালে নতুন নম্বর।
 */
export function requestKey(form: unknown): string {
  const sig = JSON.stringify(form)
  try {
    const old = JSON.parse(sessionStorage.getItem('nr_order_key') ?? 'null') as { sig: string; key: string } | null
    if (old?.sig === sig) return old.key
  } catch {
    /* storage বন্ধ */
  }
  const key = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('')
  try {
    sessionStorage.setItem('nr_order_key', JSON.stringify({ sig, key }))
  } catch {
    /* storage বন্ধ */
  }
  return key
}

/** অর্ডার হয়ে গেছে: পরেরবার একই জিনিস আবার কিনলেও সেটা নতুন অর্ডার */
export function clearRequestKey(): void {
  try {
    sessionStorage.removeItem('nr_order_key')
  } catch {
    /* storage বন্ধ */
  }
}

/**
 * পেমেন্ট গেটওয়েতে যাওয়া। আগে এই পাতার ঠিকানা অর্ডারের পাতা করা হয় — "Back" চাপলে খালি চেকআউট নয়, অর্ডার আর "Pay now" আসে।
 */
export function goToPayment(paymentUrl: string, orderPage: string): void {
  window.history.replaceState(null, '', orderPage)
  window.addEventListener('pageshow', (e) => e.persisted && window.location.reload())
  window.location.assign(paymentUrl)
}

/** বাংলাদেশি মোবাইল নম্বর: +880 / 880 / বাংলা অঙ্ক → 01XXXXXXXXX, ভুল হলে null */
export function normalizePhone(raw: string): string | null {
  const bn = '০১২৩৪৫৬৭৮৯'
  let d = raw.replace(/[০-৯]/g, (c) => String(bn.indexOf(c))).replace(/\D/g, '')
  if (d.startsWith('880')) d = d.slice(2)
  return /^01[3-9]\d{8}$/.test(d) ? d : null
}
