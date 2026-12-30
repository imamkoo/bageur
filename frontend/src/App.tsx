import { domAnimation, LazyMotion } from 'framer-motion'
import { Capacitor } from '@capacitor/core'
import { Component, lazy, Suspense, useEffect, useRef, useState, useSyncExternalStore, type ErrorInfo, type ReactNode } from 'react'
import { Navigate, Route, Routes, useLocation, useNavigate } from 'react-router-dom'
import { AppAuthGate, type AuthRole } from './components/AppAuthGate'
import { AppUpdatePrompt } from './components/AppUpdatePrompt'
import { PwaUpdatePrompt } from './components/PwaUpdatePrompt'
import { ScrollProgress } from './components/motion/ScrollProgress'
import { HomePage } from './pages/HomePage'
import { getAuthMe, refreshAuthToken, type WhatsAppLoginResult } from './lib/api'
import {
  clearGuestEntry,
  GUEST_ENTRY_CHANGE_EVENT,
  readGuestEntry,
  saveGuestEntry,
  shouldShowAuthGate,
} from './lib/appAuthGate.mjs'
import {
  finishMitraSession,
  readAudience,
  readMitraToken,
  SESSION_CHANGE_EVENT,
  saveAudience,
  saveAuthUser,
  saveMitraToken,
} from './lib/mitraSession.mjs'
import { shouldResumeMitra } from './lib/mitraShell.mjs'

const TermsPage = lazy(() =>
  import('./pages/LegalPages').then((module) => ({ default: module.TermsPage })),
)
const PrivacyPage = lazy(() =>
  import('./pages/LegalPages').then((module) => ({ default: module.PrivacyPage })),
)
const SupportPage = lazy(() =>
  import('./pages/SupportPage').then((module) => ({ default: module.SupportPage })),
)
const MitraShell = lazy(() =>
  import('./components/MitraShell').then((module) => ({ default: module.MitraShell })),
)
const MitraPage = lazy(() =>
  import('./pages/MitraPage').then((module) => ({ default: module.MitraPage })),
)
const MitraDaftarPage = lazy(() =>
  import('./pages/MitraDaftarPage').then((module) => ({ default: module.MitraDaftarPage })),
)
const MitraAkunPage = lazy(() =>
  import('./pages/MitraAkunPage').then((module) => ({ default: module.MitraAkunPage })),
)
const MitraParticipantsPage = lazy(() =>
  import('./pages/MitraParticipantsPage').then((module) => ({ default: module.MitraParticipantsPage })),
)
const MitraCheckoutPage = lazy(() =>
  import('./pages/MitraCheckoutPage').then((module) => ({ default: module.MitraCheckoutPage })),
)
const MitraOrderPage = lazy(() =>
  import('./pages/MitraOrderPage').then((module) => ({ default: module.MitraOrderPage })),
)
const ParticipantAccountPage = lazy(() =>
  import('./pages/ParticipantAccountPage').then((module) => ({ default: module.ParticipantAccountPage })),
)

const BookingPage = lazy(() =>
  import('./pages/BookingPage').then((module) => ({ default: module.BookingPage })),
)
const CommunitiesPage = lazy(() =>
  import('./pages/CommunitiesPage').then((module) => ({ default: module.CommunitiesPage })),
)
const BookingFinishedPage = lazy(() =>
  import('./pages/BookingFinishedPage').then((module) => ({ default: module.BookingFinishedPage })),
)
const BookingDetailsPage = lazy(() =>
  import('./pages/BookingDetailsPage').then((module) => ({ default: module.BookingDetailsPage })),
)
const DistrictDetailsPage = lazy(() =>
  import('./pages/DistrictDetailsPage').then((module) => ({ default: module.DistrictDetailsPage })),
)
const BatchFullPage = lazy(() =>
  import('./pages/BatchFullPage').then((module) => ({ default: module.BatchFullPage })),
)
const BatchClosedPage = lazy(() =>
  import('./pages/BatchClosedPage').then((module) => ({ default: module.BatchClosedPage })),
)
const BatchDetailsPage = lazy(() =>
  import('./pages/BatchDetailsPage').then((module) => ({ default: module.BatchDetailsPage })),
)

function PageFallback() {
  return (
    <div className="flex min-h-dvh items-center justify-center bg-cream" role="status" aria-live="polite">
      <span className="h-8 w-8 rounded-full border-2 border-primary/20 border-t-brand motion-safe:animate-spin" />
      <span className="sr-only">Memuat halaman</span>
    </div>
  )
}

type AppErrorBoundaryState = {
  hasError: boolean
}

class AppErrorBoundary extends Component<{ children: ReactNode }, AppErrorBoundaryState> {
  state: AppErrorBoundaryState = { hasError: false }

  static getDerivedStateFromError(): AppErrorBoundaryState {
    return { hasError: true }
  }

  componentDidCatch(error: Error, info: ErrorInfo) {
    console.error('Route render failed', error, info.componentStack)
  }

  render() {
    if (!this.state.hasError) {
      return this.props.children
    }

    return (
      <main className="flex min-h-dvh items-center justify-center bg-cream px-6 text-center">
        <div className="max-w-sm">
          <p className="text-sm font-black uppercase tracking-[0.18em] text-brand">Terjadi kendala</p>
          <h1 className="mt-3 text-3xl font-black tracking-[-0.04em] text-ink">Halaman gagal dimuat.</h1>
          <p className="mt-3 text-sm font-medium leading-6 text-ink/70">
            Periksa koneksi Anda, lalu muat ulang halaman ini.
          </p>
          <button
            type="button"
            onClick={() => window.location.reload()}
            className="mt-6 rounded-full bg-brand px-6 py-3 text-sm font-black text-white transition hover:bg-brand-dark focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30"
          >
            Muat ulang
          </button>
        </div>
      </main>
    )
  }
}

function subscribeSessionChange(callback: () => void) {
  window.addEventListener(SESSION_CHANGE_EVENT, callback)

  return () => window.removeEventListener(SESSION_CHANGE_EVENT, callback)
}

function getSessionSnapshot() {
  return readMitraToken() !== null
}

function subscribeGuestEntryChange(callback: () => void) {
  window.addEventListener(GUEST_ENTRY_CHANGE_EVENT, callback)

  return () => window.removeEventListener(GUEST_ENTRY_CHANGE_EVENT, callback)
}

function getGuestEntrySnapshot() {
  return readGuestEntry()
}

function App() {
  const location = useLocation()
  const navigate = useNavigate()
  const hasSession = useSyncExternalStore(subscribeSessionChange, getSessionSnapshot, () => false)
  const guestEntry = useSyncExternalStore(subscribeGuestEntryChange, getGuestEntrySnapshot, () => false)
  const [audience, setAudience] = useState(() => readAudience())
  const resumedRef = useRef(false)
  const isStandalone =
    window.matchMedia?.('(display-mode: standalone)').matches ||
    ('standalone' in navigator && Boolean(navigator.standalone))
  const isApp = Capacitor.isNativePlatform() || isStandalone
  const showAuthGate = shouldShowAuthGate({
    pathname: location.pathname,
    search: location.search,
    hasSession,
    guestEntry,
  })

  // Token tersimpan diverifikasi ke server; token kedaluwarsa mengakhiri sesi.
  useEffect(() => {
    if (!hasSession) return

    let active = true

    getAuthMe()
      .then((me) => {
        if (!active) return

        saveAuthUser(me)

        // Sesi geser: token lama diperpanjang sekali setelah ambang tertentu,
        // lalu token baru disimpan agar tidak diminta OTP berulang.
        if (!me.should_refresh) return

        return refreshAuthToken()
          .then((result) => {
            if (active) saveMitraToken(result.token)
          })
          .catch(() => {
            // Gagal refresh bukan logout paksa; 401 berikutnya mengakhiri sesi normal.
          })
      })
      .catch((error: unknown) => {
        if (!active) return

        const status =
          error && typeof error === 'object' && 'status' in error
            ? (error as { status?: number }).status
            : null

        if (status === 401) {
          finishMitraSession()
        }
      })

    return () => {
      active = false
    }
  }, [hasSession])

  useEffect(() => {
    if (resumedRef.current) return
    resumedRef.current = true

    if (
      hasSession &&
      shouldResumeMitra({ audience, isApp, pathname: location.pathname, search: location.search })
    ) {
      navigate('/mitra', { replace: true })
    }
  }, [audience, hasSession, isApp, location.pathname, location.search, navigate])

  useEffect(() => {
    if (Capacitor.isNativePlatform()) {
      void import('@capacitor/splash-screen')
        .then(({ SplashScreen }) => SplashScreen.hide({ fadeOutDuration: 250 }))
        .catch(() => {
          // Abaikan bila plugin splash screen belum terdaftar
        })
    }
  }, [])

  function handleAuthenticated(_result: WhatsAppLoginResult, role: AuthRole) {
    clearGuestEntry()
    saveAudience(role)
    setAudience(role)
    navigate(role === 'mitra' ? '/mitra' : '/', { replace: true })
  }

  function handleBypass(role: AuthRole) {
    saveGuestEntry()
    saveAudience(role)
    setAudience(role)
    navigate(role === 'mitra' ? '/mitra' : '/')
  }

  function checkCode() {
    navigate('/booking/details')
  }

  return (
    <LazyMotion features={domAnimation} strict>
      {showAuthGate ? (
        <AppAuthGate
          onCheckCode={checkCode}
          onAuthenticated={handleAuthenticated}
          onBypass={handleBypass}
        />
      ) : (
        <>
          <ScrollProgress />
          <AppErrorBoundary>
            <Suspense fallback={<PageFallback />}>
              <Routes>
                <Route path="/" element={<HomePage />} />
                <Route path="/booking" element={<BookingPage />} />
                <Route path="/booking/finished" element={<BookingFinishedPage />} />
                <Route path="/booking/details" element={<BookingDetailsPage />} />
                <Route path="/communities" element={<CommunitiesPage />} />
                <Route path="/districts" element={<DistrictDetailsPage />} />
                <Route path="/districts/:slug" element={<DistrictDetailsPage />} />
                <Route path="/batches/full" element={<BatchFullPage />} />
                <Route path="/batches/closed" element={<BatchClosedPage />} />
                <Route path="/batches/:slug" element={<BatchDetailsPage />} />
                <Route path="/terms" element={<TermsPage />} />
                <Route path="/privacy" element={<PrivacyPage />} />
                <Route path="/support" element={<SupportPage />} />
                <Route path="/akun" element={<ParticipantAccountPage />} />
                <Route path="/mitra" element={<MitraShell />}>
                  <Route index element={<MitraPage />} />
                  <Route path="daftar" element={<MitraDaftarPage />} />
                  <Route path="peserta" element={<MitraParticipantsPage />} />
                  <Route path="akun" element={<MitraAkunPage />} />
                  <Route path="checkout" element={<MitraCheckoutPage />} />
                  <Route path="pesanan/:kode" element={<MitraOrderPage />} />
                </Route>
                <Route path="*" element={<Navigate to="/" replace />} />
              </Routes>
            </Suspense>
          </AppErrorBoundary>
        </>
      )}
      <PwaUpdatePrompt />
      <AppUpdatePrompt />
    </LazyMotion>
  )
}

export default App
