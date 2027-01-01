import { Capacitor, registerPlugin } from '@capacitor/core'
import { useEffect, useState } from 'react'
import { isDirectInstall } from '../lib/app-update.mjs'

type AppInstallSourcePlugin = {
  getInstaller(): Promise<{ installer: string }>
  getUpdateInfo(): Promise<{ updateAvailable: boolean }>
  startInAppUpdate(): Promise<{ started: boolean }>
}

const AppInstallSource = registerPlugin<AppInstallSourcePlugin>('AppInstallSource')

export function AppUpdatePrompt() {
  const [playUpdateAvailable, setPlayUpdateAvailable] = useState(false)
  const [updating, setUpdating] = useState(false)
  const [dismissed, setDismissed] = useState(false)

  const isAndroid = Capacitor.getPlatform() === 'android'

  useEffect(() => {
    if (!isAndroid) return

    let active = true

    async function checkForUpdate() {
      try {
        const { installer } = await AppInstallSource.getInstaller()
        if (!active || isDirectInstall(installer)) return

        // Hanya instalasi dari Play Store yang memakai alur update Play.
        // Instalasi sideload/APK langsung tidak menampilkan unduhan APK.
        const { updateAvailable } = await AppInstallSource.getUpdateInfo()
        if (!active) return
        setPlayUpdateAvailable(updateAvailable)
      } catch {
        // Notifikasi update bersifat opsional; jangan ganggu pengguna saat gagal.
      }
    }

    void checkForUpdate()

    return () => {
      active = false
    }
  }, [isAndroid])

  if (!isAndroid || !playUpdateAvailable || dismissed) return null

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
          <p className="text-sm font-black text-ink">Pembaruan tersedia di Play Store</p>
          <p className="mt-1 text-xs font-medium leading-5 text-ink/60">
            Perbarui aplikasi melalui Play Store untuk mendapatkan perbaikan terbaru.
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
      <button
        type="button"
        onClick={() => void updateFromPlayStore()}
        disabled={updating}
        className="mt-3 inline-flex min-h-10 items-center justify-center rounded-full bg-brand px-5 text-sm font-black text-white transition hover:bg-brand-dark focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/25 disabled:opacity-60"
      >
        {updating ? 'Memeriksa…' : 'Perbarui sekarang'}
      </button>
    </div>
  )
}
