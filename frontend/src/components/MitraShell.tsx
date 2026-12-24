import { Capacitor } from '@capacitor/core'
import { useEffect, useState } from 'react'
import { Outlet } from 'react-router-dom'
import { useMitraSession } from '../hooks/MitraSessionContext'
import { MitraSessionProvider } from '../hooks/MitraSessionProvider'
import { AppNavbar } from './AppNavbar'
import { MitraBottomNav } from './MitraBottomNav'

const COMPACT_QUERY = '(max-width: 1023px)'

function isStandalonePwa() {
  return (
    window.matchMedia('(display-mode: standalone)').matches ||
    (window.navigator as Navigator & { standalone?: boolean }).standalone === true
  )
}

function useIsCompact() {
  const [isCompact, setIsCompact] = useState(() => window.matchMedia(COMPACT_QUERY).matches)

  useEffect(() => {
    const media = window.matchMedia(COMPACT_QUERY)
    const update = () => setIsCompact(media.matches)
    media.addEventListener('change', update)
    return () => media.removeEventListener('change', update)
  }, [])

  return isCompact
}

export function MitraShell() {
  return (
    <MitraSessionProvider>
      <MitraShellLayout />
    </MitraSessionProvider>
  )
}

function MitraShellLayout() {
  const isCompact = useIsCompact()
  const isApp = Capacitor.isNativePlatform() || isStandalonePwa()
  const { identity } = useMitraSession()

  if (!(isApp && isCompact)) {
    return (
      <div className="min-h-dvh bg-cream text-ink">
        <AppNavbar />
        <main className="mx-auto w-full max-w-[820px] px-5 pb-28 pt-10 sm:pt-14 lg:pb-20">
          <Outlet />
        </main>
      </div>
    )
  }

  return (
    <div className="min-h-dvh bg-ink/[0.04] text-ink">
      <header className="sticky top-0 z-50 bg-ink pt-[var(--app-safe-top)] text-white shadow-[0_10px_30px_-18px_rgba(0,0,0,0.65)]">
        <div className="mx-auto flex w-full max-w-[820px] items-center justify-between gap-3 px-5 py-3.5">
          <div>
            <p className="text-base font-black leading-none tracking-[-0.03em]">Mitra</p>
            <span className="mt-1.5 inline-block rounded-full bg-gold/20 px-2.5 py-0.5 text-[9px] font-black uppercase tracking-[0.16em] text-gold">
              Mode Mitra
            </span>
          </div>
          {identity ? (
            <p className="max-w-[55%] truncate text-xs font-bold text-white/75">{identity.name ?? 'Mitra'}</p>
          ) : null}
        </div>
      </header>
      <main className="mx-auto w-full max-w-[820px] px-5 pb-28 pt-6">
        <Outlet />
      </main>
      <MitraBottomNav />
    </div>
  )
}
