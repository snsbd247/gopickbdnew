import { useQuery, useQueryClient } from '@tanstack/react-query'
import { createContext, useCallback, useContext, useMemo, type ReactNode } from 'react'
import { accountApi, ApiError, type User } from '../lib/api'

interface AuthState {
  user: User | null
  loading: boolean
  setUser: (u: User | null) => void
  logout: () => Promise<void>
}

const Ctx = createContext<AuthState | null>(null)

/** লগইন করা কাস্টমার (Sanctum session cookie) */
export function AuthProvider({ children }: { children: ReactNode }) {
  const qc = useQueryClient()
  const me = useQuery({
    queryKey: ['me'],
    queryFn: async () => {
      try {
        return (await accountApi.me()).user
      } catch (e) {
        if (e instanceof ApiError && e.status === 401) return null
        throw e
      }
    },
    staleTime: 5 * 60 * 1000,
    retry: false,
  })

  const setUser = useCallback((u: User | null) => qc.setQueryData(['me'], u), [qc])
  const logout = useCallback(async () => {
    await accountApi.logout().catch(() => undefined)
    qc.setQueryData(['me'], null)
    // আগের জনের দাম (ডিলার), কার্টের হিসাব আর অর্ডারের পাতা যেন পরের জন না দেখে
    qc.removeQueries({ predicate: (q) => !['me', 'bootstrap', 'home', 'account', 'quote'].includes(String(q.queryKey[0])), type: 'inactive' })
    qc.removeQueries({ queryKey: ['account'] })
    void qc.invalidateQueries({ queryKey: ['quote'] })
    // চেকআউটে মনে রাখা নাম/ফোন/ঠিকানা (CheckoutPage-এর SAVED key) — শেয়ার্ড ডিভাইসে পরের জনের কাছে না যায়
    try {
      localStorage.removeItem('nr_checkout_info_v1')
    } catch {
      /* storage বন্ধ থাকলে কিছু করার নেই */
    }
  }, [qc])

  const value = useMemo(() => ({ user: me.data ?? null, loading: me.isLoading, setUser, logout }), [me.data, me.isLoading, setUser, logout])

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth(): AuthState {
  const ctx = useContext(Ctx)
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider')
  return ctx
}
