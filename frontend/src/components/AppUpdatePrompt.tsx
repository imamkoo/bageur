import { App } from '@capacitor/app'
import { Capacitor, registerPlugin } from '@capacitor/core'
import { useEffect, useState } from 'react'
import { getAppVersion, type ApiAppVersion } from '../lib/api'
import { isDirectInstall } from '../lib/app-update.mjs'
import { isNewerVersion } from '../lib/app-version.mjs'

type AppInstallSourcePlugin = {
  getInstaller(): Promise<{ installer: string }>
  getUpdateInfo(): Promise<{ updateAvailable: boolean }>
  startInAppUpdate(): Promise<{ started: boolean }>
}

const AppInstallSource = registerPlugin<AppInstallSourcePlugin>('AppInstallSource')

export function AppUpdatePrompt() {
  const [release, setRelease] = useState<ApiAppVersion | null>(null)
  const [currentVersion, setCurrentVersion] = useState('')
  const [installSource, setInstallSource] = useState<'direct' | 'play' | null>(null)
  const [playUpdateAvailable, setPlayUpdateAvailable] = useState(false)
  const [updating, setUpdating] = useState(false)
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

        const { installer } = await AppInstallSource.getInstaller()
        if (!active) return
        const directInstall = isDirectInstall(installer)
        setInstallSource(directInstall ? 'direct' : 'play')

        const latest = await getAppVersion(controller.signal)
        if (!active || !latest) return
        setRelease(latest)

        if (!directInstall) {
          // Instalasi dari Play Store: Play In-App Update yang menentukan
          // ketersediaan pembaruan; jangan pernah mengunduh APK langsung.
          const { updateAvailable } = await AppInstallSource.getUpdateInfo()
          if (!active) return
          setPlayUpdateAvailable(updateAvailable)
        }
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

  if (!isAndroid || !release || !installSource || dismissed) return null

  const isPlayInstall = installSource === 'play'
  const hasDirectUpdate = isNewerVersion(release.latest_version, currentVersion)

  if (isPlayInstall) {
    if (!playUpdateAvailable) return null
  } else if (!hasDirectUpdate) {
    return null
  }

  function dismiss() {
    // Hanya menunda sesi ini: banner muncul lagi saat aplikasi dibuka ulang.
    setDismissed(true)
  }

  async function updateFromPlayStore() {
    if (updating) return
    setUpdating(true)
    try {
      await AppInstallSource.startInAppUpdate()
    } catch {
      // Bila pengguna membatalkan atau Play Store gagal, tutup banner sesi ini.
      setDismissed(true)
    } finally {
      setUpdating(false)
    }
  }

  return (
    <div
      role="status"
      aria-live="polite"
      className="fixed inset-x-3 top-[calc(var(--app-safe-top)+0.75rem)] z-[80] rounded-2xl border border-black/10 bg-white p-4 shadow-[0_18px_50px_rgba(0,0,0,0.22)]"
    >
      <div className="flex items-start justify-between gap-3">
        <div>
          <p className="text-sm font-black text-ink">
            {isPlayInstall && !hasDirectUpdate
              ? 'Pembaruan tersedia di Play Store'
              : `Versi ${release.latest_version} tersedia`}
          </p>
          <p className="mt-1 text-xs font-medium leading-5 text-ink/60">
            {isPlayInstall
              ? 'Perbarui aplikasi melalui Play Store untuk mendapatkan perbaikan terbaru.'
              : (release.notes ?? 'Perbarui aplikasi untuk mendapatkan perbaikan terbaru.')}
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
      {isPlayInstall ? (
        <button
          type="button"
          onClick={() => void updateFromPlayStore()}
          disabled={updating}
          className="mt-3 inline-flex min-h-10 items-center justify-center rounded-full bg-brand px-5 text-sm font-black text-white transition hover:bg-brand-dark focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/25 disabled:opacity-60"
        >
          {updating ? 'Memeriksa…' : 'Perbarui sekarang'}
        </button>
      ) : (
        <a
          href={release.apk_url}
          target="_blank"
          rel="noreferrer noopener"
          className="mt-3 inline-flex min-h-10 items-center justify-center rounded-full bg-brand px-5 text-sm font-black text-white transition hover:bg-brand-dark focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/25"
        >
          Unduh APK
        </a>
      )}
    </div>
  )
}
