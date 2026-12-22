import type { Lang } from './types'

/** English only since v1.39.0: digits stay as they are */
export function toLocaleDigits(value: string, _lang: Lang): string {
  return value
}

export function formatNumber(n: number, lang: Lang): string {
  const s = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 }).format(Math.round(n))
  return toLocaleDigits(s, lang)
}

export function formatPrice(n: number, lang: Lang): string {
  return `৳${formatNumber(n, lang)}`
}

export function waLink(number: string | null | undefined, text: string): string | null {
  if (!number) return null
  const digits = number.replace(/\D/g, '')
  return `https://wa.me/${digits}?text=${encodeURIComponent(text)}`
}
