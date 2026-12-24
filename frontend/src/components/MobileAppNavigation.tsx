import { useEffect, useRef, useState } from 'react'
import type { FormEvent, MouseEvent } from 'react'
import { Capacitor } from '@capacitor/core'
import { Link, useNavigate } from 'react-router-dom'

export function MobileAppNavigation() {
  const [isLookupOpen, setIsLookupOpen] = useState(false)
  const [code, setCode] = useState('')
  const inputRef = useRef<HTMLInputElement>(null)
  const triggerRef = useRef<HTMLButtonElement>(null)
  const dialogRef = useRef<HTMLElement>(null)
  const modalHistoryRef = useRef(false)
  const pendingNavigationRef = useRef<string | null>(null)
  const navigate = useNavigate()

  useEffect(() => {
    if (!isLookupOpen) return

    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'

    inputRef.current?.focus()

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault()
        closeLookup()
        return
      }

      if (event.key !== 'Tab' || !dialogRef.current) return

      const focusableElements = dialogRef.current.querySelectorAll<HTMLElement>(
        'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])',
      )
      if (focusableElements.length === 0) return

      const first = focusableElements[0]
      const last = focusableElements[focusableElements.length - 1]

      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
      }
    }

    const handlePopState = () => {
      modalHistoryRef.current = false
      closeLookup(false)
      if (pendingNavigationRef.current) {
        const destination = pendingNavigationRef.current
        pendingNavigationRef.current = null
        navigate(destination, { replace: true })
      }
    }

    modalHistoryRef.current = true
    window.history.pushState({ modal: 'code-lookup' }, '')
    window.addEventListener('popstate', handlePopState)
    window.addEventListener('keydown', handleKeyDown)

    return () => {
      document.body.style.overflow = previousOverflow
      window.removeEventListener('keydown', handleKeyDown)
      window.removeEventListener('popstate', handlePopState)

      if (modalHistoryRef.current) {
        modalHistoryRef.current = false
        window.history.back()
      }

      if (pendingNavigationRef.current) {
        const destination = pendingNavigationRef.current
        pendingNavigationRef.current = null
        navigate(destination, { replace: true })
      }
    }
  }, [isLookupOpen, navigate])

  if (!Capacitor.isNativePlatform()) return null

  function closeLookup(popHistory = true) {
    if (popHistory && modalHistoryRef.current) {
      window.history.back()
      return
    }

    setIsLookupOpen(false)
    setCode('')
    triggerRef.current?.focus()
  }

  function handleBackdropClick(event: MouseEvent<HTMLDivElement>) {
    if (event.target === event.currentTarget) {
      closeLookup()
    }
  }

  function submitLookup(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const value = code.trim()
    if (!value) return
    pendingNavigationRef.current = `/booking/details?code=${encodeURIComponent(value)}`
    closeLookup()
  }

  return (
    <>
      <nav
        aria-label="Navigasi aplikasi"
        className="mobile-app-navigation fixed inset-x-0 bottom-0 z-[60] border-t border-white/15 bg-primary-strong/95 px-3 pt-2 text-white shadow-[0_-8px_30px_rgba(0,0,0,0.24)] backdrop-blur-xl lg:hidden"
      >
        <div className="mx-auto grid max-w-lg grid-cols-4 gap-2 pb-[calc(var(--app-safe-bottom)+0.5rem)]">
          <Link
            to="/"
            aria-label="Beranda"
            className="flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-xl text-xs font-bold text-white/85 transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30"
          >
            <HomeIcon />
            <span>Beranda</span>
          </Link>
          <Link
            to="/mitra"
            aria-label="Mitra"
            className="flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-xl text-xs font-bold text-white/85 transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30"
          >
            <MitraIcon />
            <span>Mitra</span>
          </Link>
          <button
            ref={triggerRef}
            type="button"
            aria-haspopup="dialog"
            aria-expanded={isLookupOpen}
            onClick={() => setIsLookupOpen(true)}
            className="flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-xl text-xs font-bold text-white/85 transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30"
          >
            <SearchIcon />
            <span>Cek Kode</span>
          </button>
          <Link
            to="/support"
            aria-label="Bantuan dan pengaduan"
            className="flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-xl text-xs font-bold text-white/85 transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30"
          >
            <HelpIcon />
            <span>Bantuan</span>
          </Link>
        </div>
      </nav>

      {isLookupOpen ? (
        <div
          className="fixed inset-0 z-[80] flex items-end justify-center bg-black/60 p-4 pb-[calc(var(--app-safe-bottom)+1rem)] pt-[calc(var(--app-safe-top)+1rem)] sm:items-center"
          onClick={handleBackdropClick}
        >
          <section
            ref={dialogRef}
            aria-labelledby="mobile-code-lookup-title"
            aria-modal="true"
            className="w-full max-w-md rounded-3xl bg-white p-6 text-ink shadow-2xl sm:p-8"
            role="dialog"
          >
            <div className="flex items-start justify-between gap-4">
              <div>
                <p className="text-xs font-black uppercase tracking-[0.16em] text-brand">Lacak pendaftaran</p>
                <h2 id="mobile-code-lookup-title" className="mt-2 text-2xl font-black tracking-tight text-ink">
                  Cek Kode
                </h2>
              </div>
              <button
                type="button"
                aria-label="Tutup pencarian kode"
                onClick={() => closeLookup()}
                className="rounded-full p-2 text-ink/60 hover:bg-black/5 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/25"
              >
                <CloseIcon />
              </button>
            </div>
            <p className="mt-3 text-sm leading-6 text-ink/65">
              Masukkan kode pendaftaran atau nomor WhatsApp yang digunakan saat mendaftar.
            </p>
            <form className="mt-5 grid gap-3" onSubmit={submitLookup}>
              <label className="sr-only" htmlFor="mobile-code-lookup">Kode pendaftaran atau nomor WhatsApp</label>
              <input
                ref={inputRef}
                id="mobile-code-lookup"
                autoComplete="off"
                value={code}
                onChange={(event) => setCode(event.target.value)}
                placeholder="Kode pendaftaran / nomor WhatsApp"
                className="min-h-12 rounded-xl border border-ink/15 px-4 text-base text-ink outline-none placeholder:text-ink/40 focus:border-brand focus:ring-4 focus:ring-brand/15"
              />
              <button
                type="submit"
                disabled={!code.trim()}
                className="min-h-12 rounded-xl bg-brand px-4 font-bold text-white transition hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/25"
              >
                Cari pendaftaran
              </button>
            </form>
          </section>
        </div>
      ) : null}
    </>
  )
}

function HomeIcon() {
  return <svg aria-hidden="true" className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d="m3 10 9-7 9 7"/><path d="M5 9v11h14V9M9 20v-6h6v6"/></svg>
}

function MitraIcon() {
  return <svg aria-hidden="true" className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
}

function SearchIcon() {
  return <svg aria-hidden="true" className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
}

function HelpIcon() {
  return <svg aria-hidden="true" className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="12" r="9"/><path d="M9.7 9a2.4 2.4 0 1 1 4.4 1.3c-.8 1.1-2.1 1.4-2.1 3"/><path d="M12 17h.01"/></svg>
}

function CloseIcon() {
  return <svg aria-hidden="true" className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
}
