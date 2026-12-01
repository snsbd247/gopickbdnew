import type { CSSProperties } from 'react'
import type { LandingData } from '../../lib/types'

/** ল্যান্ডিং পেজের রং (থিম) — Tailwind-এর CSS ভেরিয়েবল বদলে পুরো পেজে */
export function themeStyle(page: LandingData | undefined): CSSProperties {
  return {
    ['--color-brand' as string]: page?.theme.primary ?? '#8F2252',
    ['--color-hero' as string]: page?.theme.accent ?? '#C50F52',
  }
}
