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
      <div className="container-x flex flex-wrap items-center justify-center gap-x-7 gap-y-4 py-6">
        <IconMail size={36} className="text-brand" strokeWidth={1.4} />
        <p className="font-heading text-xl font-bold text-brand">{t('newsletter.title')}</p>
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
