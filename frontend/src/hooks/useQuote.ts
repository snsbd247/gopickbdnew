import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useCart } from '../context/CartContext'
import { api, type CartLineInput } from '../lib/api'
import { useLang } from './useLang'

/** কার্টের দাম/স্টক সার্ভার থেকে যাচাই (লোকাল দাম শুধু দেখানোর জন্য) */
export function useQuote(zoneId?: number | null, coupon?: string | null, phone?: string) {
  const lang = useLang()
  const { items } = useCart()
  const lines: CartLineInput[] = items.map((i) => ({ product_id: i.productId, variant_id: i.variantId, qty: i.qty }))

  return useQuery({
    queryKey: ['quote', lang, lines, zoneId ?? null, coupon ?? null, phone ?? ''],
    queryFn: () => api.quote(lang, lines, zoneId, coupon, phone),
    enabled: lines.length > 0,
    placeholderData: keepPreviousData,
    staleTime: 0,
  })
}
