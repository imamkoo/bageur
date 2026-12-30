import { Link, useLocation } from 'react-router-dom'
import { useMobileKeyboardOpen } from '../hooks/useMobileKeyboardOpen'
import { MITRA_TABS, mitraActiveTab } from '../lib/mitraShell.mjs'

export function MitraBottomNav() {
  const { pathname } = useLocation()
  const isKeyboardOpen = useMobileKeyboardOpen()
  const activeTab = mitraActiveTab(pathname)

  return (
    <nav
      hidden={isKeyboardOpen}
      aria-label="Navigasi Mitra"
      className="mobile-mitra-navigation fixed inset-x-0 bottom-0 z-[60] border-t border-white/10 bg-ink/95 px-3 pt-2 text-white shadow-[0_-8px_30px_rgba(0,0,0,0.32)] backdrop-blur-xl"
    >
      <div className="mx-auto grid max-w-lg grid-cols-5 gap-2 pb-[calc(var(--app-safe-bottom)+0.5rem)]">
        {MITRA_TABS.map((tab) => {
          const isActive = activeTab === tab.to

          return (
            <Link
              key={tab.to}
              to={tab.to}
              aria-label={tab.label}
              aria-current={isActive ? 'page' : undefined}
              className={`flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-xl text-xs font-bold transition focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-gold/40 ${
                isActive ? 'text-gold' : 'text-white/65 hover:bg-white/10 hover:text-white'
              }`}
            >
              {tab.to === '/mitra' ? <HomeIcon /> : null}
              {tab.to === '/mitra/daftar' ? <ListIcon /> : null}
              {tab.to === '/mitra/peserta' ? <UsersIcon /> : null}
              {tab.to === '/mitra/checkout' ? <CartIcon /> : null}
              {tab.to === '/mitra/akun' ? <UserIcon /> : null}
              <span>{tab.label}</span>
            </Link>
          )
        })}
      </div>
    </nav>
  )
}

function HomeIcon() {
  return <svg aria-hidden="true" className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d="m3 10 9-7 9 7" /><path d="M5 9v11h14V9M9 20v-6h6v6" /></svg>
}

function ListIcon() {
  return <svg aria-hidden="true" className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d="M8 6h13M8 12h13M8 18h13" /><circle cx="3.5" cy="6" r="1" fill="currentColor" /><circle cx="3.5" cy="12" r="1" fill="currentColor" /><circle cx="3.5" cy="18" r="1" fill="currentColor" /></svg>
}

function UsersIcon() {
  return <svg aria-hidden="true" className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><circle cx="9" cy="8" r="3.5" /><path d="M2.5 20a6.5 6.5 0 0 1 13 0" /><path d="M16 4.8a3.5 3.5 0 0 1 0 6.4" /><path d="M17.5 13.7a6.5 6.5 0 0 1 4 5.8" /></svg>
}

function CartIcon() {
  return <svg aria-hidden="true" className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><circle cx="9" cy="20" r="1.5" /><circle cx="18" cy="20" r="1.5" /><path d="M2 3h3l2.6 12.2a1.5 1.5 0 0 0 1.5 1.2h8.6a1.5 1.5 0 0 0 1.5-1.2L21 7H6" /></svg>
}

function UserIcon() {
  return <svg aria-hidden="true" className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="8" r="4" /><path d="M4 21a8 8 0 0 1 16 0" /></svg>
}
