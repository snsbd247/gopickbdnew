import { toLocaleDigits } from './format'
import type { Lang } from './types'

/**
 * ওজনে বিক্রি (plan.md §১৪.ঙ-ক): ওজনের পণ্যে দশমিক পরিমাণ (1.25 kg), ধাপে ধাপে।
 * পিসের পণ্যে আগের মতো ১, ২, ৩। শেষ হিসাব সবসময় সার্ভারে।
 */
export interface QtyRule {
  weighed?: boolean
  step?: number | null
  min?: number | null
}

const r3 = (v: number) => Math.round(v * 1000) / 1000

export const qStep = (r: QtyRule): number => (r.weighed ? r.step || 0.25 : 1)
export const qMin = (r: QtyRule): number => (r.weighed ? r.min || qStep(r) : 1)
/** সার্ভারের সীমা (PriceCalculator::MAX_QTY_PER_LINE) — এর বেশি হলে পুরো কার্টের হিসাব আটকে যেত */
export const qMax = 20

export function qClamp(r: QtyRule, v: number): number {
  const n = r.weighed ? r3(v) : Math.round(v)
  return Math.max(qMin(r), Math.min(qMax, n))
}

/** অর্ডারের পাতায় পরিমাণ: 1.25 থাকে 1.25 (formatNumber পূর্ণ সংখ্যা করে ফেলে) */
export const qText = (v: number): string => String(r3(Number(v)))

/** "2", "1.25 kg" (ভাষা অনুযায়ী অঙ্ক) */
export function qFmt(v: number, unit: string | null | undefined, lang: Lang): string {
  const s = String(r3(v))
  return toLocaleDigits(s, lang) + (unit ? ` ${unit}` : '')
}
