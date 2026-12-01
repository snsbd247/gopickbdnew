/**
 * মার্কেটিং ট্র্যাকিং (ফেজ ৭): Facebook Pixel + GTM dataLayer + GA4।
 * - Pixel ID / GTM / GA4 অ্যাডমিন থেকে আসে (public settings)।
 * - Purchase-এর event_id = অর্ডার নম্বর — সার্ভারের Conversions API-ও একই ID পাঠায়, তাই Facebook ডুপ্লিকেট বাদ দেয়।
 * - "কনফার্মের পরে Purchase" মোডে ব্রাউজার Purchase পাঠায় না (শুধু সার্ভার, স্টাফ কনফার্ম করলে)।
 */
import { initPixel, track } from './pixel'
import type { SiteSettings } from './types'

type DL = Record<string, unknown>
declare global {
  interface Window {
    dataLayer?: unknown[]
    gtag?: (...args: unknown[]) => void
  }
}

export interface TrackItem {
  id: number | string
  name: string
  price: number
  qty?: number
  variant?: string | null
}

const cfg = { gtm: false, ga4: null as string | null, purchaseOnConfirm: false, ready: false }
const loadedScripts = new Set<string>()
/** সেটিংস লোড হওয়ার আগের ইভেন্ট — init হলে পাঠানো হয় */
const pending: (() => void)[] = []
const run = (fn: () => void) => (cfg.ready ? fn() : void pending.push(fn))

function loadScript(src: string) {
  if (loadedScripts.has(src)) return
  loadedScripts.add(src)
  const s = document.createElement('script')
  s.async = true
  s.src = src
  document.head.appendChild(s)
}

/** একবার ডাকলেই হয় (বারবার ডাকলেও সমস্যা নেই)। pixelOverride: ল্যান্ডিং পেজের নিজের Pixel */
export function initAnalytics(s: Partial<SiteSettings> | undefined, pixelOverride?: string | null): void {
  if (!s) return
  initPixel(pixelOverride || s.pixel_id)
  cfg.purchaseOnConfirm = s.purchase_on === 'confirmed'

  if (s.gtm_id && /^GTM-[A-Z0-9]{4,12}$/.test(s.gtm_id) && !cfg.gtm) {
    window.dataLayer = window.dataLayer || []
    window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' })
    loadScript(`https://www.googletagmanager.com/gtm.js?id=${s.gtm_id}`)
    cfg.gtm = true
  }
  if (s.ga4_id && /^G-[A-Z0-9]{4,14}$/.test(s.ga4_id) && !cfg.ga4) {
    window.dataLayer = window.dataLayer || []
    window.gtag = function gtag() {
      // gtag.js আসল `arguments` অবজেক্ট চায়
      // eslint-disable-next-line prefer-rest-params
      window.dataLayer!.push(arguments)
    }
    window.gtag('js', new Date())
    window.gtag('config', s.ga4_id, { send_page_view: false })
    loadScript(`https://www.googletagmanager.com/gtag/js?id=${s.ga4_id}`)
    cfg.ga4 = s.ga4_id
  }
  if (!cfg.ready) {
    cfg.ready = true
    pending.splice(0).forEach((fn) => fn())
  }
}

function ga(event: string, params: DL) {
  if (cfg.gtm) {
    window.dataLayer!.push({ ecommerce: null })
    window.dataLayer!.push({ event, ...params })
  }
  if (cfg.ga4 && window.gtag) window.gtag('event', event, params)
}

const gaItems = (items: TrackItem[]) =>
  items.map((i) => ({ item_id: String(i.id), item_name: i.name, price: i.price, quantity: i.qty ?? 1, item_variant: i.variant ?? undefined }))

const total = (items: TrackItem[]) => items.reduce((s, i) => s + i.price * (i.qty ?? 1), 0)

export function pageView(path: string): void {
  run(() => {
    track('PageView')
    ga('page_view', { page_path: path, page_location: window.location.href, page_title: document.title })
  })
}

export function viewItem(item: TrackItem): void {
  run(() => viewItemNow(item))
}

function viewItemNow(item: TrackItem): void {
  track('ViewContent', { content_ids: [String(item.id)], content_type: 'product', content_name: item.name, currency: 'BDT', value: item.price })
  ga('view_item', { ecommerce: { currency: 'BDT', value: item.price, items: gaItems([item]) } })
}

export function addToCart(item: TrackItem): void {
  run(() => addToCartNow(item))
}

function addToCartNow(item: TrackItem): void {
  const value = item.price * (item.qty ?? 1)
  track('AddToCart', { content_ids: [String(item.id)], content_type: 'product', content_name: item.name, currency: 'BDT', value })
  ga('add_to_cart', { ecommerce: { currency: 'BDT', value, items: gaItems([item]) } })
}

export function beginCheckout(items: TrackItem[], value?: number): void {
  run(() => beginCheckoutNow(items, value))
}

function beginCheckoutNow(items: TrackItem[], value?: number): void {
  const v = value ?? total(items)
  track('InitiateCheckout', { content_ids: items.map((i) => String(i.id)), content_type: 'product', currency: 'BDT', value: v, num_items: items.reduce((s, i) => s + (i.qty ?? 1), 0) })
  ga('begin_checkout', { ecommerce: { currency: 'BDT', value: v, items: gaItems(items) } })
}

/** অর্ডার সফল — একই অর্ডারে একবারই (রিফ্রেশে আবার না) */
export function purchase(orderNo: string, value: number, items: TrackItem[]): void {
  const key = `nr_purchase_${orderNo}`
  if (sessionStorage.getItem(key)) return
  sessionStorage.setItem(key, '1')
  run(() => purchaseNow(orderNo, value, items))
}

function purchaseNow(orderNo: string, value: number, items: TrackItem[]): void {
  if (!cfg.purchaseOnConfirm) {
    track('Purchase', { content_ids: items.map((i) => String(i.id)), content_type: 'product', currency: 'BDT', value, num_items: items.reduce((s, i) => s + (i.qty ?? 1), 0) }, orderNo)
  }
  ga('purchase', { ecommerce: { transaction_id: orderNo, currency: 'BDT', value, items: gaItems(items) } })
}
