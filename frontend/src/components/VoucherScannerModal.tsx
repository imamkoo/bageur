import { useEffect, useRef, useState } from 'react'
import { decodeVoucherFromFrame, loadQrScanScript } from '../lib/qr-scan.mjs'
import type { ScanQr } from '../lib/qr-scan.mjs'
import { ScanQrIcon } from './icons'

type Props = {
  onScan: (code: string) => void
  onClose: () => void
  /**
   * Mode scan beruntun: kamera tetap menyala setelah kode terbaca sehingga
   * petugas bisa langsung mengarahkan ke QR berikutnya tanpa menutup modal.
   */
  continuous?: boolean
  /** Kode yang sudah ada di daftar sehingga tidak perlu diterima lagi. */
  isDuplicate?: (code: string) => boolean
}

const SCAN_INTERVAL_MS = 200
const MAX_FRAME_WIDTH = 960
const CENTER_CROP_SIZE = 640
const SAME_CODE_COOLDOWN_MS = 3500
const AFTER_SCAN_PAUSE_MS = 900

function cameraErrorMessage(error: unknown): string {
  const name = error instanceof DOMException ? error.name : ''

  switch (name) {
    case 'NotAllowedError':
    case 'SecurityError':
      return 'Izin kamera ditolak. Izinkan kamera di pengaturan perangkat lalu coba lagi.'
    case 'NotFoundError':
    case 'OverconstrainedError':
      return 'Kamera tidak ditemukan di perangkat ini.'
    case 'NotReadableError':
      return 'Kamera sedang dipakai aplikasi lain.'
    default:
      return error instanceof Error && error.message
        ? error.message
        : 'Kamera gagal dibuka. Coba lagi.'
  }
}

export function VoucherScannerModal({ onScan, onClose, continuous = false, isDuplicate }: Props) {
  const videoRef = useRef<HTMLVideoElement>(null)
  const streamRef = useRef<MediaStream | null>(null)
  const onScanRef = useRef(onScan)
  const isDuplicateRef = useRef(isDuplicate)
  const continuousRef = useRef(continuous)
  const [error, setError] = useState('')
  const [isStarting, setIsStarting] = useState(true)
  const [lastCode, setLastCode] = useState('')
  const [scanCount, setScanCount] = useState(0)
  const [skipNote, setSkipNote] = useState('')

  useEffect(() => {
    onScanRef.current = onScan
    isDuplicateRef.current = isDuplicate
    continuousRef.current = continuous
  }, [onScan, isDuplicate, continuous])

  useEffect(() => {
    let isCancelled = false
    let rafId = 0
    let lastScanAt = 0
    let lastAcceptedCode = ''
    let lastAcceptedAt = -Infinity
    let pauseUntil = 0
    const canvas = document.createElement('canvas')
    const context = canvas.getContext('2d', { willReadFrequently: true })

    function stopStream() {
      if (streamRef.current) {
        for (const track of streamRef.current.getTracks()) {
          track.stop()
        }
        streamRef.current = null
      }
    }

    function decodeCenter(jsQR: ScanQr, video: HTMLVideoElement): string {
      if (!context) {
        return ''
      }

      const vw = video.videoWidth
      const vh = video.videoHeight
      const side = Math.min(vw, vh)
      const cropSize = Math.min(side, CENTER_CROP_SIZE)

      // Coba kotak tengah dulu (lebih kecil = lebih cepat, dan sesuai bingkai
      // panduan di layar). Bingkai penuh hanya dipakai bila kotak tengah gagal.
      canvas.width = cropSize
      canvas.height = cropSize
      context.drawImage(
        video,
        Math.round((vw - side) / 2),
        Math.round((vh - side) / 2),
        side,
        side,
        0,
        0,
        cropSize,
        cropSize,
      )
      let code = decodeVoucherFromFrame(jsQR, context.getImageData(0, 0, canvas.width, canvas.height))

      if (code) {
        return code
      }

      const scale = Math.min(1, MAX_FRAME_WIDTH / vw)
      canvas.width = Math.max(1, Math.round(vw * scale))
      canvas.height = Math.max(1, Math.round(vh * scale))
      context.drawImage(video, 0, 0, canvas.width, canvas.height)
      code = decodeVoucherFromFrame(jsQR, context.getImageData(0, 0, canvas.width, canvas.height))

      return code
    }

    function scanFrame(jsQR: ScanQr) {
      if (isCancelled || !videoRef.current || !context) {
        return
      }

      const video = videoRef.current
      const now = performance.now()

      if (
        now >= pauseUntil &&
        now - lastScanAt >= SCAN_INTERVAL_MS &&
        video.readyState >= HTMLMediaElement.HAVE_ENOUGH_DATA &&
        video.videoWidth > 0
      ) {
        lastScanAt = now
        const code = decodeCenter(jsQR, video)

        if (code) {
          const sameRecently =
            code === lastAcceptedCode && now - lastAcceptedAt < SAME_CODE_COOLDOWN_MS

          if (sameRecently) {
            // QR yang sama masih di depan kamera: jangan diulang.
            rafId = requestAnimationFrame(() => scanFrame(jsQR))
            return
          }

          lastAcceptedCode = code
          lastAcceptedAt = now
          setLastCode(code)
          setSkipNote('')

          if (isDuplicateRef.current?.(code)) {
            setSkipNote(`Kode ${code} sudah ada di daftar.`)
            pauseUntil = now + AFTER_SCAN_PAUSE_MS
          } else {
            setScanCount((count) => count + 1)
            onScanRef.current(code)

            if (!continuousRef.current) {
              isCancelled = true
              stopStream()
              return
            }

            pauseUntil = now + AFTER_SCAN_PAUSE_MS
          }
        }
      }

      rafId = requestAnimationFrame(() => scanFrame(jsQR))
    }

    async function start() {
      try {
        if (!navigator.mediaDevices?.getUserMedia) {
          throw new Error('Kamera tidak didukung di perangkat ini. Ketik kode voucher secara manual.')
        }

        const jsQR = await loadQrScanScript()

        if (isCancelled) {
          return
        }

        const stream = await navigator.mediaDevices.getUserMedia({
          audio: false,
          video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
        })

        if (isCancelled) {
          for (const track of stream.getTracks()) {
            track.stop()
          }
          return
        }

        streamRef.current = stream

        if (videoRef.current) {
          videoRef.current.srcObject = stream
          await videoRef.current.play()
        }

        if (!isCancelled) {
          setIsStarting(false)
          rafId = requestAnimationFrame(() => scanFrame(jsQR))
        }
      } catch (startError) {
        if (!isCancelled) {
          setError(cameraErrorMessage(startError))
          setIsStarting(false)
        }
      }
    }

    void start()

    return () => {
      isCancelled = true
      cancelAnimationFrame(rafId)
      stopStream()
    }
  }, [])

  return (
    <div
      className="fixed inset-0 z-[70] flex items-start justify-center overflow-y-auto bg-black/70 p-4 pt-[calc(var(--app-safe-top)+1rem)] pb-[calc(var(--app-safe-bottom)+1rem)] sm:items-center sm:p-8"
      role="dialog"
      aria-modal="true"
      aria-label="Scan QR voucher"
    >
      <div className="my-auto w-full max-w-md rounded-3xl bg-white p-5 shadow-2xl sm:p-6">
        <div className="flex items-start justify-between gap-3">
          <div>
            <h2 className="flex items-center gap-2 text-lg font-black tracking-[-0.03em]">
              <ScanQrIcon className="h-5 w-5 text-brand" />
              Scan QR voucher
            </h2>
            <p className="mt-1 text-xs font-semibold text-ink/55">
              {continuous
                ? 'Kamera tetap aktif — arahkan ke QR berikutnya untuk scan beruntun.'
                : 'Arahkan kamera ke QR pada voucher. Kode voucher terisi otomatis.'}
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="rounded-full border border-black/10 px-4 py-1.5 text-xs font-black text-ink/70 transition hover:bg-black/[0.04]"
          >
            Tutup
          </button>
        </div>

        <div className="relative mt-4 aspect-square w-full overflow-hidden rounded-2xl bg-black">
          <video
            ref={videoRef}
            muted
            playsInline
            className="h-full w-full object-cover"
          />
          <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
            <div className="h-3/5 w-3/5 rounded-2xl border-4 border-white/90 shadow-[0_0_0_9999px_rgba(0,0,0,0.35)]" />
          </div>
          {isStarting && !error ? (
            <div className="absolute inset-0 flex items-center justify-center bg-black/60 text-xs font-black text-white">
              Membuka kamera...
            </div>
          ) : null}
          {error ? (
            <div className="absolute inset-0 flex items-center justify-center bg-black/80 p-4 text-center text-xs font-bold text-white">
              {error}
            </div>
          ) : null}
          {lastCode && !error ? (
            <div className="pointer-events-none absolute inset-x-3 bottom-3 flex items-center justify-between gap-2 rounded-xl bg-black/75 px-3 py-2 text-xs font-black text-white">
              <span className="font-mono tracking-[0.14em]">{lastCode}</span>
              <span className="text-[10px] font-bold uppercase tracking-[0.12em] text-emerald-300">
                {continuous ? `Terbaca (${scanCount})` : 'Terbaca'}
              </span>
            </div>
          ) : null}
        </div>

        {error ? (
          <p className="mt-3 rounded-2xl bg-[#fef2f2] p-3 text-xs font-bold text-[#b91c1c]">{error}</p>
        ) : skipNote ? (
          <p className="mt-3 rounded-2xl bg-[#fffbeb] p-3 text-xs font-bold text-[#b45309]">{skipNote}</p>
        ) : (
          <p className="mt-3 text-center text-[11px] font-semibold text-ink/45">
            QR terbaca otomatis — tidak perlu tekan tombol apa pun.
          </p>
        )}
      </div>
    </div>
  )
}
