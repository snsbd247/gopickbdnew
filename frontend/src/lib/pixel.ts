/**
 * Facebook Pixel — ল্যান্ডিং পেজের নিজের Pixel ID (ফেজ ৩)।
 * সাইট-ওয়াইড পিক্সেল + Conversions API যোগ হবে ফেজ ৭-এ।
 */
import { loadTracker } from './loadTracker'

type Fbq = ((...args: unknown[]) => void) & { callMethod?: (...a: unknown[]) => void; disablePushState?: boolean; queue?: unknown[]; loaded?: boolean; version?: string; push?: unknown }

declare global {
  interface Window {
    fbq?: Fbq
    _fbq?: Fbq
  }
}

const inited = new Set<string>()

export function initPixel(id: string | null | undefined): void {
  if (!id || !/^\d{5,20}$/.test(id) || inited.has(id)) return
  if (!window.fbq) {
    const fbq: Fbq = function (...args: unknown[]) {
      if (fbq.callMethod) fbq.callMethod(...args)
      else fbq.queue!.push(args)
    } as Fbq
    fbq.queue = []
    fbq.loaded = true
    fbq.version = '2.0'
    fbq.push = fbq
    fbq.disablePushState = true // পেজ বদলালে PageView আমরাই পাঠাই; নইলে Facebook নিজে আরেকটা গোনে
    window.fbq = fbq
    window._fbq = fbq
    loadTracker('https://connect.facebook.net/en_US/fbevents.js') // ততক্ষণের ইভেন্ট queue-তে থাকে
  }
  window.fbq('init', id)
  inited.add(id)
}

export function track(event: 'PageView' | 'ViewContent' | 'InitiateCheckout' | 'Purchase' | 'AddToCart', params?: Record<string, unknown>, eventId?: string): void {
  if (!window.fbq || inited.size === 0) return
  window.fbq('track', event, params ?? {}, eventId ? { eventID: eventId } : undefined)
}
