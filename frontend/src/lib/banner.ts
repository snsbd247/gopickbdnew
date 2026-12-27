import type { Banner } from './types'

// সার্ভারের preload ট্যাগের (App/Services/Storefront/FirstPaint) সাথে হুবহু মিল রাখতে হবে, নইলে ব্যানার দুবার নামে
export const BANNER_SIZES = '(min-width: 1200px) 1152px, 100vw'

export function bannerSrcSet(b: Banner): string | undefined {
  const s = [b.image_sm && `${b.image_sm} 800w`, b.image_md && `${b.image_md} 1200w`].filter(Boolean)
  return s.length ? [...s, `${b.image} 1600w`].join(', ') : undefined
}
