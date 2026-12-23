import { useEffect, useRef, useState } from 'react'

type QrInstance = {
  addData: (data: string) => void
  make: () => void
  createSvgTag: (options: { cellSize?: number; margin?: number }) => string
}

type QrWindow = Window & {
  qrcode?: (typeNumber: number, errorCorrectionLevel: string) => QrInstance
}

const QR_SCRIPT_ID = 'qrcode-generator-cdn'
const QR_SCRIPT_SRC = 'https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js'

let qrScriptPromise: Promise<void> | null = null

function loadQrScript(): Promise<void> {
  if ((window as QrWindow).qrcode) {
    return Promise.resolve()
  }

  if (qrScriptPromise) {
    return qrScriptPromise
  }

  qrScriptPromise = new Promise<void>((resolve) => {
    const existing = document.getElementById(QR_SCRIPT_ID) as HTMLScriptElement | null

    if (existing) {
      existing.addEventListener('load', () => resolve())
      return
    }

    const script = document.createElement('script')
    script.id = QR_SCRIPT_ID
    script.src = QR_SCRIPT_SRC
    script.addEventListener('load', () => resolve())
    document.body.appendChild(script)
  })

  return qrScriptPromise
}

type Props = {
  code: string
  className?: string
}

export function VoucherQr({ code, className }: Props) {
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
    qrRef.current.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2 })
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
}