import type { Lang } from './types'

const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']

/** বাংলায় সংখ্যা: 1280 → ১,২৮০ */
export function toLocaleDigits(value: string, lang: Lang): string {
  return lang === 'bn' ? value.replace(/\d/g, (d) => BN_DIGITS[Number(d)]) : value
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
