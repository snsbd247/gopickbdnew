import { useTranslation } from 'react-i18next'

export function Loading({ className = 'py-24' }: { className?: string }) {
  const { t } = useTranslation()
  return (
    <div role="status" className={`flex items-center justify-center ${className}`}>
      <span className="h-8 w-8 animate-spin rounded-full border-[3px] border-pink-50 border-t-brand" aria-hidden />
      <span className="sr-only">{t('common.loading')}</span>
    </div>
  )
}

export function ErrorState({ onRetry }: { onRetry?: () => void }) {
  const { t } = useTranslation()
  return (
    <div role="alert" className="container-x flex flex-col items-center gap-4 py-20 text-center">
      <p className="text-muted">{t('common.error')}</p>
      {onRetry && (
        <button type="button" onClick={onRetry} className="btn-pill">
          {t('common.retry')}
        </button>
      )}
    </div>
  )
}

export function SkeletonGrid({ n = 4 }: { n?: number }) {
  return (
    <div className="grid grid-cols-2 gap-3 m3:max-sm:grid-cols-3 m3:max-sm:gap-2 sm:gap-5 lg:grid-cols-4 wide:2xl:grid-cols-6">
      {Array.from({ length: n }).map((_, i) => (
        <div key={i} className="animate-pulse overflow-hidden rounded-xl border border-line">
          <div className="aspect-[5/4] bg-pink-25" />
          <div className="space-y-2 p-3">
            <div className="h-4 rounded bg-pink-25" />
            <div className="h-4 w-2/3 rounded bg-pink-25" />
          </div>
        </div>
      ))}
    </div>
  )
}
