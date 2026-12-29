import { m, useReducedMotion } from 'framer-motion'
import { SealEmblem } from './SealEmblem'

type AppWelcomeScreenProps = {
  onEnterHome: () => void
  onEnterMitra: () => void
  onEnterAccount: () => void
  onCheckCode: () => void
}

export function AppWelcomeScreen({ onEnterHome, onEnterMitra, onEnterAccount, onCheckCode }: AppWelcomeScreenProps) {
  const shouldReduceMotion = useReducedMotion()

  return (
    <m.div
      key="app-welcome-screen"
      initial={{ opacity: 1 }}
      animate={{ opacity: 1 }}
      exit={{ opacity: 0, transition: { duration: shouldReduceMotion ? 0 : 0.35, ease: 'easeInOut' } }}
      className="fixed inset-0 z-[110] flex min-h-dvh flex-col items-center justify-center gap-10 bg-cream px-6 text-center select-none"
      style={{
        paddingTop: 'calc(var(--app-safe-top, 0px) + 2rem)',
        paddingBottom: 'calc(var(--app-safe-bottom, 0px) + 2.5rem)',
      }}
    >
      {/* Segel identik dengan splash screen, tetap di tengah. */}
      <m.div
        initial={{ scale: shouldReduceMotion ? 1 : 0.92, opacity: shouldReduceMotion ? 1 : 0.8 }}
        animate={{ scale: 1, opacity: 1 }}
        transition={{ duration: shouldReduceMotion ? 0 : 0.45, ease: [0.16, 1, 0.3, 1] }}
        className="relative flex items-center justify-center"
      >
        <SealEmblem size={120} eager glow={false} alt="BAGEUR" />
      </m.div>

      {/* Dua tombol aksi (Daftar & Cek Kode) ala shadcn/ui, muncul perlahan. */}
      <m.div
        initial={{ opacity: 0, y: shouldReduceMotion ? 0 : 16 }}
        animate={{ opacity: 1, y: 0 }}
        transition={{
          delay: shouldReduceMotion ? 0 : 0.25,
          duration: shouldReduceMotion ? 0 : 0.4,
          ease: [0.16, 1, 0.3, 1],
        }}
        className="flex w-full max-w-xs flex-col gap-3"
      >
        {/* Tombol Utama: Peserta (masuk ke halaman Home) */}
        <button
          type="button"
          onClick={onEnterHome}
          className="inline-flex h-12 w-full items-center justify-center rounded-2xl bg-brand px-6 text-sm font-black text-white shadow-md shadow-brand/20 transition-all duration-200 hover:bg-brand-dark active:scale-[0.98] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30"
        >
          Daftar sebagai Peserta
        </button>

        {/* Tombol Kedua: Mitra (kelola voucher, daftar peserta massal) */}
        <button
          type="button"
          onClick={onEnterMitra}
          className="inline-flex h-12 w-full items-center justify-center rounded-2xl border border-ink/15 bg-white/80 px-6 text-sm font-black text-ink shadow-sm backdrop-blur transition-all duration-200 hover:bg-white active:scale-[0.98] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ink/15"
        >
          Masuk sebagai Mitra
        </button>

        {/* Tombol Akun: login OTP WhatsApp untuk melihat pendaftaran dan QR */}
        <button
          type="button"
          onClick={onEnterAccount}
          className="inline-flex h-12 w-full items-center justify-center rounded-2xl border border-ink/15 bg-white/80 px-6 text-sm font-black text-ink shadow-sm backdrop-blur transition-all duration-200 hover:bg-white active:scale-[0.98] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ink/15"
        >
          Masuk dengan WhatsApp
        </button>

        {/* Tautan Ketiga: Cek Kode (lacak status/kode pendaftaran) */}
        <button
          type="button"
          onClick={onCheckCode}
          className="inline-flex h-11 w-full items-center justify-center rounded-2xl px-6 text-xs font-black uppercase tracking-[0.14em] text-ink/60 transition-all duration-200 hover:bg-ink/[0.04] active:scale-[0.98] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ink/15"
        >
          Cek Kode
        </button>
      </m.div>
    </m.div>
  )
}
