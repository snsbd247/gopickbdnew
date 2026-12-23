import { useQuery } from '@tanstack/react-query'
import { useParams } from 'react-router-dom'
import { ErrorState, Loading } from '../components/States'
import { useDocumentTitle } from '../hooks/useDocumentTitle'
import { useLang } from '../hooks/useLang'
import { api, ApiError } from '../lib/api'
import NotFoundPage from './NotFoundPage'

export default function StaticPage() {
  const { slug = '' } = useParams()
  const lang = useLang()
  const q = useQuery({
    queryKey: ['page', lang, slug],
    queryFn: () => api.page(lang, slug),
    retry: (n, e) => !(e instanceof ApiError && e.status === 404) && n < 2,
  })

  useDocumentTitle(q.data?.data.title)

  if (q.isLoading) return <Loading />
  if (q.error instanceof ApiError && q.error.status === 404) return <NotFoundPage />
  if (q.isError || !q.data) return <ErrorState onRetry={() => void q.refetch()} />

  return (
    <article className="container-x max-w-3xl py-10">
      <h1 className="heading mb-6 text-3xl">{q.data.data.title}</h1>
      {/* অ্যাডমিনের RichEditor কনটেন্ট */}
      <div className="prose-rich leading-relaxed text-ink-body" dangerouslySetInnerHTML={{ __html: q.data.data.content ?? '' }} />
    </article>
  )
}
