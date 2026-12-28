import { useMutation } from '@tanstack/react-query'
import { useState, type FormEvent, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { useDocumentTitle } from '../hooks/useDocumentTitle'
import { useLang, useLp } from '../hooks/useLang'
import { accountApi, ApiError, normalizePhone } from '../lib/api'

const input = 'h-12 w-full rounded-xl border border-line-strong bg-white px-4 outline-none focus:border-brand'

function firstError(e: unknown, fallback: string): string | null {
  if (!e) return null
  if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message ?? fallback
  return fallback
}

function Card({ title, children }: { title: string; children: ReactNode }) {
  useDocumentTitle(title)
  return (
    <div className="container-x flex justify-center py-10">
      <div className="w-full max-w-md rounded-2xl border border-line p-6 shadow-[0_4px_20px_color-mix(in_srgb,var(--color-brand)_8%,transparent)] sm:p-8">
        <h1 className="heading mb-6 text-center text-2xl">{title}</h1>
        {children}
      </div>
    </div>
  )
}

function Tabs<T extends string>({ value, options, onChange }: { value: T; options: [T, string][]; onChange: (v: T) => void }) {
  return (
    <div role="tablist" className="mb-5 grid grid-cols-2 gap-1 rounded-full bg-pink-50 p-1">
      {options.map(([k, label]) => (
        <button key={k} type="button" role="tab" aria-selected={value === k} onClick={() => onChange(k)} className={`min-h-10 rounded-full px-2 py-1 text-sm leading-tight font-semibold ${value === k ? 'bg-brand text-white' : 'text-ink'}`}>
          {label}
        </button>
      ))}
    </div>
  )
}

/** ফোনে OTP পাঠানো + কোড ঘর */
function OtpField({ phone, purpose, otp, setOtp }: { phone: string; purpose: 'register' | 'login' | 'reset'; otp: string; setOtp: (v: string) => void }) {
  const { t } = useTranslation()
  const lang = useLang()
  const send = useMutation({ mutationFn: () => accountApi.sendOtp(phone, purpose, lang) })
  const err = firstError(send.error, t('common.error'))

  return (
    <div className="flex flex-col gap-2">
      <div className="flex gap-2">
        <input inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={otp} onChange={(e) => setOtp(e.target.value.replace(/\D/g, ''))} placeholder={t('account.code')} aria-label={t('account.code')} className={`${input} tracking-[4px]`} />
        <button type="button" disabled={!normalizePhone(phone) || send.isPending} onClick={() => send.mutate()} className="btn-pill-outline shrink-0 px-4 py-0 text-sm disabled:opacity-50">
          {send.isSuccess ? t('account.resend') : t('account.send_code')}
        </button>
      </div>
      {send.isSuccess && <p role="status" className="text-xs text-[#14663A]">{t('account.code_sent', { phone })}{send.data.debug_code ? ` · ${t('account.debug_code', { code: send.data.debug_code })}` : ''}</p>}
      {err && <p role="alert" className="text-sm text-hero">{err}</p>}
    </div>
  )
}

function useAfterLogin() {
  const { setUser } = useAuth()
  const navigate = useNavigate()
  const lp = useLp()
  const [params] = useSearchParams()
  return (u: Parameters<typeof setUser>[0]) => {
    setUser(u)
    const next = params.get('next')
    navigate(next && next.startsWith('/') ? next : lp('/account'), { replace: true })
  }
}

export function LoginPage() {
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const done = useAfterLogin()
  const [mode, setMode] = useState<'password' | 'otp'>('password')
  const [login, setLogin] = useState('')
  const [password, setPassword] = useState('')
  const [phone, setPhone] = useState('')
  const [otp, setOtp] = useState('')

  const m = useMutation({
    mutationFn: () => (mode === 'password' ? accountApi.login(login.trim(), password, lang) : accountApi.otpLogin(phone, otp, lang)),
    onSuccess: (r) => done(r.user),
  })

  const submit = (e: FormEvent) => {
    e.preventDefault()
    m.mutate()
  }

  return (
    <Card title={t('account.login')}>
      <Tabs value={mode} onChange={(v) => { setMode(v); m.reset() }} options={[['password', t('account.with_password')], ['otp', t('account.with_otp')]]} />
      <form onSubmit={submit} className="flex flex-col gap-4">
        {mode === 'password' ? (
          <>
            <label className="flex flex-col gap-1.5 font-semibold">{t('account.login_field')}
              <input required autoComplete="username" value={login} onChange={(e) => setLogin(e.target.value)} className={`${input} font-normal`} />
            </label>
            <label className="flex flex-col gap-1.5 font-semibold">{t('account.password')}
              <input required type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} className={`${input} font-normal`} />
            </label>
          </>
        ) : (
          <>
            <label className="flex flex-col gap-1.5 font-semibold">{t('account.by_phone')}
              <input required type="tel" inputMode="tel" autoComplete="tel" placeholder="01XXXXXXXXX" value={phone} onChange={(e) => setPhone(e.target.value)} className={`${input} font-normal`} />
            </label>
            <OtpField phone={phone} purpose="login" otp={otp} setOtp={setOtp} />
          </>
        )}
        {m.error && <p role="alert" className="text-sm text-hero">{firstError(m.error, t('common.error'))}</p>}
        <button type="submit" disabled={m.isPending} className="btn-pill h-12 disabled:opacity-60">{t('account.login')}</button>
        <div className="flex justify-between text-sm">
          <Link to={lp('/forgot-password')}>{t('account.forgot')}</Link>
          <span>{t('account.no_account')} <Link to={lp('/register')} className="font-semibold">{t('account.register')}</Link></span>
        </div>
      </form>
    </Card>
  )
}

export function RegisterPage() {
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const done = useAfterLogin()
  const [mode, setMode] = useState<'phone' | 'email'>('phone')
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [email, setEmail] = useState('')
  const [otp, setOtp] = useState('')
  const [password, setPassword] = useState('')

  const m = useMutation({
    mutationFn: () => accountApi.register(mode === 'phone' ? { name, phone, otp, password } : { name, email, password }, lang),
    onSuccess: (r) => done(r.user),
  })

  return (
    <Card title={t('account.register')}>
      <Tabs value={mode} onChange={(v) => { setMode(v); m.reset() }} options={[['phone', t('account.by_phone')], ['email', t('account.by_email')]]} />
      <form onSubmit={(e) => { e.preventDefault(); m.mutate() }} className="flex flex-col gap-4">
        <label className="flex flex-col gap-1.5 font-semibold">{t('checkout.name')}
          <input required autoComplete="name" value={name} onChange={(e) => setName(e.target.value)} className={`${input} font-normal`} />
        </label>
        {mode === 'phone' ? (
          <>
            <label className="flex flex-col gap-1.5 font-semibold">{t('account.by_phone')}
              <input required type="tel" inputMode="tel" autoComplete="tel" placeholder="01XXXXXXXXX" value={phone} onChange={(e) => setPhone(e.target.value)} className={`${input} font-normal`} />
            </label>
            <OtpField phone={phone} purpose="register" otp={otp} setOtp={setOtp} />
          </>
        ) : (
          <label className="flex flex-col gap-1.5 font-semibold">{t('account.by_email')}
            <input required type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} className={`${input} font-normal`} />
          </label>
        )}
        <label className="flex flex-col gap-1.5 font-semibold">{t('account.password')}
          <input required type="password" minLength={8} autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} className={`${input} font-normal`} />
          <span className="text-xs font-normal text-muted">{t('account.password_hint')}</span>
        </label>
        {mode === 'phone' && <p className="text-xs text-muted">{t('account.guest_link')}</p>}
        {m.error && <p role="alert" className="text-sm text-hero">{firstError(m.error, t('common.error'))}</p>}
        <button type="submit" disabled={m.isPending} className="btn-pill h-12 disabled:opacity-60">{t('account.register')}</button>
        <p className="text-center text-sm">{t('account.have_account')} <Link to={lp('/login')} className="font-semibold">{t('account.login')}</Link></p>
      </form>
    </Card>
  )
}

export function ForgotPasswordPage() {
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const [mode, setMode] = useState<'phone' | 'email'>('phone')
  const [phone, setPhone] = useState('')
  const [otp, setOtp] = useState('')
  const [password, setPassword] = useState('')
  const [email, setEmail] = useState('')

  const m = useMutation({
    mutationFn: () => (mode === 'phone' ? accountApi.otpReset({ phone, otp, password }, lang) : accountApi.forgotEmail(email, lang)),
  })

  return (
    <Card title={t('account.reset_title')}>
      <Tabs value={mode} onChange={(v) => { setMode(v); m.reset() }} options={[['phone', t('account.reset_by_phone')], ['email', t('account.reset_by_email')]]} />
      {m.isSuccess ? (
        <div className="flex flex-col gap-4 text-center">
          <p role="status" className="text-[#14663A]">{mode === 'phone' ? t('account.reset_done') : t('account.email_sent')}</p>
          <Link to={lp('/login')} className="btn-pill">{t('account.login')}</Link>
        </div>
      ) : (
        <form onSubmit={(e) => { e.preventDefault(); m.mutate() }} className="flex flex-col gap-4">
          {mode === 'phone' ? (
            <>
              <label className="flex flex-col gap-1.5 font-semibold">{t('account.by_phone')}
                <input required type="tel" inputMode="tel" placeholder="01XXXXXXXXX" value={phone} onChange={(e) => setPhone(e.target.value)} className={`${input} font-normal`} />
              </label>
              <OtpField phone={phone} purpose="reset" otp={otp} setOtp={setOtp} />
              <label className="flex flex-col gap-1.5 font-semibold">{t('account.new_password')}
                <input required type="password" minLength={8} autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} className={`${input} font-normal`} />
              </label>
            </>
          ) : (
            <label className="flex flex-col gap-1.5 font-semibold">{t('account.by_email')}
              <input required type="email" value={email} onChange={(e) => setEmail(e.target.value)} className={`${input} font-normal`} />
            </label>
          )}
          {m.error && <p role="alert" className="text-sm text-hero">{firstError(m.error, t('common.error'))}</p>}
          <button type="submit" disabled={m.isPending} className="btn-pill h-12 disabled:opacity-60">{mode === 'phone' ? t('account.reset_btn') : t('account.send_code')}</button>
        </form>
      )}
    </Card>
  )
}

export function ResetPasswordPage() {
  const { t } = useTranslation()
  const lang = useLang()
  const lp = useLp()
  const [params] = useSearchParams()
  const [password, setPassword] = useState('')
  const m = useMutation({ mutationFn: () => accountApi.resetEmail({ email: params.get('email') ?? '', token: params.get('token') ?? '', password }, lang) })

  return (
    <Card title={t('account.reset_title')}>
      {m.isSuccess ? (
        <div className="flex flex-col gap-4 text-center">
          <p role="status" className="text-[#14663A]">{t('account.reset_done')}</p>
          <Link to={lp('/login')} className="btn-pill">{t('account.login')}</Link>
        </div>
      ) : (
        <form onSubmit={(e) => { e.preventDefault(); m.mutate() }} className="flex flex-col gap-4">
          <label className="flex flex-col gap-1.5 font-semibold">{t('account.new_password')}
            <input required type="password" minLength={8} autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} className={`${input} font-normal`} />
          </label>
          {m.error && <p role="alert" className="text-sm text-hero">{firstError(m.error, t('common.error'))}</p>}
          <button type="submit" disabled={m.isPending} className="btn-pill h-12 disabled:opacity-60">{t('account.reset_btn')}</button>
        </form>
      )}
    </Card>
  )
}
