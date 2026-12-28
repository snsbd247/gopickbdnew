import { useEffect } from 'react'
import { useSite } from './useSite'

/**
 * ডেটা আসার পর ব্রাউজার ট্যাবের শিরোনাম: "পেজের নাম | দোকানের নাম" (দোকানের নাম সেটিং থেকে, কোডে নয়)।
 * GA-র page_view-এ সঠিক page_title যায়। পেজ ছাড়লে দোকানের নাম
 * (আগের শিরোনাম নয়: সরাসরি পণ্যের লিংকে ঢুকলে সেটা পণ্যের নামই থাকত)।
 */
export function useDocumentTitle(title: string | null | undefined) {
  const { data } = useSite()
  const shop = data?.brand?.name ?? data?.settings.site_name ?? ''
  useEffect(() => {
    if (!title) return
    const prev = document.title
    document.title = shop && shop !== title ? `${title} | ${shop}` : title
    return () => {
      document.title = shop || prev
    }
  }, [title, shop])
}
