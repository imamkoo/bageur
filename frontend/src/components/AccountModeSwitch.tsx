import { useRef, type KeyboardEvent } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { accountModeFromPath, accountModeIndex, accountModeTarget } from '../lib/accountMode.mjs'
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
  const buttonsRef = useRef<Array<HTMLButtonElement | null>>([])

  const containerClass = isDark
    ? 'border-white/15 bg-white/[0.08] shadow-[inset_0_1px_0_rgba(255,255,255,0.08),0_12px_30px_-24px_rgba(0,0,0,0.55)]'
    : 'border-black/10 bg-black/[0.04] shadow-[inset_0_1px_0_rgba(255,255,255,0.6),0_10px_24px_-22px_rgba(17,17,17,0.45)]'
  const idleClass = isDark ? 'text-white/65 hover:text-white' : 'text-ink/55 hover:text-ink'

  function selectMode(item: (typeof MODES)[number]) {
    // Simpan peran yang dipilih agar app tidak otomatis kembali ke mode lain.
    saveAudience(item.value)
    navigate(accountModeTarget(item.value))
  }

  function handleKeyDown(event: KeyboardEvent<HTMLButtonElement>, index: number) {
    if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') {
      return
    }

    event.preventDefault()
    const step = event.key === 'ArrowRight' ? 1 : -1
    const nextIndex = (index + step + MODES.length) % MODES.length
    buttonsRef.current[nextIndex]?.focus()
    selectMode(MODES[nextIndex])
  }

  return (
    <div
      role="group"
      aria-label="Mode akun"
      className={`relative grid min-w-[10.5rem] grid-cols-2 rounded-full border p-1 backdrop-blur-xl ${containerClass} ${className}`}
    >
      <span
        aria-hidden="true"
        className="pointer-events-none absolute inset-y-1 left-1 w-[calc(50%-0.25rem)] rounded-full bg-brand shadow-[inset_0_1px_0_rgba(255,255,255,0.25),0_10px_24px_-16px_rgba(194,65,12,0.95)] transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
        style={{ transform: `translateX(${accountModeIndex(mode) * 100}%)` }}
      />
      {MODES.map((item, index) => {
        const selected = mode === item.value

        return (
          <button
            key={item.value}
            ref={(node) => {
              buttonsRef.current[index] = node
            }}
            type="button"
            aria-label={item.aria}
            aria-pressed={selected}
            onClick={() => selectMode(item)}
            onKeyDown={(event) => handleKeyDown(event, index)}
            className={`relative z-10 rounded-full px-3 py-1.5 text-[11px] font-black uppercase tracking-[0.1em] transition-colors duration-300 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30 ${
              selected ? 'text-white' : idleClass
            }`}
          >
            {item.short}
          </button>
        )
      })}
    </div>
  )
}
