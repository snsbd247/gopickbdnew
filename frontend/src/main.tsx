import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
// দোকানের সব পেজে লাগে এমন ছোট অংশ মূল ফাইলেই, নইলে HTTP/1.1 হোস্টিং-এ ৭টা বাড়তি ফাইল (v1.55.2)
import './components/AppPrompt'
import './components/BrandLogo'
import './components/Countdown'
import './components/Icons'
import './components/ProductCard'
import './hooks/useSite'
import App, { preloadPage } from './App'
import ErrorBoundary from './components/ErrorBoundary'
import { AuthProvider } from './context/AuthContext'
import { CartProvider } from './context/CartContext'
import { WishlistProvider } from './context/WishlistContext'
import './i18n'
import './index.css'
import { captureUtm } from './lib/api'
import type { Bootstrap, HomeData } from './lib/types'

captureUtm()

const queryClient = new QueryClient({
  defaultOptions: { queries: { staleTime: 60_000, refetchOnWindowFocus: false } },
})

// সার্ভার পেজের সাথেই সাইটের তথ্য (আর হোমপেজের পণ্য) পাঠায় — আলাদা API কলের অপেক্ষা নেই (v1.55.1)
declare global {
  interface Window {
    __DATA__?: { bootstrap?: Bootstrap; home?: HomeData }
  }
}
if (window.__DATA__?.bootstrap) queryClient.setQueryData(['bootstrap', 'en'], window.__DATA__.bootstrap)
if (window.__DATA__?.home) queryClient.setQueryData(['home', 'en'], window.__DATA__.home)

const start = () => createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <BrowserRouter>
        <AuthProvider>
          <CartProvider>
            <WishlistProvider>
              <ErrorBoundary>
                <App />
              </ErrorBoundary>
            </WishlistProvider>
          </CartProvider>
        </AuthProvider>
      </BrowserRouter>
    </QueryClientProvider>
  </StrictMode>,
)

// JS না নামলেও রেন্ডার হবে — তখন lazy নিজে আবার চেষ্টা করে
void preloadPage(window.location.pathname).then(start, start)
