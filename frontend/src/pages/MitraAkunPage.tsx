import { MitraLoginForm } from '../components/MitraLoginForm'
import { useMitraSession } from '../hooks/MitraSessionContext'
import { saveAudience } from '../lib/mitraSession.mjs'

export function MitraAkunPage() {
  const { identity, isRestoringSession, logout } = useMitraSession()

  if (isRestoringSession) {
    return (
      <div className="mt-4 rounded-3xl border border-black/[0.06] bg-white p-10 text-center shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
        <p className="text-sm font-bold text-ink/60">Memeriksa sesi Mitra...</p>
      </div>
    )
  }

  if (!identity) {
    return <MitraLoginForm />
  }

  function switchToPeserta() {
    saveAudience('peserta')
    window.location.assign('/')
  }

  async function handleLogout() {
    await logout()
    // Muat ulang ke root agar layar pilih peran muncul lagi (peran sudah dihapus).
    window.location.assign('/')
  }

  return (
    <div className="space-y-6">
      <section className="rounded-3xl border border-black/[0.06] bg-white p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
        <p className="text-xs font-black uppercase tracking-[0.14em] text-ink/50">Akun Mitra</p>
        <p className="mt-1 text-lg font-black">{identity.name ?? 'Mitra'}</p>
        <p className="text-sm font-semibold text-ink/60">{identity.phone_number}</p>

        <div className="mt-5 grid gap-3">
          <button
            type="button"
            onClick={switchToPeserta}
            className="w-full rounded-full border border-black/10 px-4 py-3 text-sm font-black text-ink/80 transition hover:bg-black/[0.04]"
          >
            Mode peserta
          </button>
          <button
            type="button"
            onClick={() => void handleLogout()}
            className="w-full rounded-full border border-[#b91c1c]/25 px-4 py-3 text-sm font-black text-[#b91c1c] transition hover:bg-[#fef2f2]"
          >
            Keluar
          </button>
        </div>
        <p className="mt-4 text-[11px] font-semibold leading-4 text-ink/50">
          Mode peserta tetap menyimpan sesi Mitra Anda. Keluar mencabut sesi di perangkat ini.
        </p>
      </section>
    </div>
  )
}
