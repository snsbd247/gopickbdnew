import type { SVGProps } from 'react'

type P = SVGProps<SVGSVGElement> & { size?: number }

const base = (size = 20, rest: SVGProps<SVGSVGElement>) => ({
  width: size,
  height: size,
  viewBox: '0 0 24 24',
  fill: 'none',
  stroke: 'currentColor',
  strokeWidth: 1.8,
  strokeLinecap: 'round' as const,
  strokeLinejoin: 'round' as const,
  'aria-hidden': true,
  ...rest,
})

export const IconTruck = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <path d="M2 6h12v10H2zM14 9h4l3 3.5V16h-7" />
    <circle cx="6" cy="17.5" r="1.8" />
    <circle cx="17" cy="17.5" r="1.8" />
  </svg>
)
export const IconShield = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <path d="M12 3l8 3v6c0 4.5-3.4 8.2-8 9-4.6-.8-8-4.5-8-9V6z" />
    <path d="M8.5 12l2.5 2.5 4.5-4.5" />
  </svg>
)
export const IconBadge = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <path d="M12 2.5l2.4 1.7 2.9-.2.9 2.8 2.4 1.7-.9 2.8.9 2.8-2.4 1.7-.9 2.8-2.9-.2L12 21.5l-2.4-1.7-2.9.2-.9-2.8-2.4-1.7.9-2.8-.9-2.8 2.4-1.7.9-2.8 2.9.2z" />
    <path d="M8.5 12l2.5 2.5 4.5-4.5" />
  </svg>
)
export const IconSwap = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <path d="M4 12a8 8 0 0 1 14-5.3L20 8M20 4v4h-4M20 12a8 8 0 0 1-14 5.3L4 16M4 20v-4h4" />
  </svg>
)
export const IconCard = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <rect x="2.5" y="5" width="19" height="14" rx="2" />
    <path d="M2.5 10h19M6 15h4" />
  </svg>
)
export const IconSearch = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <circle cx="11" cy="11" r="7" />
    <path d="M20 20l-4-4" />
  </svg>
)
export const IconUser = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <circle cx="12" cy="8" r="4" />
    <path d="M4 21c1-4 4-6 8-6s7 2 8 6" />
  </svg>
)
export const IconHeart = ({ size, filled, ...r }: P & { filled?: boolean }) => (
  <svg {...base(size, r)} fill={filled ? 'currentColor' : 'none'}>
    <path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z" />
  </svg>
)
export const IconCart = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <path d="M2 4h3l2.5 11h11L21 8H7" />
    <circle cx="9" cy="19.5" r="1.5" />
    <circle cx="17" cy="19.5" r="1.5" />
  </svg>
)
export const IconMenu = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <path d="M4 6h16M4 12h16M4 18h16" />
  </svg>
)
export const IconClose = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <path d="M6 6l12 12M18 6L6 18" />
  </svg>
)
export const IconChevronDown = ({ size, ...r }: P) => (
  <svg {...base(size, r)} strokeWidth={2.4}>
    <path d="M6 9l6 6 6-6" />
  </svg>
)
export const IconChevronLeft = ({ size, ...r }: P) => (
  <svg {...base(size, r)} strokeWidth={2.2}>
    <path d="M15 6l-6 6 6 6" />
  </svg>
)
export const IconChevronRight = ({ size, ...r }: P) => (
  <svg {...base(size, r)} strokeWidth={2.2}>
    <path d="M9 6l6 6-6 6" />
  </svg>
)
export const IconArrowRight = ({ size, ...r }: P) => (
  <svg {...base(size, r)} strokeWidth={2.2}>
    <path d="M5 12h14M13 6l6 6-6 6" />
  </svg>
)
export const IconWhatsApp = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <path d="M4 20l1.3-3.8A8 8 0 1 1 8 19z" />
    <path d="M9 9.5c0 3 2.5 5.5 5.5 5.5" />
  </svg>
)
export const IconPhone = ({ size = 20, ...r }: P) => (
  <svg width={size} height={size} viewBox="0 0 24 24" fill="currentColor" aria-hidden {...r}>
    <path d="M6.6 10.8a15.2 15.2 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z" />
  </svg>
)
export const IconMail = ({ size, ...r }: P) => (
  <svg {...base(size, r)} viewBox="0 0 24 20">
    <rect x="1.5" y="2" width="21" height="16" rx="1.5" />
    <path d="M2 3l10 8 10-8" />
  </svg>
)
export const IconPin = ({ size = 20, ...r }: P) => (
  <svg width={size} height={size} viewBox="0 0 24 24" fill="currentColor" aria-hidden {...r}>
    <path d="M12 2a7 7 0 0 0-7 7c0 5 7 13 7 13s7-8 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z" />
  </svg>
)
export const IconFlame = ({ size = 18, ...r }: P) => (
  <svg width={size} height={size} viewBox="0 0 24 24" fill="#F0532D" aria-hidden {...r}>
    <path d="M12 2c1 4 5 5.5 5 11a5 5 0 0 1-10 0c0-2.5 1.2-3.8 2.2-5 .3 1.6 1 2.6 2 3C11 8 11 5 12 2z" />
  </svg>
)
export const IconStar = ({ size = 16, ...r }: P) => (
  <svg width={size} height={size} viewBox="0 0 24 24" fill="currentColor" aria-hidden {...r}>
    <path d="M12 2.5l2.9 6 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.2 1.3-6.6L2.5 9.3l6.6-.8z" />
  </svg>
)
export const IconMessenger = ({ size, ...r }: P) => (
  <svg {...base(size, r)}>
    <path d="M12 3C7 3 3 6.7 3 11.3c0 2.6 1.3 4.9 3.3 6.4V21l3-1.7c.9.3 1.8.4 2.7.4 5 0 9-3.7 9-8.4S17 3 12 3z" />
    <path d="M7.5 13.5l3-3 2.5 2 3.5-3" />
  </svg>
)

/** সেকশন হেডিংয়ের পাশের সোনালি পাতা */
export const Sprig = ({ flip }: { flip?: boolean }) => (
  <svg width="34" height="24" viewBox="0 0 34 24" aria-hidden style={flip ? { transform: 'scaleX(-1)' } : undefined}>
    <path d="M32 20 C 22 18, 12 12, 4 3" stroke="#C99A4E" strokeWidth="1.5" fill="none" />
    <ellipse cx="12" cy="9" rx="3" ry="7" fill="#D6AE6A" transform="rotate(-55 12 9)" />
    <ellipse cx="20" cy="15" rx="3" ry="7" fill="#C99A4E" transform="rotate(-60 20 15)" />
    <ellipse cx="16" cy="6" rx="2.5" ry="6" fill="#D6AE6A" transform="rotate(10 16 6)" />
  </svg>
)
