import { useCallback } from 'react'
import { useLocation } from 'react-router-dom'
import type { Lang } from '../lib/types'

export function langFromPath(pathname: string): Lang {
  return pathname === '/bn' || pathname.startsWith('/bn/') ? 'bn' : 'en'
}

/** /bn/product/x → /product/x */
export function stripLang(pathname: string): string {
  if (pathname === '/bn') return '/'
  return pathname.startsWith('/bn/') ? pathname.slice(3) : pathname
}

export function useLang(): Lang {
  return langFromPath(useLocation().pathname)
}

/** বর্তমান ভাষা অনুযায়ী লিংক: lp('/product/x') → '/bn/product/x' (বাংলায়) */
export function useLp(): (path: string) => string {
  const lang = useLang()
  return useCallback(
    (path: string) => {
      if (!path.startsWith('/')) return path
      if (lang === 'en') return path
      return path === '/' ? '/bn' : `/bn${path}`
    },
    [lang],
  )
}

export function switchLangPath(pathname: string, search: string, to: Lang): string {
  const base = stripLang(pathname)
  const path = to === 'bn' ? (base === '/' ? '/bn' : `/bn${base}`) : base
  return path + search
}
