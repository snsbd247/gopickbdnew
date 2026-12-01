import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import { useLang } from './useLang'

/** সাইটের সেটিংস + মেনুর ক্যাটাগরি (সব পেজে লাগে, তাই লম্বা সময় ক্যাশ) */
export function useSite() {
  const lang = useLang()
  return useQuery({
    queryKey: ['bootstrap', lang],
    queryFn: () => api.bootstrap(lang),
    staleTime: 10 * 60 * 1000,
  })
}
