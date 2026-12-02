/**
 * Add to Cart চাপলে প্রোডাক্টের ছবি বাঁকা পথে উড়ে হেডারের কার্ট আইকনে যায়, তারপর আইকন লাফায়
 * (মালিকের নির্দেশ, 2026-12-02 — "Added to cart" লেখার বদলে)।
 * লক্ষ্য: `[data-cart-target]` (Header-এর কার্ট লিংক)। "কম অ্যানিমেশন" সেটিং-এ শুধু আইকন লাফায়।
 */
const visible = (el: Element) => {
  const r = el.getBoundingClientRect()
  return r.width > 0 && r.height > 0
}

function bump(target: Element) {
  target.classList.remove('nr-cart-bump')
  void (target as HTMLElement).offsetWidth // অ্যানিমেশন আবার শুরু করতে
  target.classList.add('nr-cart-bump')
  window.setTimeout(() => target.classList.remove('nr-cart-bump'), 600)
}

export function flyToCart(from: Element | null | undefined, image?: string | null) {
  const target = Array.from(document.querySelectorAll('[data-cart-target]')).find(visible)
  if (!target) return
  const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
  if (reduce || !from || !visible(from) || typeof document.body.animate !== 'function') {
    bump(target)
    return
  }

  const s = from.getBoundingClientRect()
  const t = target.getBoundingClientRect()
  const size = Math.max(48, Math.min(110, s.width, s.height))

  const el = document.createElement(image ? 'img' : 'div')
  el.className = 'nr-fly'
  el.setAttribute('aria-hidden', 'true')
  if (image) (el as HTMLImageElement).src = image
  else el.style.background = 'var(--color-brand)'
  Object.assign(el.style, {
    width: `${size}px`,
    height: `${size}px`,
    left: `${s.left + s.width / 2 - size / 2}px`,
    top: `${s.top + s.height / 2 - size / 2}px`,
  })
  document.body.appendChild(el)

  const dx = t.left + t.width / 2 - (s.left + s.width / 2)
  const dy = t.top + t.height / 2 - (s.top + s.height / 2)
  const lift = Math.min(-60, dy * 0.4 - 80) // উপরে উঠে বাঁক নিয়ে নামে

  const anim = el.animate(
    [
      { transform: 'translate(0, 0) scale(1)', opacity: 1, offset: 0 },
      { transform: `translate(${dx * 0.35}px, ${lift}px) scale(0.75)`, opacity: 1, offset: 0.4 },
      { transform: `translate(${dx}px, ${dy}px) scale(0.15)`, opacity: 0.5, offset: 1 },
    ],
    { duration: 750, easing: 'cubic-bezier(.45,.05,.35,1)', fill: 'forwards' },
  )
  const done = () => {
    el.remove()
    bump(target)
  }
  anim.onfinish = done
  anim.oncancel = done
}

/** স্ক্রিন রিডারের জন্য ঘোষণা (চোখে দেখা যায় না) */
export function announce(message: string) {
  let live = document.getElementById('nr-live')
  if (!live) {
    live = document.createElement('div')
    live.id = 'nr-live'
    live.setAttribute('role', 'status')
    live.setAttribute('aria-live', 'polite')
    live.className = 'sr-only'
    document.body.appendChild(live)
  }
  live.textContent = ''
  window.setTimeout(() => (live!.textContent = message), 50)
}
