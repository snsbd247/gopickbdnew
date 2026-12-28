/**
 * ফর্মে ভুল থাকলে প্রথম ভুলের ঘরে নিয়ে যাওয়া। মোবাইলে বাটন অনেক নিচে,
 * তাই ওপরের লেখা চোখে পড়ত না, মনে হতো বাটন কাজ করছে না।
 */
export function showFirstError(root: string): void {
  window.setTimeout(() => {
    const msg = document.querySelector<HTMLElement>(`${root} [role="alert"]`)
    if (!msg) return
    msg.scrollIntoView({ block: 'center', behavior: 'smooth' })
    msg.parentElement?.querySelector<HTMLElement>('input:not([type="hidden"]), textarea, select')?.focus({ preventScroll: true })
  }, 60) // এরর আঁকা হওয়ার পর
}
