import type { Bootstrap, Category, HomeData, Lang, Paginated, ProductCard, ProductPageData } from './types'

export class ApiError extends Error {
  status: number
  constructor(status: number, message: string) {
    super(message)
    this.status = status
  }
}

async function request<T>(path: string, lang: Lang, init?: RequestInit): Promise<T> {
  const sep = path.includes('?') ? '&' : '?'
  const res = await fetch(`/api/${path}${sep}lang=${lang}`, {
    ...init,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(init?.headers ?? {}) },
  })
  if (!res.ok) {
    throw new ApiError(res.status, `API ${res.status}`)
  }
  return res.json() as Promise<T>
}

export interface ProductFilters {
  category?: string
  q?: string
  sort?: string
  min_price?: string
  max_price?: string
  in_stock?: string
  page?: string
}

export const api = {
  bootstrap: (lang: Lang) => request<Bootstrap>('bootstrap', lang),
  home: (lang: Lang) => request<HomeData>('home', lang),
  products: (lang: Lang, f: ProductFilters) => {
    const qs = new URLSearchParams(Object.entries(f).filter(([, v]) => v !== undefined && v !== '') as [string, string][])
    return request<Paginated<ProductCard>>(`products?${qs.toString()}`, lang)
  },
  product: (lang: Lang, slug: string) => request<ProductPageData>(`products/${encodeURIComponent(slug)}`, lang),
  category: (lang: Lang, slug: string) => request<{ data: Category }>(`categories/${encodeURIComponent(slug)}`, lang),
  page: (lang: Lang, slug: string) =>
    request<{ data: { slug: string; title: string; content: string | null } }>(`pages/${encodeURIComponent(slug)}`, lang),
  subscribe: (lang: Lang, email: string, website: string) =>
    request<{ ok: boolean }>('newsletter', lang, { method: 'POST', body: JSON.stringify({ email, website }) }),
}
