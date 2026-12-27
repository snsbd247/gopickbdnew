/**
 * Pixel / GTM / GA4-এর স্ক্রিপ্ট (মিলে ~৩০০ KB) — v1.55.1 থেকে স্টোরের পেজ দেখা যাওয়ার পর নামে, যাতে ব্যানার আর পণ্য আগে আসে।
 * ইভেন্ট হারায় না: স্ক্রিপ্ট আসার আগে fbq/dataLayer-এর queue-তে জমা থাকে। দর্শক ছুঁলে বা স্ক্রল করলে তখনই নামে।
 * ল্যান্ডিং পেজ, চেকআউট আর অর্ডারের পেজে (বিজ্ঞাপনের টাকার হিসাব এখানে) দেরি করা হয় না।
 */
const seen = new Set<string>()
const waiting: string[] = []
let armed = false
let open = false

function add(src: string) {
  const s = document.createElement('script')
  s.async = true
  s.src = src
  document.head.appendChild(s)
}

const EVENTS = ['pointerdown', 'keydown', 'scroll', 'touchstart'] as const

function flush() {
  open = true
  EVENTS.forEach((e) => window.removeEventListener(e, flush))
  waiting.splice(0).forEach(add)
}

export function loadTracker(src: string): void {
  if (seen.has(src)) return
  seen.add(src)
  if (open || /^\/(lp|checkout|order)(\/|$)/.test(window.location.pathname)) {
    add(src)
    return
  }
  waiting.push(src)
  if (armed) return
  armed = true
  EVENTS.forEach((e) => window.addEventListener(e, flush, { passive: true }))
  const soon = () => window.setTimeout(flush, 1500)
  if (document.readyState === 'complete') soon()
  else window.addEventListener('load', soon, { once: true })
}
