import { Suspense } from 'react'
import { Navigate, Route, Routes, useLocation } from 'react-router-dom'
import { Loading } from './components/States'
import { stripLang } from './hooks/useLang'
import { lazyPage as lazy } from './lib/lazyPage'
import NotFoundPage from './pages/NotFoundPage'

// স্টোর layout আর হোমপেজও আলাদা chunk-এ — /lp/:slug ল্যান্ডিং ট্রাফিক স্টোরের খোলস নামায় না
const StoreLayout = lazy(() => import('./components/StoreLayout'))
const HomePage = lazy(() => import('./pages/HomePage'))
// বাকি পেজ আলাদা chunk-এ (প্রথম লোড দ্রুত হয়)
const ListingPage = lazy(() => import('./pages/ListingPage'))
const ProductPage = lazy(() => import('./pages/ProductPage'))
const StaticPage = lazy(() => import('./pages/StaticPage'))
const CartPage = lazy(() => import('./pages/CartPage'))
const CheckoutPage = lazy(() => import('./pages/CheckoutPage'))
const ThankYouPage = lazy(() => import('./pages/ThankYouPage'))
const TrackPage = lazy(() => import('./pages/TrackPage'))
const WarrantyPage = lazy(() => import('./pages/WarrantyPage'))
const named = <K extends string>(loader: () => Promise<Record<K, React.ComponentType>>, k: K) => lazy<object>(() => loader().then((m) => ({ default: m[k] })))
const auth = () => import('./pages/AuthPages')
const acct = () => import('./pages/AccountPages')
const LoginPage = named(auth, 'LoginPage')
const RegisterPage = named(auth, 'RegisterPage')
const ForgotPasswordPage = named(auth, 'ForgotPasswordPage')
const ResetPasswordPage = named(auth, 'ResetPasswordPage')
const AccountLayout = named(acct, 'AccountLayout')
const AccountOrders = named(acct, 'AccountOrders')
const AccountOrderDetail = named(acct, 'AccountOrderDetail')
const AccountWishlist = named(acct, 'AccountWishlist')
const AccountWallet = named(acct, 'AccountWallet')
const AccountSubscriptions = named(acct, 'AccountSubscriptions')
const AccountSupport = named(acct, 'AccountSupport')
const AccountDealer = named(acct, 'AccountDealer')
const AccountAffiliate = named(acct, 'AccountAffiliate')
const AccountTicket = named(acct, 'AccountTicket')
const AccountAddresses = named(acct, 'AccountAddresses')
const AccountProfile = named(acct, 'AccountProfile')
// ল্যান্ডিং পেজ — স্টোর layout-এর বাইরে, সম্পূর্ণ আলাদা
const LandingPage = lazy(() => import('./pages/LandingPage'))
const LandingThankYou = lazy(() => import('./pages/LandingThankYou'))

/** প্রথম পেজের JS আগে নামিয়ে তারপর রেন্ডার (main.tsx) — মাঝে ঘোরার চিহ্ন আর লাফ থাকে না */
// eslint-disable-next-line react-refresh/only-export-components
export function preloadPage(path: string): Promise<unknown> {
  const p = path.replace(/^\/bn(?=\/|$)/, '') || '/'
  if (p.startsWith('/lp/')) return p.endsWith('/thank-you') ? LandingThankYou.preload() : LandingPage.preload()
  const page =
    p === '/' ? HomePage
    : p === '/products' || p.startsWith('/category/') ? ListingPage
    : p.startsWith('/product/') ? ProductPage
    : p.startsWith('/page/') ? StaticPage
    : p === '/cart' ? CartPage
    : p === '/checkout' ? CheckoutPage
    : null
  return Promise.all([StoreLayout.preload(), page?.preload()])
}

const wrap = (el: React.ReactNode) => <Suspense fallback={<Loading className="py-40" />}>{el}</Suspense>

/** Store routes (English only since v1.39.0) */
function storeRoutes(prefix: string) {
  return (
    <Route key={prefix || 'en'} path={prefix || '/'} element={wrap(<StoreLayout />)}>
      <Route index element={wrap(<HomePage />)} />
      <Route path="category/:slug" element={wrap(<ListingPage />)} />
      <Route path="products" element={wrap(<ListingPage />)} />
      <Route path="product/:slug" element={wrap(<ProductPage />)} />
      <Route path="page/:slug" element={wrap(<StaticPage />)} />
      <Route path="cart" element={wrap(<CartPage />)} />
      <Route path="checkout" element={wrap(<CheckoutPage />)} />
      <Route path="order/:orderNo/thank-you" element={wrap(<ThankYouPage />)} />
      <Route path="track-order" element={wrap(<TrackPage />)} />
      <Route path="cancel-order" element={wrap(<TrackPage key="cancel" mode="cancel" />)} />
      <Route path="track/:orderNo" element={wrap(<TrackPage />)} />
      <Route path="warranty" element={wrap(<WarrantyPage />)} />
      <Route path="login" element={wrap(<LoginPage />)} />
      <Route path="register" element={wrap(<RegisterPage />)} />
      <Route path="forgot-password" element={wrap(<ForgotPasswordPage />)} />
      <Route path="reset-password" element={wrap(<ResetPasswordPage />)} />
      <Route path="wishlist" element={wrap(<div className="container-x py-8"><AccountWishlist /></div>)} />
      <Route path="account" element={wrap(<AccountLayout />)}>
        <Route index element={wrap(<AccountOrders />)} />
        <Route path="orders/:orderNo" element={wrap(<AccountOrderDetail />)} />
        <Route path="wishlist" element={wrap(<AccountWishlist />)} />
        <Route path="wallet" element={wrap(<AccountWallet />)} />
        <Route path="subscriptions" element={wrap(<AccountSubscriptions />)} />
        <Route path="support" element={wrap(<AccountSupport />)} />
        <Route path="dealer" element={wrap(<AccountDealer />)} />
        <Route path="affiliate" element={wrap(<AccountAffiliate />)} />
        <Route path="support/:no" element={wrap(<AccountTicket />)} />
        <Route path="addresses" element={wrap(<AccountAddresses />)} />
        <Route path="profile" element={wrap(<AccountProfile />)} />
      </Route>
      <Route path="*" element={<NotFoundPage />} />
    </Route>
  )
}

/** Old /bn/... links (before v1.39.0) → same page in English */
function OldBanglaLink() {
  const { pathname, search } = useLocation()
  return <Navigate to={stripLang(pathname) + search} replace />
}

export default function App() {
  return (
    <Routes>
      <Route path="/lp/:slug" element={wrap(<LandingPage />)} />
      <Route path="/lp/:slug/thank-you" element={wrap(<LandingThankYou />)} />
      <Route path="/bn/*" element={<OldBanglaLink />} />
      {storeRoutes('')}
    </Routes>
  )
}
