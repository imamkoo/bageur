/**
 * Campaign status is fail-closed: registration is only allowed when the API
 * explicitly reports `is_open: true` and the latest request did not error.
 */
export function campaignGateState({ status = null, isLoading = false, error = null } = {}) {
  if (isLoading) {
    return { canRegister: false, notice: 'Memeriksa status pendaftaran...' }
  }

  if (error || !status) {
    return {
      canRegister: false,
      notice: 'Status pendaftaran tidak dapat diverifikasi. Pendaftaran ditutup sementara demi keamanan.',
    }
  }

  if (status.is_open !== true) {
    return {
      canRegister: false,
      notice:
        typeof status.message === 'string' && status.message.trim() !== ''
          ? status.message.trim()
          : 'Pendaftaran telah ditutup. Silakan kembali saat pendaftaran dibuka.',
    }
  }

  return {
    canRegister: true,
    notice: typeof status.message === 'string' && status.message.trim() !== '' ? status.message.trim() : null,
  }
}
