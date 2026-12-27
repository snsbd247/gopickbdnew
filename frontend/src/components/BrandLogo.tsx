import { useSite } from '../hooks/useSite'
import type { Brand } from '../lib/types'

declare global {
  interface Window {
    __BRAND__?: Brand
  }
}

/**
 * দোকানের লোগো (ফেজ ৯ — White-label): অ্যাডমিন → Settings → General → Logo & icon থেকে।
 * লোগো না থাকলে দোকানের নাম লেখা হিসেবে দেখায়। কোডে কোনো দোকানের নাম/ছবি নেই।
 */
export default function BrandLogo({
  variant = 'wide',
  className = '',
  imgClassName = '',
  light = false,
}: {
  variant?: 'wide' | 'round'
  className?: string
  imgClassName?: string
  light?: boolean
}) {
  const { data } = useSite()
  const brand = data?.brand ?? window.__BRAND__ // সার্ভার পেজের সাথে পাঠায় (API আসার আগেই লোগো)
  const name = brand?.name ?? data?.settings.site_name ?? ''
  const src = variant === 'round' ? brand?.logo_round_sm ?? brand?.logo_round ?? brand?.logo : brand?.logo_sm ?? brand?.logo

  if (src) {
    // গোল লোগো ১:১ — মাপ দিলে জায়গা আগেই রাখা থাকে; চওড়া লোগোর মাপ সার্ভার পাঠায়
    const dims = variant === 'round' ? ({ width: 112, height: 112, loading: 'lazy' } as const) : brand?.logo_size ? { width: brand.logo_size[0], height: brand.logo_size[1] } : {}
    return <img src={src} alt={name} decoding="async" {...dims} className={`${imgClassName} ${className}`} />
  }
  if (!name) return <span className={className} aria-hidden />

  return (
    <span className={`font-heading text-2xl leading-none font-extrabold sm:text-3xl ${light ? 'text-white' : 'text-brand'} ${className}`}>
      {name}
    </span>
  )
}
