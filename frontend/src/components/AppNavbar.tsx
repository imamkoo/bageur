import { Capacitor } from '@capacitor/core'
import { useMotionValueEvent, useScroll } from 'framer-motion'
import { useState } from 'react'
import { Link, NavLink, useLocation } from 'react-router-dom'
import { icons } from '../assets/projectAssets'
import { useMobileKeyboardOpen } from '../hooks/useMobileKeyboardOpen'
import { AccountModeSwitch } from './AccountModeSwitch'
import { SealEmblem } from './SealEmblem'

// Akun Peserta (/akun) dan Akun Mitra (/mitra) dipilih lewat AccountModeSwitch,
// bukan dua tautan terpisah, agar mode aktif selalu terlihat di semua perangkat.
const navLinks = [
  { to: '/', label: 'Beranda', end: true },
  { to: '/districts', label: 'Kecamatan' },
  { to: '/communities', label: 'Komunitas' },
  { to: '/booking', label: 'Daftar' },
] as const

const navLinkBaseClass =
  'rounded-full px-4 py-2.5 text-sm font-bold transition duration-300 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/20'

const actionButtonClass =
  'rounded-full px-4 py-2.5 text-sm font-bold transition duration-300 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/20'

export function AppNavbar() {
  const { scrollY } = useScroll()
  const [scrolled, setScrolled] = useState(false)
  const [isMenuOpen, setIsMenuOpen] = useState(false)
  const location = useLocation()
  const isKeyboardOpen = useMobileKeyboardOpen()
  const isNative = Capacitor.isNativePlatform()
  const isMobileNavPage =
    location.pathname === '/' ||
    location.pathname === '/districts' ||
    location.pathname.startsWith('/districts/')
  // Halaman akun sudah punya pemilih mode sendiri di banner; jangan tampilkan dua kali.
  const hasPageModeSwitch =
    location.pathname === '/akun' ||
    location.pathname === '/mitra' ||
    location.pathname.startsWith('/mitra/')

  useMotionValueEvent(scrollY, 'change', (latest) => {
    setScrolled(latest > 18)
  })

  return (
    <nav
      hidden={isKeyboardOpen}
      className={`sticky top-[var(--app-safe-top)] z-50 border-b border-white/10 backdrop-blur-2xl transition-[background-color,box-shadow,padding] duration-500 ${
        isNative && isMobileNavPage ? 'hidden lg:block ' : ''
      }${
        scrolled
          ? 'bg-primary-strong shadow-[0_18px_50px_-26px_rgba(0,0,0,0.55)]'
          : 'bg-primary-strong shadow-[0_10px_40px_-30px_rgba(0,0,0,0.45)]'
      }`}
    >
      <div
        className={`mx-auto flex w-full max-w-[1200px] items-center justify-between gap-4 px-5 transition-[padding] duration-500 ${
          scrolled ? 'py-2.5' : 'py-3.5'
        }`}
      >
        <Link
          to="/"
          aria-label="BAGEUR — Beranda"
          onClick={() => setIsMenuOpen(false)}
          className="group flex items-center gap-3 rounded-full focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/20"
        >
          <SealEmblem
            size={40}
            eager
            className="transition-transform duration-500 group-hover:-rotate-3 group-hover:scale-[1.04]"
          />
          <span className="flex flex-col">
            <span className="text-[15px] font-black leading-none tracking-[-0.03em] text-white sm:text-base">
              BAGEUR
            </span>
            <span className="mt-1 hidden text-[8px] font-black uppercase leading-none tracking-[0.2em] text-white/75 sm:block">
              Gerakan Menulis Al-Qur'an · Bandung
            </span>
          </span>
        </Link>

        <div className="hidden items-center gap-2 lg:flex">
          <div className="flex items-center gap-1 rounded-full border border-white/15 bg-white/10 p-1 shadow-[0_12px_30px_-24px_rgba(0,0,0,0.55)] backdrop-blur-xl">
            {navLinks.map((link) => (
              <NavLink
                key={link.to}
                to={link.to}
                end={'end' in link ? link.end : false}
                className={({ isActive }) =>
                  `${navLinkBaseClass} ${
                    isActive
                      ? 'bg-brand !text-white shadow-[0_14px_32px_-16px_rgba(194,65,12,0.8)] hover:!text-white'
                      : 'text-white/75 hover:bg-white/10 hover:text-white'
                  }`
                }
              >
                {link.label}
              </NavLink>
            ))}
          </div>
          <AccountModeSwitch />
        </div>

        <div className="flex items-center gap-2">
          <Link
            to="/booking/details"
            className={`${actionButtonClass} border border-white/25 bg-white/10 text-white/85 shadow-[0_10px_24px_-22px_rgba(0,0,0,0.5)] backdrop-blur-xl hover:border-gold/60 hover:text-gold`}
          >
            Cek Kode
          </Link>
          <Link
            to="/support"
            className={`${actionButtonClass} shine-sweep hidden items-center gap-2 bg-brand text-white shadow-[0_16px_36px_-18px_rgba(194,65,12,0.9)] hover:bg-brand-dark sm:flex`}
          >
            <img src={icons.call} className="h-4 w-4 brightness-0 invert" alt="" />
            <span className="relative z-10 text-white">Bantuan</span>
          </Link>
          <button
            type="button"
            aria-controls="mobile-nav-menu"
            aria-expanded={isMenuOpen}
            aria-label={isMenuOpen ? 'Tutup menu' : 'Buka menu'}
            onClick={() => setIsMenuOpen((open) => !open)}
            className="inline-flex h-10 w-10 items-center justify-center rounded-full border border-white/20 bg-white/10 text-white transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30 lg:hidden"
          >
            {isMenuOpen ? (
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.2} strokeLinecap="round" className="h-5 w-5">
                <path d="M6 6l12 12M18 6L6 18" />
              </svg>
            ) : (
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.2} strokeLinecap="round" className="h-5 w-5">
                <path d="M4 7h16M4 12h16M4 17h16" />
              </svg>
            )}
          </button>
        </div>
      </div>

      {isMenuOpen ? (
        <div
          id="mobile-nav-menu"
          className="absolute inset-x-0 top-full border-t border-white/10 bg-primary-strong/95 px-5 pb-5 pt-3 shadow-[0_24px_60px_-30px_rgba(0,0,0,0.6)] backdrop-blur-2xl lg:hidden"
        >
          <div className="mx-auto grid max-w-[1200px] gap-1">
            {navLinks.map((link) => (
              <NavLink
                key={link.to}
                to={link.to}
                end={'end' in link ? link.end : false}
                onClick={() => setIsMenuOpen(false)}
                className={({ isActive }) =>
                  `rounded-xl px-4 py-3 text-sm font-bold transition ${
                    isActive ? 'bg-brand text-white' : 'text-white/80 hover:bg-white/10 hover:text-white'
                  }`
                }
              >
                {link.label}
              </NavLink>
            ))}
            {!hasPageModeSwitch && (
              <div className="px-1 py-2">
                <p className="mb-1.5 px-3 text-[10px] font-black uppercase tracking-[0.16em] text-white/45">
                  Mode akun
                </p>
                <AccountModeSwitch variant="dark" className="w-full justify-center" />
              </div>
            )}
            <Link
              to="/booking/details"
              onClick={() => setIsMenuOpen(false)}
              className="rounded-xl px-4 py-3 text-sm font-bold text-white/80 transition hover:bg-white/10 hover:text-white"
            >
              Cek Kode
            </Link>
            <Link
              to="/support"
              onClick={() => setIsMenuOpen(false)}
              className="rounded-xl px-4 py-3 text-sm font-bold text-white/80 transition hover:bg-white/10 hover:text-white"
            >
              Bantuan
            </Link>
          </div>
        </div>
      ) : null}
    </nav>
  )
}
