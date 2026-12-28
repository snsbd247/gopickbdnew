import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, Navigate, NavLink, Outlet, useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { NotificationSwitch } from '../components/AppPrompt'
import CancelOrderBox from '../components/CancelOrderBox'
import ProductCard from '../components/ProductCard'
import { ErrorState, Loading } from '../components/States'
import PaymentStatus from '../components/PaymentStatus'
import ReturnBox from '../components/ReturnBox'
import TrackingView from '../components/TrackingView'
import { useAuth } from '../context/AuthContext'
import { useCart } from '../context/CartContext'
import { useWishlist } from '../context/WishlistContext'
import { useLang, useLp } from '../hooks/useLang'
import { accountApi, api, ApiError, type AffiliateInfo, type Address, type SubEvery, type SubscriptionInfo, type TicketFull } from '../lib/api'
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
  const tickets = useQuery({ queryKey: ['account', 'tickets'], queryFn: () => accountApi.tickets(), enabled: !!user, staleTime: 60_000 })
  const dealer = useQuery({ queryKey: ['account', 'dealer'], queryFn: () => accountApi.dealer(), enabled: !!user, staleTime: 60_000 })
  const affiliate = useQuery({ queryKey: ['account', 'affiliate'], queryFn: () => accountApi.affiliate(), enabled: !!user, staleTime: 60_000 })
  const wallet = useQuery({ queryKey: ['account', 'wallet'], queryFn: () => accountApi.wallet(), enabled: !!user, staleTime: 30_000 })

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
          {wallet.data?.data.enabled && <NavLink to={lp('/account/wallet')} className={link}>{t('wallet.title')}</NavLink>}
          {dealer.data?.data.enabled && <NavLink to={lp('/account/dealer')} className={link}>{t('dealer.title')}</NavLink>}
          {affiliate.data?.data.enabled && <NavLink to={lp('/account/affiliate')} className={link}>{t('aff.title')}</NavLink>}
          {tickets.data?.enabled && <NavLink to={lp('/account/support')} className={link}>{t('support.title')}</NavLink>}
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
  const q = useInfiniteQuery({
    queryKey: ['account', 'orders'],
    queryFn: ({ pageParam }) => accountApi.orders(pageParam),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
  })
  const orders = q.data?.pages.flatMap((p) => p.data) ?? []

  if (q.isLoading) return <Loading />
  if (q.isError) return <ErrorState onRetry={() => void q.refetch()} />
  if (!orders.length) return <p className="rounded-xl bg-pink-25 p-8 text-center text-muted">{t('account.no_orders')}</p>

  return (
    <ul className="flex flex-col gap-3">
      {orders.map((o) => (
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
      {q.hasNextPage && (
        <li className="text-center">
          <button type="button" onClick={() => void q.fetchNextPage()} disabled={q.isFetchingNextPage} className="btn-pill-outline py-2.5 disabled:opacity-60">
            {t('account.older_orders')}
          </button>
        </li>
      )}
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
      {q.data.data.payment?.payment_due && (
        <PaymentStatus order={{ order_no: orderNo, payment_method: q.data.data.payment_method, ...q.data.data.payment }} token={q.data.data.payment.token} result={null} lang="en" />
      )}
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
      <HelpLink orderNo={orderNo} />
    </div>
  )
}

const EVERY: SubEvery[] = ['week', '2weeks', 'month']

/** অর্ডারের পাতায়: "এই অর্ডার নিয়ে সাহায্য" → সাপোর্ট ফর্ম (মডিউল helpdesk চালু থাকলে) */
function HelpLink({ orderNo }: { orderNo: string }) {
  const { t } = useTranslation()
  const lp = useLp()
  const q = useQuery({ queryKey: ['account', 'tickets'], queryFn: () => accountApi.tickets(), staleTime: 60_000 })
  if (!q.data?.enabled) return null
  return (
    <Link to={lp(`/account/support?order=${encodeURIComponent(orderNo)}`)} className="self-start text-sm font-semibold text-brand">
      ? {t('support.help_order')}
    </Link>
  )
}

/** ডিলার অ্যাকাউন্ট: অবস্থা আর আবেদন (মডিউল wholesale, v1.27.0) */
export function AccountDealer() {
  const { t } = useTranslation()
  const lang = useLang()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['account', 'dealer'], queryFn: () => accountApi.dealer() })
  const [business, setBusiness] = useState('')
  const [note, setNote] = useState('')
  const m = useMutation({
    mutationFn: () => accountApi.applyDealer({ business_name: business, note: note || undefined }),
    onSuccess: (r) => qc.setQueryData(['account', 'dealer'], { data: r.data }),
  })
  const err = m.error instanceof ApiError ? (Object.values(m.error.errors)[0]?.[0] ?? m.error.message) : null
  if (q.isLoading) return <Loading />
  if (q.isError || !q.data) return <ErrorState onRetry={() => void q.refetch()} />
  const d = q.data.data
  if (!d.enabled) return <p className="rounded-xl bg-pink-25 p-8 text-center text-muted">{t('dealer.off')}</p>
  if (d.status === 'approved') {
    return (
      <div className="flex flex-col gap-2 rounded-2xl bg-[#ECFDF3] p-6 text-[#067647]">
        <p className="heading text-xl">✓ {t('dealer.approved', { name: d.business_name ?? '' })}</p>
        <p>{t('dealer.approved_hint')}</p>
        {d.min_order ? <p className="text-sm">{t('dealer.min_order', { amount: formatPrice(d.min_order, lang) })}</p> : null}
      </div>
    )
  }
  if (d.status === 'pending') return <p className="rounded-2xl bg-[#FFF4DB] p-6 font-semibold text-[#8A5A00]">{t('dealer.pending')}</p>
  const submit = (e: FormEvent) => {
    e.preventDefault()
    m.mutate()
  }
  return (
    <form onSubmit={submit} className="flex flex-col gap-3 rounded-2xl border border-line p-5">
      <p className="heading text-xl">{t('dealer.apply_title')}</p>
      <p className="text-sm text-muted">{t('dealer.apply_hint')}</p>
      {d.status === 'rejected' && <p className="text-sm text-hero">{t('dealer.rejected')}</p>}
      {!d.can_apply && <p className="text-sm text-hero">{t('dealer.need_phone')}</p>}
      <label className="flex flex-col gap-1 text-sm font-medium">{t('dealer.business')}
        <input required minLength={2} maxLength={150} value={business} onChange={(e) => setBusiness(e.target.value)} className={input} />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">{t('dealer.note')}
        <input maxLength={255} value={note} onChange={(e) => setNote(e.target.value)} className={input} />
      </label>
      {err && <p role="alert" className="text-sm text-hero">{err}</p>}
      <button type="submit" disabled={m.isPending || !d.can_apply || d.status === 'rejected'} className="btn-pill self-start">{t('dealer.apply')}</button>
    </form>
  )
}

const AFF_TONE: Record<string, string> = {
  pending: 'bg-[#FFF4DB] text-[#8A5A00]', earned: 'bg-[#EEF4FF] text-[#3538CD]', available: 'bg-[#E3F1EE] text-[#14663A]', cancelled: 'bg-[#F1EEF0] text-muted',
  requested: 'bg-[#FFF4DB] text-[#8A5A00]', paid: 'bg-[#E3F1EE] text-[#14663A]', rejected: 'bg-[#F1EEF0] text-muted',
}

/** Affiliate প্যানেল (মডিউল affiliate, v1.44.0): আবেদন, লিংক, হিসাব, টাকা তোলা */
export function AccountAffiliate() {
  const { t } = useTranslation()
  const lang = useLang()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['account', 'affiliate'], queryFn: () => accountApi.affiliate() })
  const [method, setMethod] = useState('')
  const [account, setAccount] = useState('')
  const [note, setNote] = useState('')
  const [amount, setAmount] = useState('')
  const [page, setPage] = useState('')
  const [copied, setCopied] = useState('')
  const [editAcc, setEditAcc] = useState(false)
  const done = (r: { data: AffiliateInfo }) => qc.setQueryData(['account', 'affiliate'], { data: r.data })
  const apply = useMutation({ mutationFn: () => accountApi.applyAffiliate({ payout_method: method, payout_account: account, note: note || undefined }), onSuccess: done })
  const saveAcc = useMutation({ mutationFn: () => accountApi.affiliateAccount({ payout_method: method, payout_account: account }), onSuccess: (r) => { done(r); setEditAcc(false) } })
  const withdraw = useMutation({ mutationFn: () => accountApi.affiliatePayout(Number(amount)), onSuccess: (r) => { done(r); setAmount('') } })
  const errOf = (e: unknown) => (e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : null)

  if (q.isLoading) return <Loading />
  if (q.isError || !q.data) return <ErrorState onRetry={() => void q.refetch()} />
  const d = q.data.data
  if (!d.enabled) return <p className="rounded-xl bg-pink-25 p-8 text-center text-muted">{t('aff.off')}</p>
  const methods = Object.entries(d.methods ?? {})

  const accountFields = (
    <>
      <label className="flex flex-col gap-1 text-sm font-medium">{t('aff.method')}
        <select required value={method} onChange={(e) => setMethod(e.target.value)} className={input}>
          <option value="">{t('aff.choose')}</option>
          {methods.map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </select>
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">{t('aff.account')}
        <input required minLength={5} maxLength={150} value={account} onChange={(e) => setAccount(e.target.value)} className={input} placeholder={t('aff.account_hint')} />
      </label>
    </>
  )

  if (d.status !== 'approved') {
    if (d.status === 'pending') return <p className="rounded-2xl bg-[#FFF4DB] p-6 font-semibold text-[#8A5A00]">{t('aff.pending')}</p>
    if (d.status === 'rejected' || d.status === 'suspended') return <p className="rounded-2xl bg-pink-25 p-6 text-hero">{t(`aff.${d.status}`)}</p>
    const submit = (e: FormEvent) => {
      e.preventDefault()
      apply.mutate()
    }
    return (
      <form onSubmit={submit} className="flex flex-col gap-3 rounded-2xl border border-line p-5">
        <p className="heading text-xl">{t('aff.apply_title')}</p>
        <p className="text-sm text-muted">{t('aff.apply_hint', { days: d.hold_days ?? 7 })}</p>
        {!d.can_apply && <p className="text-sm text-hero">{t('dealer.need_phone')}</p>}
        {accountFields}
        <label className="flex flex-col gap-1 text-sm font-medium">{t('aff.note')}
          <input maxLength={255} value={note} onChange={(e) => setNote(e.target.value)} className={input} />
        </label>
        {errOf(apply.error) && <p role="alert" className="text-sm text-hero">{errOf(apply.error)}</p>}
        <button type="submit" disabled={apply.isPending || !d.can_apply} className="btn-pill self-start">{t('aff.apply')}</button>
      </form>
    )
  }

  const s = d.stats!
  const home = `${window.location.origin}/?ref=${d.code}`
  let made = ''
  try {
    if (page.trim()) {
      const u = new URL(page.trim(), window.location.origin)
      if (u.origin === window.location.origin) {
        u.searchParams.set('ref', d.code ?? '')
        made = u.toString()
      }
    }
  } catch {
    made = ''
  }
  const copy = (text: string) => {
    void navigator.clipboard?.writeText(text).then(() => {
      setCopied(text)
      window.setTimeout(() => setCopied(''), 2000)
    })
  }
  const linkRow = (text: string) => (
    <div className="flex flex-wrap items-center gap-2">
      <code className="min-w-0 flex-1 truncate rounded-xl bg-pink-25 px-3 py-2.5 text-sm">{text}</code>
      <button type="button" onClick={() => copy(text)} className="btn-pill">{copied === text ? t('aff.copied') : t('aff.copy')}</button>
    </div>
  )
  const card = (label: string, value: string, strong = false) => (
    <div className={`rounded-2xl p-4 ${strong ? 'bg-brand text-white' : 'border border-line'}`}>
      <p className={`text-sm ${strong ? 'opacity-80' : 'text-muted'}`}>{label}</p>
      <p className={`heading text-2xl ${strong ? 'text-white' : ''}`}>{value}</p>
    </div>
  )
  const ask = (e: FormEvent) => {
    e.preventDefault()
    withdraw.mutate()
  }

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-3 rounded-2xl border border-line p-5">
        <p className="heading text-xl">{t('aff.your_link')}</p>
        <p className="text-sm text-muted">{t('aff.link_hint', { rate: d.rate, days: d.cookie_days })}</p>
        {linkRow(home)}
        <label className="flex flex-col gap-1 text-sm font-medium">{t('aff.make_link')}
          <input value={page} onChange={(e) => setPage(e.target.value)} className={input} placeholder={t('aff.make_hint')} />
        </label>
        {made && linkRow(made)}
        <p className="text-sm text-muted">{t('aff.code', { code: d.code })}</p>
      </div>
      <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
        {card(t('aff.balance'), formatPrice(s.balance, lang), true)}
        {card(t('aff.waiting'), formatPrice(s.pending + s.earned, lang))}
        {card(t('aff.paid'), formatPrice(s.paid, lang))}
        {card(t('aff.clicks'), formatNumber(s.clicks, lang))}
        {card(t('aff.orders'), formatNumber(s.orders, lang))}
        {card(t('aff.requested'), formatPrice(s.requested, lang))}
      </div>
      <form onSubmit={ask} className="flex flex-col gap-3 rounded-2xl border border-line p-5">
        <p className="heading text-xl">{t('aff.withdraw')}</p>
        <p className="text-sm text-muted">
          {t('aff.withdraw_hint', { min: formatPrice(d.min_payout ?? 0, lang), days: d.hold_days })}{' '}
          {d.payout_account ? t('aff.pay_to', { to: `${d.methods?.[d.payout_method ?? ''] ?? ''} ${d.payout_account}` }) : ''}
          {' '}<button type="button" className="font-semibold text-brand underline" onClick={() => { setMethod(d.payout_method ?? ''); setAccount(d.payout_account ?? ''); setEditAcc(!editAcc) }}>{t('aff.change_account')}</button>
        </p>
        {editAcc && (
          <div className="flex flex-col gap-3 rounded-xl bg-pink-25 p-4">
            {accountFields}
            {errOf(saveAcc.error) && <p role="alert" className="text-sm text-hero">{errOf(saveAcc.error)}</p>}
            <button type="button" onClick={() => saveAcc.mutate()} disabled={saveAcc.isPending || !method || account.length < 5} className="btn-pill self-start">{t('aff.save')}</button>
          </div>
        )}
        <div className="flex flex-wrap items-end gap-2">
          <label className="flex flex-col gap-1 text-sm font-medium">{t('aff.amount')}
            <input type="number" min={1} step="0.01" required value={amount} onChange={(e) => setAmount(e.target.value)} className={`${input} w-44`} placeholder={String(s.balance)} />
          </label>
          <button type="submit" disabled={withdraw.isPending || s.balance <= 0} className="btn-pill">{t('aff.ask')}</button>
        </div>
        {errOf(withdraw.error) && <p role="alert" className="text-sm text-hero">{errOf(withdraw.error)}</p>}
      </form>
      <div className="rounded-2xl border border-line">
        <p className="heading border-b border-line p-4 text-lg">{t('aff.history')}</p>
        {(d.referrals ?? []).length === 0 ? (
          <p className="p-6 text-center text-muted">{t('aff.none')}</p>
        ) : (
          <ul className="divide-y divide-line">
            {(d.referrals ?? []).map((r, i) => (
              <li key={i} className="flex flex-wrap items-center justify-between gap-2 p-4">
                <span className="flex flex-col"><span className="font-semibold">{r.order_no}</span><span className="text-sm text-muted">{r.date}</span></span>
                <span className="flex items-center gap-3">
                  <span className={`rounded-full px-3 py-1 text-xs font-semibold ${AFF_TONE[r.status] ?? ''}`}>{t(`aff.st.${r.status}`, r.status_label)}</span>
                  <span className="font-bold">{formatPrice(r.amount, lang)}</span>
                </span>
              </li>
            ))}
          </ul>
        )}
      </div>
      {(d.payouts ?? []).length > 0 && (
        <div className="rounded-2xl border border-line">
          <p className="heading border-b border-line p-4 text-lg">{t('aff.payouts')}</p>
          <ul className="divide-y divide-line">
            {(d.payouts ?? []).map((p, i) => (
              <li key={i} className="flex flex-wrap items-center justify-between gap-2 p-4">
                <span className="flex flex-col"><span className="font-semibold">{p.method}{p.reference ? ` · ${p.reference}` : ''}</span><span className="text-sm text-muted">{p.date}{p.note ? ` · ${p.note}` : ''}</span></span>
                <span className="flex items-center gap-3">
                  <span className={`rounded-full px-3 py-1 text-xs font-semibold ${AFF_TONE[p.status] ?? ''}`}>{t(`aff.st.${p.status}`, p.status_label)}</span>
                  <span className="font-bold">{formatPrice(p.amount, lang)}</span>
                </span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  )
}

const TICKET_TONE: Record<string, string> = {
  open: 'bg-[#FFF4DB] text-[#8A5A00]', pending: 'bg-[#EEF4FF] text-[#3538CD]', solved: 'bg-[#E3F1EE] text-[#14663A]', closed: 'bg-[#F1EEF0] text-muted',
}

/** সাপোর্ট: নতুন টিকিট + আমার টিকিটের তালিকা (মডিউল helpdesk, v1.26.0) */
export function AccountSupport() {
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [params] = useSearchParams()
  const q = useQuery({ queryKey: ['account', 'tickets'], queryFn: () => accountApi.tickets() })
  const [f, setF] = useState({ subject: '', category: params.get('order') ? 'order' : '', order_no: params.get('order') ?? '', body: '' })
  const [open, setOpen] = useState(!!params.get('order'))
  const m = useMutation({
    mutationFn: () => accountApi.openTicket({ ...f, order_no: f.order_no || undefined }),
    onSuccess: (r) => {
      void qc.invalidateQueries({ queryKey: ['account', 'tickets'] })
      navigate(lp(`/account/support/${r.data.no}`))
    },
  })
  const err = m.error instanceof ApiError ? (Object.values(m.error.errors)[0]?.[0] ?? m.error.message) : null

  if (q.isLoading) return <Loading />
  if (q.isError) return <ErrorState onRetry={() => void q.refetch()} />
  if (!q.data?.enabled) return <p className="rounded-xl bg-pink-25 p-8 text-center text-muted">{t('support.off')}</p>
  const submit = (e: FormEvent) => {
    e.preventDefault()
    m.mutate()
  }
  return (
    <div className="flex flex-col gap-4">
      {open ? (
        <form onSubmit={submit} className="flex flex-col gap-3 rounded-2xl border border-line p-5">
          <p className="font-semibold">{t('support.new')}</p>
          <label className="flex flex-col gap-1 text-sm font-medium">{t('support.topic')}
            <select required value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })} className={input}>
              <option value="" disabled>{t('support.choose')}</option>
              {q.data.categories.map((c) => <option key={c} value={c}>{t(`support.cat_${c}`)}</option>)}
            </select>
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">{t('support.subject')}
            <input required maxLength={160} value={f.subject} onChange={(e) => setF({ ...f, subject: e.target.value })} className={input} />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">{t('support.order_no')}
            <input maxLength={40} value={f.order_no} onChange={(e) => setF({ ...f, order_no: e.target.value })} className={input} placeholder="GP-261220-1" />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">{t('support.message')}
            <textarea required maxLength={5000} rows={5} value={f.body} onChange={(e) => setF({ ...f, body: e.target.value })}
              className="w-full rounded-xl border border-line-strong bg-white px-4 py-3 outline-none focus:border-brand" />
          </label>
          {err && <p role="alert" className="text-sm text-hero">{err}</p>}
          <div className="flex gap-3">
            <button type="submit" disabled={m.isPending} className="btn-pill">{t('support.send')}</button>
            <button type="button" onClick={() => setOpen(false)} className="btn-pill-outline">{t('support.cancel')}</button>
          </div>
        </form>
      ) : (
        <button type="button" onClick={() => setOpen(true)} className="btn-pill self-start">+ {t('support.new')}</button>
      )}
      {q.data.data.length === 0 ? (
        <p className="rounded-xl bg-pink-25 p-8 text-center text-muted">{t('support.none')}</p>
      ) : (
        <ul className="flex flex-col gap-3">
          {q.data.data.map((tk) => (
            <li key={tk.no}>
              <Link to={lp(`/account/support/${tk.no}`)} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line p-4 text-ink no-underline hover:border-brand">
                <span className="flex min-w-0 flex-col">
                  <span className="font-bold">{tk.subject}</span>
                  <span className="text-sm text-muted">
                    {tk.no} · {t(`support.cat_${tk.category}`)}{tk.order_no ? ` · ${tk.order_no}` : ''} · {toLocaleDigits(new Date(tk.last_message_at ?? tk.created_at).toLocaleDateString('en-GB'), lang)}
                  </span>
                </span>
                <span className={`rounded-full px-3 py-1 text-xs font-semibold ${TICKET_TONE[tk.status] ?? ''}`}>{t(`support.status_${tk.status}`)}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

/** একটা টিকিটের কথোপকথন: উত্তর, বন্ধ */
export function AccountTicket() {
  const { no = '' } = useParams()
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const qc = useQueryClient()
  const [body, setBody] = useState('')
  const q = useQuery({ queryKey: ['account', 'ticket', no], queryFn: () => accountApi.ticket(no) })
  const m = useMutation({
    mutationFn: (b: { body?: string; action?: 'close' }) => accountApi.ticketReply(no, b),
    onSuccess: (r) => {
      qc.setQueryData(['account', 'ticket', no], { data: r.data })
      void qc.invalidateQueries({ queryKey: ['account', 'tickets'] })
      setBody('')
    },
  })
  const err = m.error instanceof ApiError ? (Object.values(m.error.errors)[0]?.[0] ?? m.error.message) : null
  if (q.isLoading) return <Loading />
  if (q.isError || !q.data) return <ErrorState />
  const tk: TicketFull = q.data.data
  const when = (d: string) => toLocaleDigits(new Date(d).toLocaleString('en-GB', { dateStyle: 'medium', timeStyle: 'short' }), lang)
  const send = (e: FormEvent) => {
    e.preventDefault()
    if (body.trim()) m.mutate({ body })
  }
  return (
    <div className="flex flex-col gap-4">
      <Link to={lp('/account/support')} className="text-sm font-semibold text-brand">← {t('support.title')}</Link>
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h2 className="heading text-xl">{tk.subject}</h2>
          <p className="text-sm text-muted">{tk.no} · {t(`support.cat_${tk.category}`)}{tk.order_no ? ` · ${tk.order_no}` : ''}</p>
        </div>
        <span className={`rounded-full px-3 py-1 text-xs font-semibold ${TICKET_TONE[tk.status] ?? ''}`}>{t(`support.status_${tk.status}`)}</span>
      </div>
      <ol className="flex flex-col gap-3">
        {tk.messages.map((msg, i) => (
          <li key={i} className={`max-w-[88%] rounded-2xl p-4 ${msg.from === 'me' ? 'self-end bg-pink-50' : 'self-start border border-line bg-white'}`}>
            <p className="mb-1 text-xs font-semibold text-muted">{msg.from === 'me' ? t('support.you') : t('support.team')} · {when(msg.at)}</p>
            <p className="whitespace-pre-line break-words">{msg.body}</p>
          </li>
        ))}
      </ol>
      {tk.status === 'closed' ? (
        <p className="rounded-xl bg-pink-25 p-4 text-center text-sm text-muted">{t('support.closed_note')}</p>
      ) : (
        <form onSubmit={send} className="flex flex-col gap-2">
          <label htmlFor="tk-reply" className="sr-only">{t('support.message')}</label>
          <textarea id="tk-reply" rows={3} maxLength={5000} value={body} onChange={(e) => setBody(e.target.value)} placeholder={t('support.reply_ph')}
            className="w-full rounded-xl border border-line-strong bg-white px-4 py-3 outline-none focus:border-brand" />
          {err && <p role="alert" className="text-sm text-hero">{err}</p>}
          <div className="flex flex-wrap items-center gap-4">
            <button type="submit" disabled={m.isPending || !body.trim()} className="btn-pill">{t('support.reply')}</button>
            <button type="button" disabled={m.isPending} onClick={() => { if (window.confirm(t('support.close_confirm'))) m.mutate({ action: 'close' }) }}
              className="text-sm font-semibold text-muted hover:text-hero">{t('support.close')}</button>
          </div>
        </form>
      )}
    </div>
  )
}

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
    // সার্ভার এক পাতায় ২৪টা দেয় — বেশি হলে ভাগে ভাগে সব
    queryFn: async () => {
      const parts = Array.from({ length: Math.ceil(ids.length / 24) }, (_, n) => ids.slice(n * 24, n * 24 + 24))
      return { data: (await Promise.all(parts.map((p) => api.products(lang, { ids: p.join(','), page: '1' })))).flatMap((r) => r.data) }
    },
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
    <>
    <form onSubmit={(e) => { e.preventDefault(); m.mutate() }} className="flex max-w-md flex-col gap-4">
      <label className="flex flex-col gap-1.5 font-semibold">{t('checkout.name')}<input required value={name} onChange={(e) => setName(e.target.value)} className={`${input} font-normal`} /></label>
      <label className="flex flex-col gap-1.5 font-semibold">{t('account.by_email')}<input type="email" value={email} onChange={(e) => setEmail(e.target.value)} className={`${input} font-normal`} /></label>
      <label className="flex flex-col gap-1.5 font-semibold">{t('account.by_phone')}<input disabled value={user?.phone ?? '—'} className={`${input} bg-pink-25 font-normal`} /></label>
      {err && <p role="alert" className="text-sm text-hero">{err}</p>}
      {m.isSuccess && <p role="status" className="text-sm text-[#14663A]">✓ {t('account.saved')}</p>}
      <button type="submit" disabled={m.isPending} className="btn-pill self-start">{t('account.save')}</button>
    </form>
    <NotificationSwitch />
    </>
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
