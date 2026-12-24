import { useEffect, useRef, useState } from 'react'
import { decodeVoucherFromFrame, loadQrScanScript } from '../lib/qr-scan.mjs'
import type { ScanQr } from '../lib/qr-scan.mjs'
import { ScanQrIcon } from './icons'

type Props = {
  onScan: (code: string) => void
  onClose: () => void
}

const SCAN_INTERVAL_MS = 150
const MAX_FRAME_WIDTH = 960
const CENTER_CROP_SIZE = 640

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

export function VoucherScannerModal({ onScan, onClose }: Props) {
  const videoRef = useRef<HTMLVideoElement>(null)
  const streamRef = useRef<MediaStream | null>(null)
  const onScanRef = useRef(onScan)
  const [error, setError] = useState('')
  const [isStarting, setIsStarting] = useState(true)

  useEffect(() => {
    onScanRef.current = onScan
  }, [onScan])

  useEffect(() => {
    let isCancelled = false
    let rafId = 0
    let lastScanAt = 0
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

    function scanFrame(jsQR: ScanQr) {
      if (isCancelled || !videoRef.current || !context) {
        return
      }

      const video = videoRef.current
      const now = performance.now()

      if (now - lastScanAt >= SCAN_INTERVAL_MS && video.readyState >= HTMLMediaElement.HAVE_ENOUGH_DATA && video.videoWidth > 0) {
        lastScanAt = now
        const vw = video.videoWidth
        const vh = video.videoHeight
        const scale = Math.min(1, MAX_FRAME_WIDTH / vw)
        canvas.width = Math.max(1, Math.round(vw * scale))
        canvas.height = Math.max(1, Math.round(vh * scale))
        context.drawImage(video, 0, 0, canvas.width, canvas.height)

        const fullFrame = context.getImageData(0, 0, canvas.width, canvas.height)
        let code = decodeVoucherFromFrame(jsQR, fullFrame)

        // Layar preview memakai object-cover (persegi di tengah). Coba juga
        // crop tengah beresolusi penuh agar QR yang tampak "pas di kotak"
        // tetap terbaca meskipun di bingkai penuh terlihat kecil.
        if (!code) {
          const side = Math.min(vw, vh)
          const cropSize = Math.min(side, CENTER_CROP_SIZE)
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
          const centerFrame = context.getImageData(0, 0, canvas.width, canvas.height)
          code = decodeVoucherFromFrame(jsQR, centerFrame)
        }

        if (code) {
          isCancelled = true
          stopStream()
          onScanRef.current(code)
          return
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
              Arahkan kamera ke QR pada voucher. Kode voucher terisi otomatis.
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
        </div>

        {error ? (
          <p className="mt-3 rounded-2xl bg-[#fef2f2] p-3 text-xs font-bold text-[#b91c1c]">{error}</p>
        ) : (
          <p className="mt-3 text-center text-[11px] font-semibold text-ink/45">
            QR terbaca otomatis — tidak perlu tekan tombol apa pun.
          </p>
        )}
      </div>
    </div>
  )
}
