import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query'
import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router-dom'
import { api, ApiError, clearRequestKey, getUtm, goToPayment, normalizePhone, requestKey } from '../../lib/api'
import { formatNumber, formatPrice } from '../../lib/format'
import { beginCheckout } from '../../lib/analytics'
import { showFirstError } from '../../lib/formErrors'
import type { LandingData, PayMethod } from '../../lib/types'

/** যে কী-গুলোর জন্য ফর্মে নিজস্ব এরর-জায়গা আছে */
const SHOWN = ['package', 'variant_id', 'name', 'phone', 'address', 'delivery_zone_id']

/** ল্যান্ডিং পেজের ভেতরের অর্ডার ফর্ম — কার্ট ছাড়া সরাসরি অর্ডার */
export default function LandingOrderForm({ page, title, buttonText }: { page: LandingData; title?: string; buttonText?: string }) {
  const { t } = useTranslation()
  const lang = page.locale
  const navigate = useNavigate()
  const hasPackages = page.packages.length > 0

  const [pkg, setPkg] = useState<number | null>(hasPackages ? (page.packages.length > 1 ? 1 : 0) : null)
  const [qty, setQty] = useState(1)
  const [variantId, setVariantId] = useState<number | null>(page.product.variants.find((v) => v.in_stock)?.id ?? null)
  const [zoneId, setZoneId] = useState<number | null>(page.zones.length === 1 ? page.zones[0].id : null)
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [address, setAddress] = useState('')
  const [website, setWebsite] = useState('')
  const [payMethod, setPayMethod] = useState<PayMethod>('cod')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const savedDraft = useRef<string>('')
  const startedCheckout = useRef(false)

  const quote = useQuery({
    queryKey: ['lp-quote', page.slug, pkg, qty, variantId, zoneId],
    queryFn: () => api.landingQuote(page.slug, { package: pkg, qty, variant_id: variantId, delivery_zone_id: zoneId }),
    placeholderData: keepPreviousData,
  })

  const phoneNorm = normalizePhone(phone)

  // নম্বর লিখে চলে গেলে ইনকমপ্লিট অর্ডার হিসেবে সেভ (স্টাফ ফোন করবে)
  useEffect(() => {
    if (!phoneNorm) return
    const key = [phoneNorm, name, address, pkg, qty].join('|')
    if (key === savedDraft.current) return
    const id = window.setTimeout(() => {
      savedDraft.current = key
      void api
        .incomplete({
          phone: phoneNorm,
          name: name || undefined,
          address: address || undefined,
          landing_slug: page.slug,
          items: [{ product_id: page.product.id, variant_id: variantId, qty: quote.data?.qty ?? qty, name: page.product.name }],
        })
        .catch(() => undefined)
    }, 1500)
    return () => window.clearTimeout(id)
  }, [phoneNorm, name, address, pkg, qty, variantId, page, quote.data?.qty])

  const place = useMutation({
    mutationFn: () => {
      const form = {
        name: name.trim(),
        phone: phoneNorm,
        address: address.trim(),
        delivery_zone_id: zoneId,
        package: pkg,
        qty,
        variant_id: variantId,
        payment_method: payMethod,
        website,
        ...getUtm(),
      }
      return api.landingOrder(page.slug, { ...form, request_key: requestKey({ lp: page.slug, ...form }) })
    },
    onSuccess: (res) => {
      clearRequestKey()
      const orderPage = `/lp/${page.slug}/thank-you?o=${encodeURIComponent(res.order_no)}&t=${res.token}`
      if (res.payment_url) {
        goToPayment(res.payment_url, orderPage)
        return
      }
      navigate(orderPage, { replace: true })
    },
    onError: (e) => {
      if (e instanceof ApiError && e.status === 422) {
        const next: Record<string, string> = Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0]]))
        // ফর্মে যে কী-র জায়গা নেই (payment_method, website…), তার প্রথম বার্তা সাধারণ এররে
        if (!Object.keys(next).some((k) => SHOWN.includes(k) || k.startsWith('items'))) {
          next.form = Object.values(next)[0] || e.message || t('common.error')
        }
        setErrors(next)
      } else if (e instanceof ApiError && e.status === 429) {
        setErrors({ form: t('common.too_many') })
      } else {
        setErrors({ form: t('common.error') })
      }
      showFirstError('#order')
    },
  })

  const onFocusForm = () => {
    if (!startedCheckout.current) {
      startedCheckout.current = true
      beginCheckout([{ id: page.product.id, name: page.product.name, price: page.product.unit_price }], quote.data?.total)
    }
  }

  const submit = (e: FormEvent) => {
    e.preventDefault()
    // অর্ডার চলছে বা হয়ে গেছে (পেমেন্ট পেজে যাচ্ছে) — দ্বিতীয়বার নয়
    if (place.isPending || place.isSuccess) return
    const er: Record<string, string> = {}
    if (name.trim().length < 2) er.name = t('checkout.required')
    if (!phoneNorm) er.phone = t('checkout.invalid_phone')
    if (address.trim().length < 8) er.address = t('checkout.required')
    if (!zoneId) er.delivery_zone_id = t('checkout.choose_area')
    if (page.product.has_variants && !variantId) er.variant_id = t('landing.choose_option')
    setErrors(er)
    if (!Object.keys(er).length) place.mutate()
    else showFirstError('#order')
  }

  const fixed = (k: string) => setErrors((er) => (er[k] ? { ...er, [k]: '' } : er))

  const q = quote.data
  const field = 'h-12 w-full rounded-xl border border-line-strong bg-white px-4 outline-none focus:border-brand'
  const pill = (active: boolean) =>
    `btn-glass h-12 rounded-full text-[14px] transition ${active ? 'bg-brand font-bold text-white' : 'border border-line-strong bg-white text-ink'}`
  const err = (k: string) => (errors[k] ? <p role="alert" className="mt-1 text-sm text-hero">{errors[k]}</p> : null)
  const lineErr = Object.entries({ ...(q?.errors ?? {}), ...errors }).find(([k]) => k.startsWith('items'))?.[1]

  if (!page.product.in_stock) {
    return (
      <section id="order" className="mx-3 my-4 rounded-2xl border-2 border-brand p-6 text-center font-semibold text-hero">
        {t('landing.out_of_stock')}
      </section>
    )
  }

  return (
    <section id="order" className="mx-3 my-4 scroll-mt-4 rounded-[18px] border-2 border-brand bg-white px-4 py-6">
      <h2 className="heading mb-5 text-center text-[19px] text-brand">{title || t('landing.order_title')}</h2>
      <form onSubmit={submit} onFocus={onFocusForm} noValidate className="flex flex-col gap-4">
        {hasPackages ? (
          <fieldset className="flex flex-col gap-2.5">
            <legend className="mb-2 font-semibold">{t('landing.choose_package')}</legend>
            {page.packages.map((p, i) => (
              <label key={i} className={`flex cursor-pointer items-center justify-between gap-3 rounded-xl p-3.5 ${pkg === i ? 'border-2 border-brand bg-pink-50' : 'border border-line-strong'}`}>
                <span className="flex items-center gap-3">
                  <input type="radio" name="pkg" checked={pkg === i} onChange={() => setPkg(i)} className="h-5 w-5 accent-brand" />
                  <span className="flex flex-col">
                    <span className="font-bold">{p.label}</span>
                    {p.note && <span className="text-[12.5px] text-muted">{p.note}</span>}
                  </span>
                </span>
                <span className="text-lg font-extrabold whitespace-nowrap text-brand">{formatPrice(p.price, lang)}</span>
              </label>
            ))}
            {err('package')}
          </fieldset>
        ) : (
          <div className="flex items-center justify-between rounded-xl bg-pink-25 px-4 py-3">
            <span>
              <span className="text-xl font-extrabold text-brand">{formatPrice(page.product.unit_price, lang)}</span>{' '}
              <span className="text-sm text-muted">{t('landing.per_piece')}</span>
              {page.product.unit_price < page.product.regular_price && (
                <span className="ml-2 text-sm text-muted-2 line-through">{formatPrice(page.product.regular_price, lang)}</span>
              )}
            </span>
            <div className="flex items-center rounded-full border border-line-strong bg-white" role="group" aria-label={t('landing.quantity')}>
              <button type="button" aria-label={t('product.decrease')} onClick={() => setQty((v) => Math.max(1, v - 1))} className="h-10 w-10 text-xl text-brand">−</button>
              <span className="w-7 text-center font-bold">{formatNumber(qty, lang)}</span>
              <button type="button" aria-label={t('product.increase')} disabled={qty >= 10} onClick={() => setQty((v) => Math.min(10, v + 1))} className="h-10 w-10 text-xl text-brand disabled:opacity-30">+</button>
            </div>
          </div>
        )}

        {page.product.has_variants && (
          <div>
            <label htmlFor="lp-variant" className="mb-1.5 block font-semibold">{t('landing.choose_option')}</label>
            <select id="lp-variant" value={variantId ?? ''} onChange={(e) => { setVariantId(Number(e.target.value) || null); fixed('variant_id') }} className={field}>
              {page.product.variants.map((v) => (
                <option key={v.id} value={v.id} disabled={!v.in_stock}>
                  {v.label}
                </option>
              ))}
            </select>
            {err('variant_id')}
          </div>
        )}

        <div>
          <label htmlFor="lp-name" className="mb-1.5 block font-semibold">{t('checkout.name')}</label>
          <input id="lp-name" autoComplete="name" value={name} onChange={(e) => { setName(e.target.value); fixed('name') }} className={field} />
          {err('name')}
        </div>
        <div>
          <label htmlFor="lp-phone" className="mb-1.5 block font-semibold">{t('checkout.phone')}</label>
          <input id="lp-phone" type="tel" inputMode="tel" autoComplete="tel" placeholder="01XXXXXXXXX" value={phone} onChange={(e) => { setPhone(e.target.value); fixed('phone') }} className={field} />
          {err('phone')}
        </div>
        <div>
          <label htmlFor="lp-address" className="mb-1.5 block font-semibold">{t('checkout.address')}</label>
          <textarea id="lp-address" rows={2} autoComplete="street-address" placeholder={t('checkout.address_ph')} value={address} onChange={(e) => { setAddress(e.target.value); fixed('address') }} className="w-full rounded-xl border border-line-strong px-4 py-3 outline-none focus:border-brand" />
          {err('address')}
        </div>
        <input type="text" value={website} onChange={(e) => setWebsite(e.target.value)} tabIndex={-1} autoComplete="off" aria-hidden className="hidden" />

        <fieldset>
          <legend className="sr-only">{t('checkout.area')}</legend>
          <div className="grid grid-cols-2 gap-2.5">
            {page.zones.map((z) => (
              <button key={z.id} type="button" aria-pressed={zoneId === z.id} onClick={() => { setZoneId(z.id); fixed('delivery_zone_id') }} className={pill(zoneId === z.id)}>
                {z.name}
              </button>
            ))}
          </div>
          {err('delivery_zone_id')}
        </fieldset>

        <div className="grid grid-cols-2 gap-2.5">
          <button type="button" aria-pressed={payMethod === 'cod'} onClick={() => setPayMethod('cod')} className={pill(payMethod === 'cod')}>{t('checkout.cod')}</button>
          <button type="button" aria-pressed={payMethod === 'bkash'} disabled={!page.bkash_enabled} onClick={() => setPayMethod('bkash')}
            className={`${pill(payMethod === 'bkash')} ${page.bkash_enabled ? '' : 'cursor-not-allowed opacity-50'}`} title={page.bkash_enabled ? undefined : t('checkout.coming_soon')}>
            {t('checkout.bkash')}
          </button>
          {(page.gateways ?? []).map((g) => (
            <button key={g} type="button" aria-pressed={payMethod === g} onClick={() => setPayMethod(g)} className={pill(payMethod === g)}>
              {t(`checkout.${g}`)}
            </button>
          ))}
        </div>

        <dl className="flex flex-col gap-2 rounded-xl bg-pink-25 px-4 py-3.5 text-[14px]">
          <div className="flex justify-between"><dt>{t('landing.product')}</dt><dd>{q ? formatPrice(q.subtotal, lang) : '…'}</dd></div>
          <div className="flex justify-between">
            <dt>{t('landing.delivery')}</dt>
            <dd>{!zoneId && !q?.free_delivery ? '—' : q ? (q.delivery_charge === 0 ? t('landing.free') : formatPrice(q.delivery_charge, lang)) : '…'}</dd>
          </div>
          {(q?.vat ?? 0) > 0 && (
            <div className="flex justify-between text-sm text-muted"><dt>{q!.vat_inclusive ? t('checkout.vat_included') : t('checkout.vat')}</dt><dd>{q!.vat_inclusive ? '' : '+'}{formatPrice(q!.vat!, lang)}</dd></div>
            )}
          <div className="flex justify-between border-t border-dashed border-brand-border pt-2 text-[15.5px] font-extrabold text-brand">
            <dt>{t('landing.total')}</dt>
            <dd>{q ? formatPrice(q.total, lang) : '…'}</dd>
          </div>
        </dl>
        {page.bkash_enabled && page.require_advance && payMethod === 'cod' && (q?.delivery_charge ?? 0) > 0 && (
          <p role="note" className="rounded-xl bg-pink-50 p-3 text-sm text-brand-deep">{t('payment.advance_note', { amount: formatPrice(q!.delivery_charge, lang) })}</p>
        )}
        {lineErr && <p role="alert" className="text-sm font-semibold text-hero">{lineErr}</p>}
        {errors.form && <p role="alert" className="text-sm text-hero">{errors.form}</p>}

        <button type="submit" disabled={place.isPending || place.isSuccess} className="btn-pill h-14 text-[17px] font-bold disabled:opacity-60">
          {place.isPending ? t('checkout.placing') : buttonText || t('landing.confirm')}
        </button>
        <p className="text-center text-[12.5px] text-muted">{t('landing.after_order')}</p>
      </form>
    </section>
  )
}
