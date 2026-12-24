import { memo, useEffect, useRef, useState } from 'react'

type QrInstance = {
  addData: (data: string) => void
  make: () => void
  createSvgTag: (options: { cellSize?: number; margin?: number }) => string
}

type QrWindow = Window & {
  qrcode?: (typeNumber: number, errorCorrectionLevel: string) => QrInstance
}

const QR_SCRIPT_ID = 'qrcode-generator-local'
const QR_SCRIPT_SRC = '/vendor/qrcode-generator.js'
const QR_SCRIPT_FALLBACK_SRC = 'https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js'

let qrScriptPromise: Promise<void> | null = null

function loadScript(src: string): Promise<void> {
  return new Promise<void>((resolve, reject) => {
    const script = document.createElement('script')
    script.id = QR_SCRIPT_ID
    script.src = src
    script.addEventListener('load', () => resolve())
    script.addEventListener('error', () => reject(new Error(`Gagal memuat ${src}`)))
    document.body.appendChild(script)
  })
}

function loadQrScript(): Promise<void> {
  if ((window as QrWindow).qrcode) {
    return Promise.resolve()
  }

  if (qrScriptPromise) {
    return qrScriptPromise
  }

  qrScriptPromise = loadScript(QR_SCRIPT_SRC).catch(() => {
    const existing = document.getElementById(QR_SCRIPT_ID)
    existing?.remove()
    return loadScript(QR_SCRIPT_FALLBACK_SRC)
  })

  return qrScriptPromise
}

type Props = {
  code: string
  className?: string
}

// Banyak QR tampil sekaligus (grid voucher). memo mencegah semua QR ikut
// digambar ulang saat halaman memperbarui state lain (mis. hasil scan).
export const VoucherQr = memo(function VoucherQr({ code, className }: Props) {
  const qrRef = useRef<HTMLDivElement>(null)
  const [isReady, setIsReady] = useState(false)

  useEffect(() => {
    let isMounted = true

    void loadQrScript().then(() => {
      if (isMounted) {
        setIsReady(true)
      }
    })

    return () => {
      isMounted = false
    }
  }, [])

  useEffect(() => {
    if (!isReady || !qrRef.current) {
      return
    }

    const qrcode = (window as QrWindow).qrcode

    if (!qrcode) {
      return
    }

    const qr = qrcode(0, 'M')
    qr.addData(code)
    qr.make()
    // Quiet zone 4 modul sesuai spesifikasi QR. `margin` di qrcode-generator
    // satuannya piksel, bukan modul: 4 modul = 4 * cellSize = 16px. Tanpa ini
    // finder pattern mepet tepi dan kamera HP gagal membaca QR dari layar.
    const cellSize = 4
    qrRef.current.innerHTML = qr.createSvgTag({ cellSize, margin: cellSize * 4 })
  }, [code, isReady])

  return (
    <div
      className={className}
      data-qr-code={code}
    >
      <div
        ref={qrRef}
        className="block h-full w-full [&>svg]:block [&>svg]:h-full [&>svg]:w-full"
      />
    </div>
  )
})