import { useLocation, useNavigate } from 'react-router-dom'
import { accountModeFromPath, accountModeTarget } from '../lib/accountMode.mjs'
import { saveAudience } from '../lib/mitraSession.mjs'

type Props = {
  // 'dark' untuk latar gelap (navbar, header APK); 'light' untuk latar terang.
  variant?: 'dark' | 'light'
  className?: string
}

const MODES = [
  { value: 'peserta', short: 'Peserta', aria: 'Akun Peserta' },
  { value: 'mitra', short: 'Mitra', aria: 'Akun Mitra' },
] as const

export function AccountModeSwitch({ variant = 'dark', className = '' }: Props) {
  const { pathname } = useLocation()
  const navigate = useNavigate()
  const mode = accountModeFromPath(pathname)
  const isDark = variant === 'dark'

  const containerClass = isDark
    ? 'border-white/15 bg-white/10'
    : 'border-black/10 bg-black/[0.03]'
  const idleClass = isDark
    ? 'text-white/75 hover:bg-white/10 hover:text-white'
    : 'text-ink/60 hover:bg-black/[0.05] hover:text-ink'
  const activeClass =
    'bg-brand text-white shadow-[0_10px_24px_-16px_rgba(194,65,12,0.9)]'

  return (
    <div
      role="group"
      aria-label="Mode akun"
      className={`inline-flex items-center gap-1 rounded-full border p-1 backdrop-blur-xl ${containerClass} ${className}`}
    >
      {MODES.map((item) => {
        const selected = mode === item.value

        return (
          <button
            key={item.value}
            type="button"
            aria-label={item.aria}
            aria-pressed={selected}
            onClick={() => {
              // Simpan peran yang dipilih agar app tidak otomatis kembali ke mode lain.
              saveAudience(item.value)
              navigate(accountModeTarget(item.value))
            }}
            className={`rounded-full px-3 py-1.5 text-xs font-black uppercase tracking-[0.08em] transition focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30 ${
              selected ? activeClass : idleClass
            }`}
          >
            {item.short}
          </button>
        )
      })}
    </div>
  )
}
