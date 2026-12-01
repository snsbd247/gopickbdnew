/**
 * নিজস্ব ভিজিটর গণনা (অ্যাডমিনের Visitors পেজ)।
 * ব্রাউজারে একটা র‍্যান্ডম ID (localStorage) আর সেশন ID (sessionStorage) — নাম/ফোন/IP কিছুই যায় না।
 */
import { api, getUtm } from './api'

function rid(): string {
  return typeof crypto !== 'undefined' && 'randomUUID' in crypto
    ? crypto.randomUUID()
    : Math.random().toString(36).slice(2) + Date.now().toString(36)
}

function stored(storage: Storage, key: string): string {
  try {
    let v = storage.getItem(key)
    if (!v) {
      v = rid()
      storage.setItem(key, v)
    }
    return v
  } catch {
    return rid()
  }
}

let firstHit = true

export function trackVisit(path: string, lang?: string): void {
  const utm = getUtm()
  // রেফারার শুধু সেশনের প্রথম পেজে অর্থবহ (পরেরগুলো নিজের সাইট)
  const referrer = firstHit ? document.referrer || undefined : undefined
  firstHit = false
  void api
    .visit({
      vid: stored(localStorage, 'nr_vid'),
      sid: stored(sessionStorage, 'nr_sid'),
      path,
      referrer,
      utm_source: utm.utm_source,
      utm_campaign: utm.utm_campaign,
      lang,
    })
    .catch(() => undefined)
}
