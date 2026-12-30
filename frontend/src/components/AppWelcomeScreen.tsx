import { m, useReducedMotion } from 'framer-motion'
import { SealEmblem } from './SealEmblem'

type AppWelcomeScreenProps = {
  onEnterHome: () => void
  onEnterMitra: () => void
  onEnterAccount: () => void
  onCheckCode: () => void
}

export function AppWelcomeScreen({
  onEnterHome,
  onEnterMitra,
  onEnterAccount,
  onCheckCode,
}: AppWelcomeScreenProps) {
  const shouldReduceMotion = useReducedMotion()

  return (
    <m.div
      key="app-welcome-screen"
      initial={{ opacity: 0 }}
      animate={{ opacity: 1 }}
      exit={{ opacity: 0, transition: { duration: shouldReduceMotion ? 0 : 0.3, ease: 'easeInOut' } }}
      className="fixed inset-0 z-[110] flex min-h-dvh flex-col items-center justify-center bg-cream px-6 text-center select-none"
      style={{
        paddingTop: 'calc(var(--app-safe-top, 0px) + 2rem)',
        paddingBottom: 'calc(var(--app-safe-bottom, 0px) + 2.5rem)',
      }}
    >
      {/* Segel identik dengan splash screen, tetap di tengah. */}
      <m.div
        initial={{ scale: shouldReduceMotion ? 1 : 0.92, opacity: shouldReduceMotion ? 1 : 0 }}
        animate={{ scale: 1, opacity: 1 }}
        transition={{ duration: shouldReduceMotion ? 0 : 0.5, ease: 'easeInOut' }}
        className="relative flex items-center justify-center mb-6"
      >
        <SealEmblem size={120} eager glow={false} alt="BAGEUR" />
      </m.div>

      {/* Hierarki visual: judul + satu baris keterangan, tanpa ilustrasi berlebihan. */}
      <m.div
        initial={{ y: shouldReduceMotion ? 0 : 16, opacity: shouldReduceMotion ? 1 : 0 }}
        animate={{ y: 0, opacity: 1 }}
        transition={{
          delay: shouldReduceMotion ? 0 : 0.1,
          duration: shouldReduceMotion ? 0 : 0.45,
          ease: 'easeInOut',
        }}
        className="mb-6"
      >
        <h1 className="text-2xl font-black tracking-[-0.02em] text-ink">Selamat datang</h1>
        <p className="mt-2 text-sm font-semibold text-ink/60 leading-6">
          Pilih cara Anda masuk ke BAGEUR.
        </p>
      </m.div>

      {/* Kartu aksi terpusat: satu primenya (peserta), dua sekunder (mitra & WhatsApp), satu tautan (cek kode). */}
      <m.div
        initial={{ y: shouldReduceMotion ? 0 : 16, opacity: shouldReduceMotion ? 1 : 0 }}
        animate={{ y: 0, opacity: 1 }}
        transition={{
          delay: shouldReduceMotion ? 0 : 0.25,
          duration: shouldReduceMotion ? 0 : 0.5,
          ease: 'easeInOut',
        }}
        className="flex w-full max-w-sm flex-col gap-3 border border-ink/10 bg-white/40 rounded-3xl p-5 shadow-sm"
      >
        <button
          type="button"
          onClick={onEnterHome}
          className="inline-flex h-11 w-full items-center justify-center rounded-2xl bg-brand px-5 text-sm font-black text-white shadow-md shadow-brand/20 transition-all duration-200 hover:bg-brand-dark active:scale-[0.98] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30"
        >
          Daftar sebagai Peserta
        </button>

        <button
          type="button"
          onClick={onEnterMitra}
          className="inline-flex h-11 w-full items-center justify-center rounded-2xl border border-ink/20 bg-white px-5 text-sm font-black text-ink shadow-sm transition-all duration-200 hover:bg-white/80 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ink/20"
        >
          Masuk sebagai Mitra
        </button>

        <button
          type="button"
          onClick={onEnterAccount}
          className="inline-flex h-11 w-full items-center justify-center rounded-2xl border border-ink/20 bg-white px-5 text-sm font-black text-ink shadow-sm transition-all duration-200 hover:bg-white/80 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ink/20"
        >
          Masuk dengan WhatsApp
        </button>

        <button
          type="button"
          onClick={onCheckCode}
          className="inline-flex h-10 w-full items-center justify-center rounded-xl px-5 text-xs font-black uppercase tracking-[0.15em] text-ink/50 transition-all duration-200 hover:bg-white/80 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ink/20"
        >
          Cek Kode Pendaftaran
        </button>
      </m.div>
    </m.div>
  )
}
