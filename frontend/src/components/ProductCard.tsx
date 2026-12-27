import { useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router-dom'
import { useCart } from '../context/CartContext'
import { useWishlist } from '../context/WishlistContext'
import { useLang, useLp } from '../hooks/useLang'
import { announce, flyToCart } from '../lib/flyToCart'
import { formatNumber, formatPrice, toLocaleDigits } from '../lib/format'
import type { ProductCard as P } from '../lib/types'
import { qMin } from '../lib/qty'
import { IconCart, IconHeart, IconStar } from './Icons'

export default function ProductCard({ product }: { product: P }) {
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const navigate = useNavigate()
  const cart = useCart()
  const wish = useWishlist()
  const imgBox = useRef<HTMLAnchorElement>(null)
  const href = lp(`/product/${product.slug}`)
  const liked = wish.has(product.id)
  const image = product.image_sm ?? product.image

  const addToCart = () => {
    // ভ্যারিয়েন্ট থাকলে সাইজ বাছাই করতে ডিটেইল পেজে পাঠাই
    if (product.has_variants) {
      navigate(href)
      return
    }
    cart.add({
      productId: product.id,
      variantId: null,
      slug: product.slug,
      name: product.name,
      image,
      variantLabel: null,
      price: product.final_price,
      unit: product.unit ?? null,
      weighed: !!product.weighed,
      step: product.qty_step ?? null,
      min: product.qty_min ?? null,
    }, qMin({ weighed: !!product.weighed, step: product.qty_step, min: product.qty_min }))
    flyToCart(imgBox.current, image)
    announce(t('product.added'))
  }

  return (
    <article className="group flex flex-col overflow-hidden rounded-xl border border-line bg-white shadow-[0_2px_8px_color-mix(in_srgb,var(--color-brand)_6%,transparent)]">
      <div className="relative">
        <Link ref={imgBox} to={href} className="block aspect-[5/4] overflow-hidden bg-pink-25 m3:max-sm:aspect-square">
          {image && (
            <img
              src={image}
              alt={product.name}
              loading="lazy"
              decoding="async"
              width={500}
              height={400}
              className="h-full w-full object-cover transition duration-300 group-hover:scale-105"
            />
          )}
        </Link>
        {product.discount_percent > 0 && (
          <span className="absolute top-2.5 left-2.5 rounded-full bg-sale px-2.5 py-0.5 text-[13px] font-bold text-white m3:max-sm:top-1.5 m3:max-sm:left-1.5 m3:max-sm:px-1.5 m3:max-sm:text-[10px]">
            {product.flash ? '⚡ ' : ''}-{formatNumber(product.discount_percent, lang)}%
          </span>
        )}
        <button
          type="button"
          onClick={() => wish.toggle(product.id)}
          aria-pressed={liked}
          aria-label={liked ? t('product.wishlist_remove') : t('product.wishlist_add')}
          className="absolute top-2 right-2 flex h-9 w-9 items-center justify-center rounded-full bg-white text-brand shadow-sm m3:max-sm:top-1 m3:max-sm:right-1 m3:max-sm:h-7 m3:max-sm:w-7 m3:max-sm:[&_svg]:size-3.5"
        >
          <IconHeart size={18} filled={liked} />
        </button>
      </div>
      <div className="flex flex-1 flex-col gap-1.5 p-3 sm:px-3.5 sm:pt-3 sm:pb-3.5 m3:max-sm:gap-1 m3:max-sm:p-2">
        <h3 className="line-clamp-2 min-h-[2.9em] text-[15px] leading-snug font-medium sm:text-base m3:max-sm:text-[12.5px]">
          <Link to={href} className="text-ink no-underline hover:text-brand">
            {product.name}
          </Link>
        </h3>
        <div className="mt-auto flex items-end justify-between gap-2 m3:max-sm:gap-1">
          <div className="flex min-w-0 flex-col gap-1">
            <div className="flex flex-wrap items-baseline gap-x-2">
              <span className="text-lg font-bold text-brand sm:text-[19px] m3:max-sm:text-sm">{formatPrice(product.final_price, lang)}{product.unit && <small className="text-sm font-semibold">/{product.unit}</small>}</span>
              {product.discount_percent > 0 && (
                <span className="text-sm text-muted-2 line-through m3:max-sm:text-[11px]">{formatPrice(product.price, lang)}</span>
              )}
            </div>
            {product.rating !== null && product.reviews_count > 0 && (
              <span className="flex items-center gap-1 text-sm text-muted m3:max-sm:text-[11px]">
                <IconStar className="text-star" />
                {toLocaleDigits(product.rating.toFixed(1), lang)} ({formatNumber(product.reviews_count, lang)})
              </span>
            )}
          </div>
          <button
            type="button"
            onClick={addToCart}
            disabled={!product.in_stock && !product.preorder}
            aria-label={product.in_stock || !product.preorder ? t('product.add_to_cart') : t('product.preorder_now')}
            title={product.in_stock ? t('product.add_to_cart') : product.preorder ? t('product.preorder_now') : t('product.out_of_stock')}
            className="btn-glass flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-brand-deep text-white hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-40 m3:max-sm:h-8 m3:max-sm:w-8 m3:max-sm:rounded-md m3:max-sm:[&_svg]:size-4"
          >
            <IconCart size={22} />
          </button>
        </div>
      </div>
    </article>
  )
}
