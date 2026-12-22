import { useCallback } from 'react'
import type { Lang } from '../lib/types'

// v1.39.0: English only. Old /bn/... links are sent to the same page without /bn.

/** /bn/product/x → /product/x */
export function stripLang(pathname: string): string {
  if (pathname === '/bn') return '/'
  return pathname.startsWith('/bn/') ? pathname.slice(3) : pathname
}

export function useLang(): Lang {
  return 'en'
}

export function useLp(): (path: string) => string {
  return useCallback((path: string) => path, [])
}
