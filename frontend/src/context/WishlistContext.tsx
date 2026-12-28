import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { accountApi } from '../lib/api'
import { useAuth } from './AuthContext'

/**
 * ইচ্ছের তালিকা: গেস্ট হলে localStorage, লগইন থাকলে সার্ভারে।
 * লগইনের পর লোকাল তালিকা সার্ভারে মিলিয়ে দেয়া হয়।
 */
interface WishlistState {
  ids: number[]
  has: (id: number) => boolean
  toggle: (id: number) => void
}

const KEY = 'nr_wishlist_v1'
const Ctx = createContext<WishlistState | null>(null)

function loadLocal(): number[] {
  try {
    const v = JSON.parse(localStorage.getItem(KEY) ?? '[]')
    return Array.isArray(v) ? v.filter((x) => typeof x === 'number') : []
  } catch {
    return []
  }
}

export function WishlistProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth()
  const [ids, setIds] = useState<number[]>(loadLocal)
  const syncedFor = useRef<number | null>(null)

  // লগইনের পর একবার: লোকাল → সার্ভার মিলানো
  useEffect(() => {
    if (!user || syncedFor.current === user.id) return
    syncedFor.current = user.id
    accountApi
      .syncWishlist(loadLocal())
      .then((r) => {
        setIds(r.ids)
        localStorage.removeItem(KEY)
      })
      .catch(() => undefined)
  }, [user])

  // লগআউট: আগের জনের তালিকা এই ব্রাউজারে থাকে না
  const [last, setLast] = useState(user?.id ?? null)
  if ((user?.id ?? null) !== last) {
    setLast(user?.id ?? null)
    if (!user) setIds([])
  }
  useEffect(() => {
    if (!user) syncedFor.current = null
  }, [user])

  useEffect(() => {
    if (!user) localStorage.setItem(KEY, JSON.stringify(ids))
  }, [ids, user])

  const toggle = useCallback(
    (id: number) => {
      // API কল updater-এর বাইরে (StrictMode-এ updater দুবার চলে — কল দুবার যেত)
      const removing = ids.includes(id)
      setIds((prev) => (removing ? prev.filter((x) => x !== id) : prev.includes(id) ? prev : [...prev, id]))
      if (user) void accountApi.syncWishlist(removing ? [] : [id], removing ? [id] : []).catch(() => undefined)
    },
    [user, ids],
  )

  const value = useMemo(() => ({ ids, has: (id: number) => ids.includes(id), toggle }), [ids, toggle])

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>
}

// eslint-disable-next-line react-refresh/only-export-components
export function useWishlist(): WishlistState {
  const ctx = useContext(Ctx)
  if (!ctx) throw new Error('useWishlist must be used inside WishlistProvider')
  return ctx
}
