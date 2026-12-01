import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'

/** ইচ্ছের তালিকা — আপাতত localStorage-এ (ফেজ ৪-এ অ্যাকাউন্টের সাথে সিঙ্ক হবে) */
interface WishlistState {
  ids: number[]
  has: (id: number) => boolean
  toggle: (id: number) => void
}

const KEY = 'nr_wishlist_v1'
const Ctx = createContext<WishlistState | null>(null)

export function WishlistProvider({ children }: { children: ReactNode }) {
  const [ids, setIds] = useState<number[]>(() => {
    try {
      const v = JSON.parse(localStorage.getItem(KEY) ?? '[]')
      return Array.isArray(v) ? v.filter((x) => typeof x === 'number') : []
    } catch {
      return []
    }
  })

  useEffect(() => {
    localStorage.setItem(KEY, JSON.stringify(ids))
  }, [ids])

  const toggle = useCallback((id: number) => {
    setIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]))
  }, [])

  const value = useMemo(() => ({ ids, has: (id: number) => ids.includes(id), toggle }), [ids, toggle])

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>
}

// eslint-disable-next-line react-refresh/only-export-components
export function useWishlist(): WishlistState {
  const ctx = useContext(Ctx)
  if (!ctx) throw new Error('useWishlist must be used inside WishlistProvider')
  return ctx
}
