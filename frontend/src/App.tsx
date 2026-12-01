import { lazy, Suspense } from 'react'
import { Route, Routes } from 'react-router-dom'
import { Loading } from './components/States'
import StoreLayout from './components/StoreLayout'
import HomePage from './pages/HomePage'
import NotFoundPage from './pages/NotFoundPage'

// হোমপেজ ছাড়া বাকি পেজ আলাদা chunk-এ (প্রথম লোড দ্রুত হয়)
const ListingPage = lazy(() => import('./pages/ListingPage'))
const ProductPage = lazy(() => import('./pages/ProductPage'))
const StaticPage = lazy(() => import('./pages/StaticPage'))

const wrap = (el: React.ReactNode) => <Suspense fallback={<Loading className="py-40" />}>{el}</Suspense>

/** একই রাউট দুইবার: '/' (English, ডিফল্ট) আর '/bn' (বাংলা) */
function storeRoutes(prefix: string) {
  return (
    <Route key={prefix || 'en'} path={prefix || '/'} element={<StoreLayout />}>
      <Route index element={<HomePage />} />
      <Route path="category/:slug" element={wrap(<ListingPage />)} />
      <Route path="products" element={wrap(<ListingPage />)} />
      <Route path="product/:slug" element={wrap(<ProductPage />)} />
      <Route path="page/:slug" element={wrap(<StaticPage />)} />
      <Route path="*" element={<NotFoundPage />} />
    </Route>
  )
}

export default function App() {
  return <Routes>{[storeRoutes('/bn'), storeRoutes('')]}</Routes>
}
