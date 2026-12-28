import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import { addToCart as trackAddToCart } from '../lib/analytics'
import { qClamp } from '../lib/qty'

/**
 * গেস্ট কার্ট — localStorage-এ থাকে।
 * ফেজ ২-এ কার্ট পেজ, চেকআউট আর লগইন কাস্টমারের সার্ভার-সিঙ্ক যোগ হবে।
 * দাম এখানে শুধু দেখানোর জন্য; অর্ডারের সময় দাম সবসময় সার্ভারে আবার হিসাব হবে।
 */
export interface CartItem {
  productId: number
  variantId: number | null
  slug: string
  name: string
  image: string | null
  variantLabel: string | null
  price: number
  qty: number
  /** ওজনের পণ্য (plan.md §১৪.ঙ-ক) */
  unit?: string | null
  weighed?: boolean
  step?: number | null
  min?: number | null
}

interface CartState {
  items: CartItem[]
  count: number
  add: (item: Omit<CartItem, 'qty'>, qty?: number) => void
  remove: (productId: number, variantId: number | null) => void
  setQty: (productId: number, variantId: number | null, qty: number) => void
  clear: () => void
}

const KEY = 'nr_cart_v1'
const CartCtx = createContext<CartState | null>(null)

function load(): CartItem[] {
  try {
    const raw = localStorage.getItem(KEY)
    const parsed = raw ? (JSON.parse(raw) as CartItem[]) : []
    return Array.isArray(parsed) ? parsed.filter((i) => i && typeof i.productId === 'number' && i.qty > 0) : []
  } catch {
    return []
  }
}

export function CartProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<CartItem[]>(load)

  useEffect(() => {
    localStorage.setItem(KEY, JSON.stringify(items))
  }, [items])

  // আরেক ট্যাবে কার্ট বদলালে এখানেও (নইলে দুই ট্যাব একে অন্যের কার্ট মুছে দেয়)
  useEffect(() => {
    const onStorage = (e: StorageEvent) => {
      if (e.key === KEY || e.key === null) setItems((prev) => (JSON.stringify(prev) === (e.newValue ?? '[]') ? prev : load()))
    }
    window.addEventListener('storage', onStorage)
    return () => window.removeEventListener('storage', onStorage)
  }, [])

  const same = (a: CartItem, productId: number, variantId: number | null) =>
    a.productId === productId && a.variantId === variantId

  const add = useCallback((item: Omit<CartItem, 'qty'>, qty = 1) => {
    trackAddToCart({ id: item.productId, name: item.name, price: item.price, qty, variant: item.variantLabel })
    setItems((prev) => {
      const found = prev.find((i) => same(i, item.productId, item.variantId))
      if (found) {
        return prev.map((i) => (same(i, item.productId, item.variantId) ? { ...i, qty: qClamp(i, i.qty + qty) } : i))
      }
      return [...prev, { ...item, qty: qClamp(item, qty) }]
    })
  }, [])

  const remove = useCallback((productId: number, variantId: number | null) => {
    setItems((prev) => prev.filter((i) => !same(i, productId, variantId)))
  }, [])

  const setQty = useCallback((productId: number, variantId: number | null, qty: number) => {
    setItems((prev) =>
      prev.map((i) => (same(i, productId, variantId) ? { ...i, qty: qClamp(i, qty) } : i)),
    )
  }, [])

  const clear = useCallback(() => setItems([]), [])

  const value = useMemo<CartState>(
    () => ({ items, count: items.reduce((s, i) => s + (i.weighed ? 1 : i.qty), 0), add, remove, setQty, clear }),
    [items, add, remove, setQty, clear],
  )

  return <CartCtx.Provider value={value}>{children}</CartCtx.Provider>
}

// eslint-disable-next-line react-refresh/only-export-components
export function useCart(): CartState {
  const ctx = useContext(CartCtx)
  if (!ctx) throw new Error('useCart must be used inside CartProvider')
  return ctx
}
