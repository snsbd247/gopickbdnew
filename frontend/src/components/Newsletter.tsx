import { useMutation } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useLang } from '../hooks/useLang'
import { api } from '../lib/api'
import { IconArrowRight, IconMail } from './Icons'

export default function Newsletter() {
  const { t } = useTranslation()
  const lang = useLang()
  const [email, setEmail] = useState('')
  const [website, setWebsite] = useState('') // honeypot
  const m = useMutation({ mutationFn: () => api.subscribe(lang, email, website) })

  const submit = (e: FormEvent) => {
    e.preventDefault()
    m.mutate()
  }

  return (
    <section className="bg-pink-50">
      <div className="container-x flex flex-wrap items-center justify-center gap-x-7 gap-y-2.5 py-4 sm:gap-y-4 sm:py-6">
        {/* মোবাইলে আইকন + লেখা এক লাইনে, স্ক্রিনের চওড়া অনুযায়ী ছোট (মালিক 2026-12-11: জায়গা কম নেবে) */}
        <div className="flex w-full items-center justify-center gap-1.5 sm:w-auto sm:gap-7">
          <IconMail size={36} className="h-[min(5.4vw,28px)] w-[min(5.4vw,28px)] shrink-0 text-brand sm:h-9 sm:w-9" strokeWidth={1.6} />
          <p className="font-heading text-[min(3.6vw,20px)] font-bold whitespace-nowrap text-brand sm:text-xl">{t('newsletter.title')}</p>
        </div>
        {m.isSuccess ? (
          <p role="status" className="font-semibold text-brand">
            {t('newsletter.thanks')}
          </p>
        ) : (
          <form onSubmit={submit} className="flex h-[46px] w-full max-w-[420px] overflow-hidden rounded-full border border-brand-border bg-white">
            <label htmlFor="nl-email" className="sr-only">
              {t('newsletter.placeholder')}
            </label>
            <input
              id="nl-email"
              type="email"
              required
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder={t('newsletter.placeholder')}
              className="min-w-0 flex-1 border-0 px-5 outline-none"
            />
            <input
              type="text"
              name="website"
              value={website}
              onChange={(e) => setWebsite(e.target.value)}
              tabIndex={-1}
              autoComplete="off"
              aria-hidden
              className="hidden"
            />
            <button type="submit" disabled={m.isPending} className="btn-glass flex items-center gap-2 bg-brand px-5 font-semibold whitespace-nowrap text-white hover:bg-brand-dark disabled:opacity-60">
              {t('newsletter.button')}
              <IconArrowRight size={16} />
            </button>
          </form>
        )}
        {m.isError && (
          <p role="alert" className="w-full text-center text-sm text-hero">
            {t('newsletter.error')}
          </p>
        )}
      </div>
    </section>
  )
}
