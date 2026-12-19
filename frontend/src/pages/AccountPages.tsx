import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, Navigate, NavLink, Outlet, useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import CancelOrderBox from '../components/CancelOrderBox'
import ProductCard from '../components/ProductCard'
import { ErrorState, Loading } from '../components/States'
import ReturnBox from '../components/ReturnBox'
import TrackingView from '../components/TrackingView'
import { useAuth } from '../context/AuthContext'
import { useCart } from '../context/CartContext'
import { useWishlist } from '../context/WishlistContext'
import { useLang, useLp } from '../hooks/useLang'
import { accountApi, api, ApiError, type Address, type SubEvery, type SubscriptionInfo } from '../lib/api'
import { formatNumber, formatPrice, toLocaleDigits } from '../lib/format'

const input = 'h-11 w-full rounded-xl border border-line-strong bg-white px-4 outline-none focus:border-brand'

/** অ্যাকাউন্টের layout: লগইন না থাকলে লগইন পেজে */
export function AccountLayout() {
  const { t } = useTranslation()
  const lp = useLp()
  const { user, loading, logout } = useAuth()
  const location = useLocation()
  // সাবস্ক্রিপশন মেনু শুধু মডিউল চালু থাকলে
  const subs = useQuery({ queryKey: ['account', 'subscriptions'], queryFn: () => accountApi.subscriptions(), enabled: !!user, staleTime: 60_000 })

  if (loading) return <Loading />
  if (!user) return <Navigate to={lp(`/login?next=${encodeURIComponent(location.pathname)}`)} replace />

  const link = ({ isActive }: { isActive: boolean }) =>
    `block rounded-full px-4 py-2.5 text-[15px] no-underline ${isActive ? 'bg-brand font-semibold text-white hover:text-white' : 'text-ink hover:bg-pink-50'}`

  return (
    <div className="container-x py-8">
      <h1 className="heading mb-1 text-3xl">{t('account.my_account')}</h1>
      <p className="mb-6 text-muted">{t('account.welcome', { name: user.name })}</p>
      <div className="flex flex-wrap gap-6">
        <nav className="flex w-full flex-row flex-wrap gap-1 lg:w-56 lg:flex-col" aria-label={t('account.my_account')}>
          <NavLink to={lp('/account')} end className={link}>{t('account.orders')}</NavLink>
          <NavLink to={lp('/account/wishlist')} className={link}>{t('account.wishlist')}</NavLink>
          <NavLink to={lp('/account/wallet')} className={link}>{t('wallet.title')}</NavLink>
          {subs.data?.enabled && <NavLink to={lp('/account/subscriptions')} className={link}>{t('subs.title')}</NavLink>}
          <NavLink to={lp('/account/addresses')} className={link}>{t('account.addresses')}</NavLink>
          <NavLink to={lp('/account/profile')} className={link}>{t('account.profile')}</NavLink>
          <button type="button" onClick={() => void logout()} className="rounded-full px-4 py-2.5 text-left text-[15px] text-hero hover:bg-pink-50">{t('account.logout')}</button>
        </nav>
        <div className="min-w-0 flex-[999_1_480px]"><Outlet /></div>
      </div>
    </div>
  )
}

/** তালিকার স্ট্যাটাস লেবেল (on hold = placed) */
const STATUS_LABEL: Record<string, string> = {
  pending: 'pending', on_hold: 'pending', confirmed: 'confirmed', processing: 'processing', shipped: 'shipped',
  delivered: 'delivered', partial_delivered: 'delivered', cancelled: 'cancelled', returned: 'returned',
}

/** "Reorder": আগের অর্ডারের পণ্য কার্টে যোগ করে কার্ট পেজে (দাম এখনকার; বন্ধ/স্টক-শেষ পণ্য বাদ) — v1.18.0 */
function ReorderButton({ orderNo, className = '' }: { orderNo: string; className?: string }) {
  const { t } = useTranslation()
  const lp = useLp()
  const navigate = useNavigate()
  const cart = useCart()
  const [note, setNote] = useState<string | null>(null)
  const m = useMutation({
    mutationFn: () => accountApi.reorder(orderNo),
    onSuccess: (r) => {
      const { items, skipped } = r.data
      if (!items.length) {
        setNote(t('account.reorder_none'))
        return
      }
      items.forEach(({ qty, ...item }) => cart.add(item, qty))
      navigate(lp('/cart'), { state: skipped.length ? { notice: t('account.reorder_skipped', { names: skipped.join(', ') }) } : undefined })
    },
    onError: () => setNote(t('account.reorder_none')),
  })
  return (
    <span className={`flex flex-col items-end gap-1 ${className}`}>
      <button type="button" onClick={() => m.mutate()} disabled={m.isPending} className="text-sm font-semibold text-brand underline-offset-2 hover:underline disabled:opacity-60">
        ↻ {m.isPending ? t('account.reorder_busy') : t('account.reorder')}
      </button>
      {note && <span role="status" className="text-xs text-muted">{note}</span>}
    </span>
  )
}

export function AccountOrders() {
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const q = useQuery({ queryKey: ['account', 'orders'], queryFn: () => accountApi.orders() })

  if (q.isLoading) return <Loading />
  if (q.isError) return <ErrorState onRetry={() => void q.refetch()} />
  if (!q.data?.data.length) return <p className="rounded-xl bg-pink-25 p-8 text-center text-muted">{t('account.no_orders')}</p>

  return (
    <ul className="flex flex-col gap-3">
      {q.data.data.map((o) => (
        <li key={o.order_no} className="flex flex-col gap-1.5">
          <Link to={lp(`/account/orders/${o.order_no}`)} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line p-4 text-ink no-underline hover:border-brand">
            <span className="flex flex-col">
              <span className="font-bold">{o.order_no}</span>
              <span className="text-sm text-muted">{toLocaleDigits(new Date(o.created_at).toLocaleDateString('en-GB'), lang)} · {t('account.items_n', { n: formatNumber(o.items_count, lang) })}</span>
            </span>
            <span className="flex items-center gap-3">
              <span className="rounded-full bg-pink-50 px-3 py-1 text-xs font-semibold text-brand">{t(`track.status_${STATUS_LABEL[o.status] ?? 'pending'}`)}</span>
              <span className="font-bold text-brand">{formatPrice(o.total, lang)}</span>
            </span>
          </Link>
          <span className="flex items-start justify-end gap-4">
            {o.can_cancel && (
              <Link to={lp(`/account/orders/${o.order_no}?cancel=1`)} className="text-sm font-semibold text-hero">
                {t('cancel.button')}
              </Link>
            )}
            <ReorderButton orderNo={o.order_no} />
          </span>
        </li>
      ))}
    </ul>
  )
}

export function AccountOrderDetail() {
  const { orderNo = '' } = useParams()
  const { t } = useTranslation()
  const [params] = useSearchParams()
  const qc = useQueryClient()
  const [cancelled, setCancelled] = useState(false)
  const q = useQuery({ queryKey: ['account', 'order', orderNo], queryFn: () => accountApi.order(orderNo) })
  if (q.isLoading) return <Loading />
  if (q.isError || !q.data) return <ErrorState />
  return (
    <div className="flex flex-col gap-6">
      {cancelled && <p role="status" className="rounded-xl bg-[#E3F5EA] p-3 font-semibold text-[#1E7B45]">{t('cancel.done')}</p>}
      <ReorderButton orderNo={orderNo} className="self-end" />
      <TrackingView data={q.data.data} />
      {q.data.data.can_cancel && (
        <CancelOrderBox
          orderNo={orderNo}
          guest={false}
          initialOpen={params.get('cancel') === '1'}
          onDone={() => { setCancelled(true); void qc.invalidateQueries({ queryKey: ['account'] }) }}
        />
      )}
      <ReturnBox orderNo={orderNo} info={q.data.data} />
      {q.data.data.can_subscribe && <SubscribeBox orderNo={orderNo} />}
    </div>
  )
}

const EVERY: SubEvery[] = ['week', '2weeks', 'month']

/** অর্ডারের পাতায়: "এই অর্ডারটা নিয়মিত পাঠান" (মডিউল preorder, v1.25.0) */
function SubscribeBox({ orderNo }: { orderNo: string }) {
  const { t } = useTranslation()
  const lp = useLp()
  const qc = useQueryClient()
  const [every, setEvery] = useState<SubEvery>('month')
  const m = useMutation({
    mutationFn: () => accountApi.subscribe(orderNo, every),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['account'] }),
  })
  const err = m.error instanceof ApiError ? (Object.values(m.error.errors)[0]?.[0] ?? m.error.message) : null
  if (m.isSuccess) {
    return (
      <p role="status" className="rounded-2xl bg-[#E3F5EA] p-4 font-semibold text-[#1E7B45]">
        ✓ {t('subs.started')} <Link to={lp('/account/subscriptions')} className="underline">{t('subs.title')}</Link>
      </p>
    )
  }
  return (
    <div className="rounded-2xl border border-line p-5 flex flex-col gap-2">
      <p className="font-semibold">↻ {t('subs.box_title')}</p>
      <p className="text-sm text-muted">{t('subs.box_hint')}</p>
      <div className="flex flex-wrap items-center gap-2">
        <label className="sr-only" htmlFor="sub-every">{t('subs.how_often')}</label>
        <select id="sub-every" value={every} onChange={(e) => setEvery(e.target.value as SubEvery)} className="h-11 rounded-xl border border-line-strong bg-white px-3">
          {EVERY.map((e) => <option key={e} value={e}>{t(`subs.every_${e}`)}</option>)}
        </select>
        <button type="button" onClick={() => m.mutate()} disabled={m.isPending} className="btn-pill">{t('subs.start')}</button>
      </div>
      {err && <p role="alert" className="text-sm text-hero">{err}</p>}
    </div>
  )
}

/** আমার সাবস্ক্রিপশন: পরের তারিখ, থামানো/চালু, একবার বাদ, কত দিন পরপর, বাতিল */
export function AccountSubscriptions() {
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['account', 'subscriptions'], queryFn: () => accountApi.subscriptions() })
  const m = useMutation({
    mutationFn: (a: { id: number; action: 'pause' | 'resume' | 'skip' | 'cancel' | 'every'; every?: SubEvery }) => accountApi.updateSubscription(a.id, a.action, a.every),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['account', 'subscriptions'] }),
  })
  const err = m.error instanceof ApiError ? (Object.values(m.error.errors)[0]?.[0] ?? m.error.message) : null

  if (q.isLoading) return <Loading />
  if (q.isError) return <ErrorState onRetry={() => void q.refetch()} />
  const list: SubscriptionInfo[] = q.data?.data ?? []
  if (!q.data?.enabled || !list.length) return <p className="rounded-xl bg-pink-25 p-8 text-center text-muted">{t('subs.none')}</p>

  const date = (d: string | null) => (d ? toLocaleDigits(new Date(d).toLocaleDateString('en-GB'), lang) : '—')
  const btn = 'text-sm font-semibold text-brand underline-offset-2 hover:underline disabled:opacity-50'
  return (
    <div className="flex flex-col gap-3">
      {err && <p role="alert" className="text-sm text-hero">{err}</p>}
      {list.map((s) => (
        <div key={s.id} className="flex flex-col gap-2 rounded-xl border border-line p-4">
          <div className="flex flex-wrap items-start justify-between gap-2">
            <span className="font-semibold">{s.items}</span>
            <span className={`rounded-full px-3 py-1 text-xs font-semibold ${s.status === 'active' ? 'bg-[#E3F1EE] text-[#14663A]' : 'bg-[#FFF4DB] text-[#8A5A00]'}`}>
              {t(`subs.status_${s.status}`)}
            </span>
          </div>
          <p className="text-sm text-muted">
            {s.status === 'active' ? t('subs.next', { date: date(s.next_on) }) : t('subs.paused_note')}
            {' · '}{t('subs.orders_n', { n: formatNumber(s.orders_count, lang) })}
            {s.from_order && <> · <Link to={lp(`/account/orders/${s.from_order}`)}>{s.from_order}</Link></>}
          </p>
          {s.last_error && <p className="text-sm text-hero">{t('subs.last_failed')}</p>}
          <div className="flex flex-wrap items-center gap-4">
            <label className="sr-only" htmlFor={`every-${s.id}`}>{t('subs.how_often')}</label>
            <select id={`every-${s.id}`} value={s.every} disabled={m.isPending}
              onChange={(e) => m.mutate({ id: s.id, action: 'every', every: e.target.value as SubEvery })}
              className="h-9 rounded-lg border border-line-strong bg-white px-2 text-sm">
              {EVERY.map((e) => <option key={e} value={e}>{t(`subs.every_${e}`)}</option>)}
            </select>
            {s.status === 'active' && <button type="button" className={btn} disabled={m.isPending} onClick={() => m.mutate({ id: s.id, action: 'skip' })}>{t('subs.skip')}</button>}
            {s.status === 'active'
              ? <button type="button" className={btn} disabled={m.isPending} onClick={() => m.mutate({ id: s.id, action: 'pause' })}>{t('subs.pause')}</button>
              : <button type="button" className={btn} disabled={m.isPending} onClick={() => m.mutate({ id: s.id, action: 'resume' })}>{t('subs.resume')}</button>}
            <button type="button" className="text-sm font-semibold text-hero disabled:opacity-50" disabled={m.isPending}
              onClick={() => { if (window.confirm(t('subs.cancel_confirm'))) m.mutate({ id: s.id, action: 'cancel' }) }}>
              {t('subs.cancel')}
            </button>
          </div>
        </div>
      ))}
      <p className="text-xs text-muted">{t('subs.footnote')}</p>
    </div>
  )
}

export function AccountWishlist() {
  const { t } = useTranslation()
  const lang = useLang()
  const { ids } = useWishlist()
  const q = useQuery({
    queryKey: ['wishlist-products', lang, ids],
    queryFn: () => api.products(lang, { ids: ids.join(','), page: '1' }),
    enabled: ids.length > 0,
  })
  if (!ids.length) return <p className="rounded-xl bg-pink-25 p-8 text-center text-muted">{t('account.wishlist_empty')}</p>
  if (q.isLoading) return <Loading />
  return (
    <div className="grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3">
      {q.data?.data.map((p) => <ProductCard key={p.id} product={p} />)}
    </div>
  )
}

function AddressForm({ initial, onDone }: { initial?: Address; onDone: () => void }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [f, setF] = useState({ label: initial?.label ?? '', name: initial?.name ?? '', phone: initial?.phone ?? '', address: initial?.address ?? '', is_default: initial?.is_default ?? false })
  const m = useMutation({
    mutationFn: () => accountApi.saveAddress(f, initial?.id),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['account', 'addresses'] }); onDone() },
  })
  const err = m.error instanceof ApiError ? Object.values(m.error.errors)[0]?.[0] : null
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((v) => ({ ...v, [k]: e.target.value }))

  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); m.mutate() }} className="grid grid-cols-1 gap-3 rounded-xl border border-line p-4 sm:grid-cols-2">
      <input placeholder={t('account.label')} value={f.label} onChange={set('label')} className={input} aria-label={t('account.label')} />
      <input required placeholder={t('checkout.name')} value={f.name} onChange={set('name')} className={input} aria-label={t('checkout.name')} />
      <input required type="tel" placeholder="01XXXXXXXXX" value={f.phone} onChange={set('phone')} className={input} aria-label={t('checkout.phone')} />
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.is_default} onChange={(e) => setF((v) => ({ ...v, is_default: e.target.checked }))} className="h-5 w-5 accent-brand" />{t('account.make_default')}</label>
      <textarea required rows={2} placeholder={t('checkout.address_ph')} value={f.address} onChange={set('address')} className="rounded-xl border border-line-strong px-4 py-2.5 sm:col-span-2" aria-label={t('checkout.address')} />
      {err && <p role="alert" className="text-sm text-hero sm:col-span-2">{err}</p>}
      <div className="flex gap-2 sm:col-span-2">
        <button type="submit" disabled={m.isPending} className="btn-pill py-2.5">{t('account.save')}</button>
        <button type="button" onClick={onDone} className="btn-pill-outline py-2.5">{t('account.cancel')}</button>
      </div>
    </form>
  )
}

export function AccountAddresses() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['account', 'addresses'], queryFn: () => accountApi.addresses() })
  const [editing, setEditing] = useState<number | 'new' | null>(null)
  const del = useMutation({ mutationFn: (id: number) => accountApi.deleteAddress(id), onSuccess: () => qc.invalidateQueries({ queryKey: ['account', 'addresses'] }) })

  if (q.isLoading) return <Loading />
  return (
    <div className="flex flex-col gap-3">
      {q.data?.data.map((a) =>
        editing === a.id ? (
          <AddressForm key={a.id} initial={a} onDone={() => setEditing(null)} />
        ) : (
          <div key={a.id} className="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-line p-4">
            <div className="flex flex-col text-[15px]">
              <span className="font-bold">{a.label || a.name} {a.is_default && <span className="ml-1 rounded-full bg-pink-50 px-2 py-0.5 text-xs text-brand">{t('account.default')}</span>}</span>
              <span>{a.name} · {a.phone}</span>
              <span className="text-muted">{a.address}</span>
            </div>
            <div className="flex gap-2 text-sm">
              <button type="button" onClick={() => setEditing(a.id)} className="text-brand">{t('account.edit')}</button>
              <button type="button" onClick={() => del.mutate(a.id)} className="text-hero">{t('account.delete')}</button>
            </div>
          </div>
        ),
      )}
      {editing === 'new' ? <AddressForm onDone={() => setEditing(null)} /> : (
        <button type="button" onClick={() => setEditing('new')} className="btn-pill-outline self-start">+ {t('account.add_address')}</button>
      )}
    </div>
  )
}

export function AccountProfile() {
  const { t } = useTranslation()
  const { user, setUser } = useAuth()
  const [name, setName] = useState(user?.name ?? '')
  const [email, setEmail] = useState(user?.email ?? '')
  const m = useMutation({ mutationFn: () => accountApi.updateProfile({ name, email: email || null }), onSuccess: (r) => setUser(r.user) })
  const err = m.error instanceof ApiError ? Object.values(m.error.errors)[0]?.[0] : null

  return (
    <form onSubmit={(e) => { e.preventDefault(); m.mutate() }} className="flex max-w-md flex-col gap-4">
      <label className="flex flex-col gap-1.5 font-semibold">{t('checkout.name')}<input required value={name} onChange={(e) => setName(e.target.value)} className={`${input} font-normal`} /></label>
      <label className="flex flex-col gap-1.5 font-semibold">{t('account.by_email')}<input type="email" value={email} onChange={(e) => setEmail(e.target.value)} className={`${input} font-normal`} /></label>
      <label className="flex flex-col gap-1.5 font-semibold">{t('account.by_phone')}<input disabled value={user?.phone ?? '—'} className={`${input} bg-pink-25 font-normal`} /></label>
      {err && <p role="alert" className="text-sm text-hero">{err}</p>}
      {m.isSuccess && <p role="status" className="text-sm text-[#14663A]">✓ {t('account.saved')}</p>}
      <button type="submit" disabled={m.isPending} className="btn-pill self-start">{t('account.save')}</button>
    </form>
  )
}

/** লয়্যালটি পয়েন্ট → ওয়ালেটের টাকা (কাস্টমার নিজে; রেট অ্যাডমিনের সেটিং থেকে) */
function PointsBox({ points, rate, min }: { points: number; rate: number; min: number }) {
  const { t } = useTranslation()
  const lang = useLang()
  const qc = useQueryClient()
  const [value, setValue] = useState(String(points))
  const n = Math.floor(Number(value) || 0)
  const m = useMutation({
    mutationFn: () => accountApi.convertPoints(n),
    onSuccess: (r) => {
      qc.setQueryData(['account', 'wallet'], r)
      setValue(String(r.data.points ?? 0))
    },
  })
  const err = m.error instanceof ApiError ? (Object.values(m.error.errors)[0]?.[0] ?? m.error.message) : null
  const submit = (e: FormEvent) => {
    e.preventDefault()
    m.mutate()
  }
  return (
    <div className="rounded-2xl border border-line p-5">
      <p className="text-sm text-muted">{t('wallet.points')}</p>
      <p className="heading text-2xl">{formatNumber(points, lang)}</p>
      {rate > 0 ? (
        <form onSubmit={submit} className="mt-3 flex flex-col gap-2">
          <p className="text-sm text-muted">{t('wallet.points_rate', { amount: formatPrice(rate, lang), min: formatNumber(min, lang) })}</p>
          <div className="flex flex-wrap items-center gap-2">
            <label className="sr-only" htmlFor="convert-points">{t('wallet.points_to_convert')}</label>
            <input id="convert-points" type="number" inputMode="numeric" min={min} max={points} step={1} value={value}
              onChange={(e) => setValue(e.target.value)} className="w-36 rounded-xl border border-line-strong px-4 py-2.5" />
            <button type="submit" disabled={m.isPending || n < min || n > points} className="btn-pill">
              {t('wallet.points_convert', { amount: formatPrice(Math.round(n * rate * 100) / 100, lang) })}
            </button>
          </div>
          {err && <p role="alert" className="text-sm text-hero">{err}</p>}
          {m.isSuccess && <p role="status" className="text-sm text-[#14663A]">✓ {t('wallet.points_done')}</p>}
        </form>
      ) : (
        <p className="mt-2 text-sm text-muted">{t('wallet.points_off')}</p>
      )}
    </div>
  )
}

/** গিফট কার্ড / ভাউচারের কোড → ওয়ালেট (মডিউল gift_cards, v1.24.0) */
function GiftCardBox() {
  const { t } = useTranslation()
  const lang = useLang()
  const qc = useQueryClient()
  const [code, setCode] = useState('')
  const m = useMutation({
    mutationFn: () => accountApi.redeemGiftCard(code.trim()),
    onSuccess: (r) => {
      qc.setQueryData(['account', 'wallet'], { data: r.data })
      setCode('')
    },
  })
  const err = m.error instanceof ApiError ? (Object.values(m.error.errors)[0]?.[0] ?? m.error.message) : null
  const submit = (e: FormEvent) => {
    e.preventDefault()
    if (code.trim()) m.mutate()
  }
  return (
    <form onSubmit={submit} className="rounded-2xl border border-line p-5 flex flex-col gap-2">
      <p className="font-semibold">{t('wallet.gift_title')}</p>
      <p className="text-sm text-muted">{t('wallet.gift_hint')}</p>
      <div className="flex flex-wrap items-center gap-2">
        <label className="sr-only" htmlFor="gift-code">{t('wallet.gift_code')}</label>
        <input id="gift-code" value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} placeholder="XXXX-XXXX-XXXX" autoComplete="off"
          maxLength={20} className="w-56 rounded-xl border border-line-strong px-4 py-2.5 font-mono tracking-wider" />
        <button type="submit" disabled={m.isPending || !code.trim()} className="btn-pill">{t('wallet.gift_add')}</button>
      </div>
      {err && <p role="alert" className="text-sm text-hero">{err}</p>}
      {m.isSuccess && <p role="status" className="text-sm text-[#14663A]">✓ {t('wallet.gift_done', { amount: formatPrice(m.data.added, lang) })}</p>}
    </form>
  )
}

/** ওয়ালেট (ফেজ ১৩): ব্যালেন্স + লেনদেন — store credit, নগদে তোলা যায় না */
export function AccountWallet() {
  const { t } = useTranslation()
  const lang = useLang()
  const q = useQuery({ queryKey: ['account', 'wallet'], queryFn: () => accountApi.wallet() })
  if (q.isLoading) return <Loading />
  if (q.isError || !q.data) return <ErrorState />
  const w = q.data.data
  return (
    <div className="flex flex-col gap-5">
      <div className="rounded-2xl bg-brand p-6 text-white">
        <p className="text-sm opacity-80">{t('wallet.balance')}</p>
        <p className="heading text-4xl text-white">{formatPrice(w.balance, lang)}</p>
        <p className="mt-2 text-sm opacity-90">{t('wallet.how')}{(w.cashback_percent ?? 0) > 0 ? ' ' + t('wallet.cashback', { pct: w.cashback_percent }) : ''}</p>
      </div>
      {w.gift_cards && <GiftCardBox />}
      {(w.points ?? 0) > 0 && <PointsBox points={w.points ?? 0} rate={w.points_rate ?? 0} min={w.points_min ?? 1} />}
      <div className="rounded-2xl border border-line">
        {w.transactions.length === 0 ? (
          <p className="p-6 text-center text-muted">{t('wallet.empty')}</p>
        ) : (
          <ul className="divide-y divide-line">
            {w.transactions.map((x, i) => (
              <li key={i} className="flex items-center justify-between gap-3 p-4">
                <span className="flex flex-col">
                  <span className="font-semibold">{t(`wallet.types.${x.type}`, x.type)}</span>
                  <span className="text-sm text-muted">{x.note ?? ''} · {new Date(x.created_at).toLocaleDateString(lang === 'bn' ? 'bn-BD' : 'en-GB')}</span>
                </span>
                <span className={`font-bold ${x.amount > 0 ? 'text-[#14663A]' : 'text-hero'}`}>{x.amount > 0 ? '+' : '−'}{formatPrice(Math.abs(x.amount), lang)}</span>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  )
}
