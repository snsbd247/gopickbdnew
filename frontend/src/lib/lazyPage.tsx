import { lazy, useState, type ComponentType } from 'react'

/**
 * React.lazy-র মতোই, কিন্তু আগে preload() হয়ে থাকলে সরাসরি রেন্ডার হয় — Suspense-এর ঘোরার চিহ্ন এক মুহূর্তও আসে না।
 * কোনটা দেখানো হবে সেটা mount-এর সময় একবারই ঠিক হয়, তাই পরে JS এসে গেলেও পেজ নতুন করে শুরু হয় না।
 */
export function lazyPage<P extends object>(load: () => Promise<{ default: ComponentType<P> }>) {
  let ready: ComponentType<P> | null = null
  const get = () => load().then((m) => {
    ready = m.default
    return m
  })
  const Lazy = lazy(get) as unknown as ComponentType<P>
  function Page(props: P) {
    const [C] = useState<ComponentType<P>>(() => ready ?? Lazy)
    return <C {...props} />
  }
  Page.preload = (): Promise<unknown> => get()
  return Page
}
