import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useLp } from '../hooks/useLang'

export default function NotFoundPage() {
  const { t } = useTranslation()
  const lp = useLp()
  return (
    <div className="container-x flex flex-col items-center gap-5 py-24 text-center">
      <p className="font-heading text-7xl font-extrabold text-pink-50" style={{ WebkitTextStroke: '2px var(--color-brand)' }}>
        404
      </p>
      <h1 className="heading text-2xl">{t('common.not_found')}</h1>
      <Link to={lp('/')} className="btn-pill">
        {t('common.back_home')}
      </Link>
    </div>
  )
}
