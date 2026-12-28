import { Component, type ReactNode } from 'react'

const RELOADED = 'nr_reloaded_at'

/** নতুন ভার্সন এলে পুরনো ট্যাবের JS ফাইল আর থাকে না, বা নেটওয়ার্কে ফাইল নামেনি */
const isLoadError = (e: unknown) => /dynamically imported module|importing a module script|Failed to fetch|ChunkLoad|preload CSS/i.test(String((e as Error)?.message ?? e))

/** পেজে সমস্যা হলে সাদা পাতা নয়: ফাইল না নামলে একবার নিজে রিলোড, নইলে "Reload" বাটন */
export default class ErrorBoundary extends Component<{ children: ReactNode }, { error: unknown }> {
  state = { error: null as unknown }

  static getDerivedStateFromError(error: unknown) {
    return { error }
  }

  componentDidCatch(error: unknown) {
    if (!isLoadError(error)) return
    try {
      const last = Number(sessionStorage.getItem(RELOADED) ?? 0)
      if (Date.now() - last < 60_000) return // বারবার রিলোড নয়
      sessionStorage.setItem(RELOADED, String(Date.now()))
      window.location.reload()
    } catch {
      /* storage বন্ধ — নিচের বাটন আছে */
    }
  }

  render() {
    if (!this.state.error) return this.props.children
    return (
      <div role="alert" className="flex min-h-[60vh] flex-col items-center justify-center gap-4 px-6 text-center">
        <h1 className="heading text-2xl">This page could not be loaded</h1>
        <p className="text-muted">Please check your internet connection and try again. Your cart is saved.</p>
        <div className="flex gap-3">
          <button type="button" onClick={() => window.location.reload()} className="btn-pill">Reload</button>
          <a href="/" className="btn-pill-outline">Home</a>
        </div>
      </div>
    )
  }
}
