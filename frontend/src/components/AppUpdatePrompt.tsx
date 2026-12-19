import { App } from '@capacitor/app'
import { Capacitor } from '@capacitor/core'
import { useEffect, useState } from 'react'
import { getAppVersion, type ApiAppVersion } from '../lib/api'
import { isNewerVersion } from '../lib/app-version.mjs'

const DISMISS_KEY = 'gemma449:apk-update-dismissed'

export function AppUpdatePrompt() {
  const [release, setRelease] = useState<ApiAppVersion | null>(null)
  const [currentVersion, setCurrentVersion] = useState('')
  const [dismissed, setDismissed] = useState(false)

  const isAndroid = Capacitor.getPlatform() === 'android'

  useEffect(() => {
    if (!isAndroid) return

    let active = true
    const controller = new AbortController()

    async function checkForUpdate() {
      try {
        const info = await App.getInfo()
        if (!active) return
        setCurrentVersion(info.version)

        const latest = await getAppVersion(controller.signal)
        if (!active || !latest) return

        setRelease(latest)
        setDismissed(localStorage.getItem(DISMISS_KEY) === latest.latest_version)
      } catch {
        // Notifikasi update bersifat opsional; jangan ganggu pengguna saat gagal.
      }
    }

    void checkForUpdate()

    return () => {
      active = false
      controller.abort()
    }
  }, [isAndroid])

  if (!isAndroid || !release || dismissed) return null
  if (!isNewerVersion(release.latest_version, currentVersion)) return null

  function dismiss() {
    if (!release) return
    localStorage.setItem(DISMISS_KEY, release.latest_version)
    setDismissed(true)
  }

  return (
    <div
      role="status"
      aria-live="polite"
      className="fixed inset-x-3 top-[calc(var(--app-safe-top)+0.75rem)] z-[80] rounded-2xl border border-black/10 bg-white p-4 shadow-[0_18px_50px_rgba(0,0,0,0.22)]"
    >
      <div className="flex items-start justify-between gap-3">
        <div>
          <p className="text-sm font-black text-ink">Versi {release.latest_version} tersedia</p>
          <p className="mt-1 text-xs font-medium leading-5 text-ink/60">
            {release.notes ?? 'Perbarui aplikasi untuk mendapatkan perbaikan terbaru.'}
          </p>
        </div>
        <button
          type="button"
          onClick={dismiss}
          aria-label="Tutup notifikasi update"
          className="rounded-full px-2 py-1 text-xs font-bold text-ink/50 transition hover:bg-black/5 hover:text-ink focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/25"
        >
          Nanti
        </button>
      </div>
      <a
        href={release.apk_url}
        target="_blank"
        rel="noreferrer noopener"
        className="mt-3 inline-flex min-h-10 items-center justify-center rounded-full bg-brand px-5 text-sm font-black text-white transition hover:bg-brand-dark focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/25"
      >
        Unduh APK
      </a>
    </div>
  )
}
