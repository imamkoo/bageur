import { AppWelcomeScreen } from './AppWelcomeScreen'

export type AuthRole = 'peserta' | 'mitra'

type AppAuthGateProps = {
  onCheckCode: () => void
  onBypass: (role: AuthRole) => void
}

/**
 * Pintu masuk aplikasi: pilih peran lalu langsung masuk tanpa login WhatsApp.
 * Login WhatsApp dilepas sementara; Mitra memakai PIN di halaman Mitra.
 */
export function AppAuthGate({ onCheckCode, onBypass }: AppAuthGateProps) {
  return (
    <AppWelcomeScreen
      onEnterPeserta={() => onBypass('peserta')}
      onEnterMitra={() => onBypass('mitra')}
      onCheckCode={onCheckCode}
    />
  )
}
