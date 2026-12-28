import { useMutation, useQuery } from '@tanstack/react-query'
import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router-dom'
import { IconPhone, IconShield, IconWhatsApp } from '../components/Icons'
import { ErrorState, Loading } from '../components/States'
import { useAuth } from '../context/AuthContext'
import { useCart } from '../context/CartContext'
import { useDocumentTitle } from '../hooks/useDocumentTitle'
import { useLang, useLp } from '../hooks/useLang'
import { useQuote } from '../hooks/useQuote'
import { useSite } from '../hooks/useSite'
import { beginCheckout } from '../lib/analytics'
import { accountApi, api, ApiError, clearRequestKey, getUtm, goToPayment, normalizePhone, requestKey } from '../lib/api'
import { showFirstError } from '../lib/formErrors'
import { qFmt } from '../lib/qty'
import { formatPrice, waLink } from '../lib/format'
import type { PayMethod } from '../lib/types'

const SAVED = 'nr_checkout_info_v1'
/** যে কী-গুলোর জন্য ফর্মে নিজস্ব এরর-জায়গা আছে */
const SHOWN = ['name', 'phone', 'address', 'email', 'delivery_zone_id', 'coupon']

interface Info {
  name: string
  phone: string
  email: string
  address: string
  note: string
}

function loadInfo(): Info {
  try {
    return { name: '', phone: '', email: '', address: '', note: '', ...JSON.parse(localStorage.getItem(SAVED) ?? '{}') }
  } catch {
    return { name: '', phone: '', email: '', address: '', note: '' }
  }
}

export default function CheckoutPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('checkout.title'))
  const lang = useLang()
  const lp = useLp()
  const navigate = useNavigate()
  const cart = useCart()
  const site = useSite()

  const [info, setInfo] = useState<Info>(loadInfo)
  const [zoneChoice, setZoneId] = useState<number | null>(null)
  const [couponInput, setCouponInput] = useState('')
  const [coupon, setCoupon] = useState<string | null>(null)
  const [website, setWebsite] = useState('') // honeypot
  const [payMethod, setPayMethod] = useState<PayMethod>('cod')
  const [useWallet, setUseWallet] = useState(true)
  const [redirecting, setRedirecting] = useState(false)
  const [errors, setErrors] = useState<Record<string, string>>({})

  const config = useQuery({ queryKey: ['checkout-config', lang], queryFn: () => api.checkoutConfig(lang) })
  const { user } = useAuth()
  // ওয়ালেট (ফেজ ১৩): লগইন থাকলে ব্যালেন্স
  const walletQ = useQuery({ queryKey: ['account', 'wallet'], queryFn: () => accountApi.wallet(), enabled: !!user, staleTime: 30_000 })
  const walletBalance = walletQ.data?.data.enabled ? walletQ.data.data.balance : 0
  const addresses = useQuery({ queryKey: ['account', 'addresses'], queryFn: () => accountApi.addresses(), enabled: !!user })

  // লগইন কাস্টমার: ফাঁকা ঘর অ্যাকাউন্ট/ডিফল্ট ঠিকানা থেকে পূরণ (ইউজার/ঠিকানা বদলালে একবার, render-এর সময়)
  const fillKey = user ? `${user.id}:${addresses.dataUpdatedAt}` : ''
  const [filledFor, setFilledFor] = useState('')
  if (user && fillKey !== filledFor) {
    setFilledFor(fillKey)
    const def = addresses.data?.data.find((a) => a.is_default) ?? addresses.data?.data[0]
    setInfo((v) => ({
      ...v,
      name: v.name || def?.name || user.name,
      phone: v.phone || def?.phone || user.phone || '',
      email: v.email || user.email || '',
      address: v.address || def?.address || '',
    }))
    if (def?.delivery_zone_id) setZoneId((z) => z ?? def.delivery_zone_id)
  }

  // একটাই এলাকা থাকলে নিজে থেকে সেটাই
  const zones = config.data?.zones ?? []
  const zoneId = zoneChoice ?? (zones.length === 1 ? zones[0].id : null)

  const phoneNorm = normalizePhone(info.phone) ?? undefined
  const quote = useQuote(zoneId, coupon, phoneNorm)

  // InitiateCheckout / begin_checkout (একবার)
  const checkoutTracked = useRef(false)
  useEffect(() => {
    if (checkoutTracked.current || cart.items.length === 0) return
    checkoutTracked.current = true
    beginCheckout(cart.items.map((i) => ({ id: i.productId, name: i.name, price: i.price, qty: i.qty, variant: i.variantLabel })))
  }, [cart.items])


  // নম্বর লিখে চলে গেলে ইনকমপ্লিট অর্ডার (স্টাফ ফোন করবে)
  const draftKey = useRef('')
  useEffect(() => {
    if (!phoneNorm || cart.items.length === 0) return
    const key = [phoneNorm, info.name, info.address, cart.count].join('|')
    if (key === draftKey.current) return
    const id = window.setTimeout(() => {
      draftKey.current = key
      void api
        .incomplete({
          phone: phoneNorm,
          name: info.name || undefined,
          address: info.address || undefined,
          items: cart.items.map((i) => ({ product_id: i.productId, variant_id: i.variantId, qty: i.qty, name: i.name })),
        })
        .catch(() => undefined)
    }, 2000)
    return () => window.clearTimeout(id)
  }, [phoneNorm, info.name, info.address, cart.items, cart.count])

  // তথ্য মনে রাখা (পরের অর্ডারে আবার লিখতে হবে না)
  useEffect(() => {
    const { name, phone, email, address } = info
    localStorage.setItem(SAVED, JSON.stringify({ name, phone, email, address }))
  }, [info])

  const place = useMutation({
    mutationFn: () => {
      const form = {
        name: info.name.trim(),
        phone: phoneNorm ?? info.phone,
        email: info.email.trim() || undefined,
        address: info.address.trim(),
        note: info.note.trim() || undefined,
        delivery_zone_id: zoneId!,
        coupon: coupon ?? undefined,
        payment_method: payMethod,
        use_wallet: walletBalance > 0 && useWallet,
        items: cart.items.map((i) => ({ product_id: i.productId, variant_id: i.variantId, qty: i.qty })),
        website,
        ...getUtm(),
      }
      return api.checkout(lang, { ...form, request_key: requestKey(form) })
    },
    onSuccess: (res) => {
      cart.clear()
      clearRequestKey()
      const orderPage = lp(`/order/${res.order_no}/thank-you?t=${res.token}`)
      if (res.payment_url) {
        // বিকাশের পেমেন্ট পেজে — পেমেন্ট শেষে সার্ভার থ্যাংক-ইউ পেজে ফেরত পাঠাবে
        setRedirecting(true)
        goToPayment(res.payment_url, orderPage)
        return
      }
      navigate(orderPage + (res.payment_error ? '&payment=failed' : ''), { replace: true })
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
      showFirstError('#main')
    },
  })

  if (cart.items.length === 0 && !place.isSuccess) {
    return (
      <div className="container-x flex flex-col items-center gap-4 py-24 text-center">
        <h1 className="heading text-2xl">{t('cart.empty')}</h1>
        <Link to={lp('/products')} className="btn-pill">
          {t('cart.continue')}
        </Link>
      </div>
    )
  }
  if (config.isLoading) return <Loading className="py-40" />
  if (config.isError || !config.data) return <ErrorState onRetry={() => void config.refetch()} />

  const s = site.data?.settings
  const set = (k: keyof Info) => (e: { target: { value: string } }) => {
    setInfo((v) => ({ ...v, [k]: e.target.value }))
    setErrors((er) => ({ ...er, [k]: '' }))
  }

  const submit = (e: FormEvent) => {
    e.preventDefault()
    // অর্ডার চলছে বা হয়ে গেছে (পেমেন্ট পেজে যাচ্ছে) — দ্বিতীয়বার নয়
    if (place.isPending || place.isSuccess) return
    const er: Record<string, string> = {}
    if (info.name.trim().length < 2) er.name = t('checkout.required')
    if (!phoneNorm) er.phone = t('checkout.invalid_phone')
    if (info.address.trim().length < 8) er.address = t('checkout.required')
    if (!zoneId) er.delivery_zone_id = t('checkout.choose_area')
    setErrors(er)
    if (Object.keys(er).length === 0) place.mutate()
    else showFirstError('#main')
  }

  const q = quote.data
  const applyCoupon = () => {
    setCoupon(couponInput.trim() || null)
    setErrors((er) => ({ ...er, coupon: '' }))
  }
  const bkashOn = !!config.data?.payment_methods.find((m) => m.code === 'bkash')?.enabled
  const gateways = (config.data?.payment_methods ?? []).filter((m) => m.enabled && (m.code === 'sslcommerz' || m.code === 'nagad')).map((m) => m.code)
  const walletUse = walletBalance > 0 && useWallet ? Math.min(walletBalance, q?.total ?? 0) : 0
  // COD অর্ডারে ডেলিভারি চার্জ অগ্রিম (প্রোডাক্টের নিয়ম; বিকাশ চালু থাকলে)
  const advanceNeeded = bkashOn && payMethod === 'cod' && !!q?.require_advance && (q?.delivery_charge ?? 0) > 0
  const itemErrors = Object.entries({ ...(q?.errors ?? {}), ...errors }).filter(([k, v]) => k.startsWith('items') && v)
  const input = 'h-12 w-full rounded-xl border border-line-strong bg-white px-4 outline-none focus:border-brand'
  const err = (k: string) =>
    errors[k] ? (
      <p id={`${k}-err`} role="alert" className="mt-1 text-sm text-hero">
        {errors[k]}
      </p>
    ) : null

  if (zones.length === 0) {
    const wa = waLink(s?.whatsapp_number, '')
    return (
      <div className="container-x flex flex-col items-center gap-4 py-20 text-center">
        <p className="max-w-md text-muted">{t('checkout.no_zones')}</p>
        <div className="flex gap-3">
          {s?.phone && (
            <a href={`tel:${s.phone}`} className="btn-pill-outline">
              <IconPhone size={16} /> {s.phone}
            </a>
          )}
          {wa && (
            <a href={wa} target="_blank" rel="noopener noreferrer" className="btn-pill bg-whatsapp">
              <IconWhatsApp size={18} /> WhatsApp
            </a>
          )}
        </div>
      </div>
    )
  }

  return (
    <div className="container-x py-8">
      <h1 className="heading mb-6 text-3xl">{t('checkout.title')}</h1>
      <form onSubmit={submit} noValidate className="flex flex-wrap gap-6">
        <div className="flex min-w-0 flex-[999_1_520px] flex-col gap-6">
          {/* তথ্য */}
          <section className="rounded-xl border border-line p-5">
            <h2 className="heading mb-4 text-xl">{t('checkout.your_info')}</h2>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="co-name" className="mb-1.5 block font-semibold">{t('checkout.name')} *</label>
                <input id="co-name" autoComplete="name" value={info.name} onChange={set('name')} aria-invalid={!!errors.name} aria-describedby="name-err" className={input} />
                {err('name')}
              </div>
              <div>
                <label htmlFor="co-phone" className="mb-1.5 block font-semibold">{t('checkout.phone')} *</label>
                <input
                  id="co-phone"
                  type="tel"
                  inputMode="tel"
                  autoComplete="tel"
                  placeholder="01XXXXXXXXX"
                  value={info.phone}
                  onChange={set('phone')}
                  aria-invalid={!!errors.phone}
                  aria-describedby="phone-err phone-hint"
                  className={input}
                />
                <p id="phone-hint" className="mt-1 text-xs text-muted">{t('checkout.phone_hint')}</p>
                {err('phone')}
              </div>
              {(addresses.data?.data.length ?? 0) > 1 && (
                <div className="sm:col-span-2">
                  <label htmlFor="co-saved" className="mb-1.5 block font-semibold">{t('account.use_saved')}</label>
                  <select
                    id="co-saved"
                    className={input}
                    defaultValue=""
                    onChange={(e) => {
                      const a = addresses.data?.data.find((x) => x.id === Number(e.target.value))
                      if (!a) return
                      setInfo((v) => ({ ...v, name: a.name, phone: a.phone, address: a.address }))
                      if (a.delivery_zone_id) setZoneId(a.delivery_zone_id)
                    }}
                  >
                    <option value="" disabled>—</option>
                    {addresses.data!.data.map((a) => (
                      <option key={a.id} value={a.id}>{`${a.label || a.name} — ${a.address.slice(0, 40)}`}</option>
                    ))}
                  </select>
                </div>
              )}
              <div className="sm:col-span-2">
                <label htmlFor="co-address" className="mb-1.5 block font-semibold">{t('checkout.address')} *</label>
                <textarea
                  id="co-address"
                  rows={2}
                  autoComplete="street-address"
                  placeholder={t('checkout.address_ph')}
                  value={info.address}
                  onChange={set('address')}
                  aria-invalid={!!errors.address}
                  aria-describedby="address-err"
                  className="w-full rounded-xl border border-line-strong px-4 py-3 outline-none focus:border-brand"
                />
                {err('address')}
              </div>
              <div>
                <label htmlFor="co-email" className="mb-1.5 block font-semibold">{t('checkout.email')}</label>
                <input id="co-email" type="email" autoComplete="email" value={info.email} onChange={set('email')} className={input} />
                {err('email')}
              </div>
              <div>
                <label htmlFor="co-note" className="mb-1.5 block font-semibold">{t('checkout.note')}</label>
                <input id="co-note" value={info.note} onChange={set('note')} maxLength={500} className={input} />
              </div>
              <input type="text" name="website" value={website} onChange={(e) => setWebsite(e.target.value)} tabIndex={-1} autoComplete="off" aria-hidden className="hidden" />
            </div>
          </section>

          {/* এলাকা */}
          <fieldset className="rounded-xl border border-line p-5">
            <legend className="heading px-1 text-xl">{t('checkout.area')} *</legend>
            <div className="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
              {zones.map((z) => (
                <label
                  key={z.id}
                  className={`flex cursor-pointer items-center justify-between gap-3 rounded-xl border-2 p-4 ${zoneId === z.id ? 'border-brand bg-pink-50' : 'border-line hover:border-line-strong'}`}
                >
                  <span className="flex items-center gap-3">
                    <input type="radio" name="zone" checked={zoneId === z.id} onChange={() => { setZoneId(z.id); setErrors((er) => ({ ...er, delivery_zone_id: '' })) }} className="h-5 w-5 accent-brand" />
                    <span className="flex flex-col">
                      <span className="font-semibold">{z.name}</span>
                      {z.free_above && <span className="text-xs text-muted">{t('checkout.free_above', { amount: formatPrice(z.free_above, lang) })}</span>}
                    </span>
                  </span>
                  <span className="font-bold text-brand">{formatPrice(z.charge, lang)}</span>
                </label>
              ))}
            </div>
            {err('delivery_zone_id')}
          </fieldset>

          {/* পেমেন্ট */}
          <fieldset className="rounded-xl border border-line p-5">
            <legend className="heading px-1 text-xl">{t('checkout.payment')}</legend>
            <div className="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label className={`flex cursor-pointer items-center gap-3 rounded-xl border-2 p-4 ${payMethod === 'cod' ? 'border-brand bg-pink-50' : 'border-line'}`}>
                <input type="radio" name="pay" checked={payMethod === 'cod'} onChange={() => setPayMethod('cod')} className="h-5 w-5 accent-brand" />
                <span className="flex flex-col">
                  <span className="font-semibold">{t('checkout.cod')}</span>
                  <span className="text-xs text-muted">{t('checkout.cod_hint')}</span>
                </span>
              </label>
              <label className={`flex items-center gap-3 rounded-xl border-2 p-4 ${!bkashOn ? 'cursor-not-allowed border-line opacity-60' : payMethod === 'bkash' ? 'cursor-pointer border-[#E2136E] bg-pink-50' : 'cursor-pointer border-line'}`}>
                <input type="radio" name="pay" disabled={!bkashOn} checked={payMethod === 'bkash'} onChange={() => setPayMethod('bkash')} className="h-5 w-5 accent-[#E2136E]" />
                <span className="flex flex-col">
                  <span className="font-semibold">{t('checkout.bkash')}</span>
                  <span className="text-xs text-muted">{bkashOn ? t('payment.bkash_hint') : t('checkout.coming_soon')}</span>
                </span>
              </label>
              {/* মডিউল more_gateways: চালু থাকলেই আসে */}
              {gateways.map((g) => (
                <label key={g} className={`flex cursor-pointer items-center gap-3 rounded-xl border-2 p-4 ${payMethod === g ? 'border-brand bg-pink-50' : 'border-line'}`}>
                  <input type="radio" name="pay" checked={payMethod === g} onChange={() => setPayMethod(g)} className="h-5 w-5 accent-brand" />
                  <span className="flex flex-col">
                    <span className="font-semibold">{t(`checkout.${g}`)}</span>
                    <span className="text-xs text-muted">{t(`payment.${g}_hint`)}</span>
                  </span>
                </label>
              ))}
            </div>
            {walletBalance > 0 && (
              <label className="mt-3 flex cursor-pointer items-center gap-3 rounded-xl border-2 border-brand-border bg-pink-25 p-4">
                <input type="checkbox" checked={useWallet} onChange={(e) => setUseWallet(e.target.checked)} className="h-5 w-5 accent-brand" />
                <span className="flex flex-col">
                  <span className="font-semibold">{t('wallet.use', { amount: formatPrice(walletBalance, lang) })}</span>
                  {useWallet && <span className="text-xs text-muted">{t('wallet.use_hint', { amount: formatPrice(walletUse, lang), rest: formatPrice(Math.max(0, (q?.total ?? 0) - walletUse), lang) })}</span>}
                </span>
              </label>
            )}
            {advanceNeeded && (
              <p role="note" className="mt-3 rounded-xl bg-pink-50 p-3 text-sm text-brand-deep">
                {t('payment.advance_note', { amount: formatPrice(q?.delivery_charge ?? 0, lang) })}
              </p>
            )}
          </fieldset>
        </div>

        {/* সারাংশ */}
        <aside className="flex-[1_1_320px] self-start rounded-xl bg-pink-25 p-5 lg:sticky lg:top-40">
          <h2 className="heading mb-4 text-xl">{t('checkout.summary')}</h2>
          <ul className="mb-4 flex flex-col gap-3">
            {cart.items.map((i) => {
              const line = q?.lines.find((l) => l.product_id === i.productId && l.variant_id === i.variantId)
              return (
                <li key={`${i.productId}-${i.variantId}`} className="flex items-center gap-3 text-sm">
                  {i.image && <img src={i.image} alt="" loading="lazy" decoding="async" width={48} height={48} className="h-12 w-12 rounded-lg object-cover" />}
                  <span className="min-w-0 flex-1">
                    <span className="line-clamp-2">{line?.name ?? i.name}</span>
                    <span className="text-muted">
                      {i.variantLabel ? `${i.variantLabel} · ` : ''}×{qFmt(i.qty, i.weighed ? i.unit : null, lang)}
                    </span>
                  </span>
                  <span className="font-semibold">{formatPrice(line?.line_total ?? i.price * i.qty, lang)}</span>
                </li>
              )
            })}
          </ul>
          {itemErrors.map(([k, v]) => (
            <p key={k} role="alert" className="mb-2 text-sm font-semibold text-hero">
              {v}
            </p>
          ))}

          <div className="mb-4 flex gap-2">
            <label htmlFor="co-coupon" className="sr-only">{t('checkout.coupon')}</label>
            <input
              id="co-coupon"
              value={couponInput}
              onChange={(e) => setCouponInput(e.target.value.toUpperCase())}
              onKeyDown={(e) => {
                if (e.key !== 'Enter') return
                e.preventDefault() // Enter = কুপন বসানো, অর্ডার নয়
                applyCoupon()
              }}
              placeholder={t('checkout.coupon')}
              className="h-11 min-w-0 flex-1 rounded-full border border-line-strong bg-white px-4 uppercase outline-none focus:border-brand"
            />
            <button type="button" onClick={applyCoupon} className="btn-pill-outline h-11 px-4 py-0">
              {t('checkout.apply')}
            </button>
          </div>
          {errors.coupon && <p role="alert" className="-mt-2 mb-3 text-sm text-hero">{errors.coupon}</p>}
          {coupon && q?.coupon_message && q.coupon_message !== errors.coupon && <p role="alert" className="-mt-2 mb-3 text-sm text-hero">{q.coupon_message}</p>}
          {coupon && q?.coupon && <p role="status" className="-mt-2 mb-3 text-sm text-[#14663A]">✓ {t('checkout.coupon_ok')} ({q.coupon.code})</p>}

          <dl className="flex flex-col gap-2 border-t border-line pt-3 text-[15px]">
            <div className="flex justify-between"><dt>{t('cart.subtotal')}</dt><dd>{q ? formatPrice(q.subtotal, lang) : '…'}</dd></div>
{(q?.vat ?? 0) > 0 && (
              <div className="flex justify-between text-sm text-muted"><dt>{q!.vat_inclusive ? t('checkout.vat_included') : t('checkout.vat')}</dt><dd>{q!.vat_inclusive ? '' : '+'}{formatPrice(q!.vat!, lang)}</dd></div>
            )}
            {(q?.offers ?? []).filter((o) => o.type === 'bogo' || o.type === 'combo').map((o) => (
              <div key={o.id} className="flex justify-between text-sm text-[#14663A]"><dt>🎉 {o.name}</dt><dd>−{formatPrice(o.saving, lang)}</dd></div>
            ))}
            {(q?.lines ?? []).filter((l) => l.gift).map((g) => (
              <div key={`g${g.product_id}`} className="flex justify-between text-sm text-[#14663A]"><dt>🎁 {g.name} × {g.qty}</dt><dd>{t('offers.free')}</dd></div>
            ))}
            {(q?.discount ?? 0) > 0 && (
              <div className="flex justify-between text-[#14663A]"><dt>{t('checkout.discount')}</dt><dd>−{formatPrice(q!.discount, lang)}</dd></div>
            )}
            <div className="flex justify-between"><dt>{t('checkout.delivery')}</dt><dd>{!zoneId ? '—' : q ? formatPrice(q.delivery_charge, lang) : '…'}</dd></div>
            <div className="flex justify-between border-t border-dashed border-brand-border pt-2 text-lg font-extrabold text-brand">
              <dt>{t('checkout.total')}</dt>
              <dd>{q ? formatPrice(q.total, lang) : '…'}</dd>
            </div>
          </dl>

          {quote.isError && !quote.isFetching && <p role="alert" className="mt-3 text-sm text-hero">{quote.error instanceof ApiError && quote.error.status === 422 ? Object.values(quote.error.errors)[0]?.[0] : t('common.error')}</p>}
          {errors.form && <p role="alert" className="mt-3 text-sm text-hero">{errors.form}</p>}
          <button type="submit" disabled={place.isPending || place.isSuccess || quote.isFetching} className="btn-pill mt-5 h-14 w-full text-lg disabled:opacity-60">
            {redirecting ? t('payment.redirecting') : place.isPending ? t('checkout.placing') : t('checkout.place_order')}
          </button>
          <p className="mt-3 flex items-center justify-center gap-1.5 text-xs text-muted">
            <IconShield size={14} /> {t('checkout.secure')}
          </p>
        </aside>
      </form>
    </div>
  )
}
