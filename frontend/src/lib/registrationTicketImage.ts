import { splitRegistrationCode } from './registrationTicket.mjs'

export type RegistrationTicketImageOptions = {
  qrUrl: string
  code: string
  name: string
  brandName: string
  brandColor: string
}

const CANVAS_WIDTH = 1080
const QR_SIZE = 784
const PADDING_X = 80
const MAX_TEXT_WIDTH = CANVAS_WIDTH - PADDING_X * 2

function loadImageFromUrl(url: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const image = new Image()
    image.onload = () => resolve(image)
    image.onerror = () => reject(new Error('QR gagal dimuat'))
    image.src = url
  })
}

async function loadQrImage(qrUrl: string): Promise<HTMLImageElement> {
  const response = await fetch(qrUrl)

  if (!response.ok) {
    throw new Error('QR gagal dimuat')
  }

  const blob = await response.blob()
  const objectUrl = URL.createObjectURL(blob)

  try {
    return await loadImageFromUrl(objectUrl)
  } finally {
    URL.revokeObjectURL(objectUrl)
  }
}

function wrapText(ctx: CanvasRenderingContext2D, text: string, maxWidth: number): string[] {
  const words = String(text ?? '')
    .trim()
    .split(/\s+/)
    .filter(Boolean)

  if (words.length === 0) {
    return ['Peserta']
  }

  const lines: string[] = []
  let current = ''

  for (const word of words) {
    const candidate = current === '' ? word : `${current} ${word}`

    if (current !== '' && ctx.measureText(candidate).width > maxWidth) {
      lines.push(current)
      current = word
    } else {
      current = candidate
    }
  }

  if (current !== '') {
    lines.push(current)
  }

  return lines
}

function roundedRect(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  width: number,
  height: number,
  radius: number,
) {
  ctx.beginPath()
  ctx.moveTo(x + radius, y)
  ctx.arcTo(x + width, y, x + width, y + height, radius)
  ctx.arcTo(x + width, y + height, x, y + height, radius)
  ctx.arcTo(x, y + height, x, y, radius)
  ctx.arcTo(x, y, x + width, y, radius)
  ctx.closePath()
}

export async function buildRegistrationTicketPng(
  options: RegistrationTicketImageOptions,
): Promise<Blob> {
  const { qrUrl, code, name, brandName, brandColor } = options
  const qrImage = await loadQrImage(qrUrl)
  const canvas = document.createElement('canvas')
  const ctx = canvas.getContext('2d')

  if (!ctx) {
    throw new Error('Canvas tidak tersedia')
  }

  canvas.width = CANVAS_WIDTH
  canvas.height = 1

  ctx.font = '800 44px Arial, Helvetica, sans-serif'
  const nameLines = wrapText(ctx, name, MAX_TEXT_WIDTH)
  const codeLines = splitRegistrationCode(code)

  const nameStartY = 172
  const nameLineHeight = 54
  const nameBottom = nameStartY + Math.max(0, nameLines.length - 1) * nameLineHeight
  const qrY = nameBottom + 40
  const qrX = (CANVAS_WIDTH - QR_SIZE) / 2
  const codeBoxY = qrY + QR_SIZE + 42
  const codeLineHeight = 46
  const codeBoxHeight = 28 + 24 + 12 + Math.max(1, codeLines.length) * codeLineHeight + 24
  const footerY = codeBoxY + codeBoxHeight + 44
  const height = footerY + 46

  canvas.height = height

  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, CANVAS_WIDTH, height)

  ctx.fillStyle = brandColor
  ctx.fillRect(0, 0, CANVAS_WIDTH, 24)

  ctx.textBaseline = 'alphabetic'
  ctx.textAlign = 'left'
  ctx.fillStyle = brandColor
  ctx.font = '800 32px Arial, Helvetica, sans-serif'
  ctx.fillText(brandName, PADDING_X, 86, MAX_TEXT_WIDTH * 0.5)

  ctx.textAlign = 'right'
  ctx.fillStyle = '#78716c'
  ctx.font = '700 18px Arial, Helvetica, sans-serif'
  ctx.fillText('TIKET PENDAFTARAN', CANVAS_WIDTH - PADDING_X, 84)

  ctx.strokeStyle = '#e7e5e4'
  ctx.lineWidth = 2
  ctx.beginPath()
  ctx.moveTo(PADDING_X, 112)
  ctx.lineTo(CANVAS_WIDTH - PADDING_X, 112)
  ctx.stroke()

  ctx.textAlign = 'center'
  ctx.fillStyle = '#1c1917'
  ctx.font = '800 44px Arial, Helvetica, sans-serif'
  nameLines.forEach((line, index) => {
    ctx.fillText(line, CANVAS_WIDTH / 2, nameStartY + index * nameLineHeight, MAX_TEXT_WIDTH)
  })

  roundedRect(ctx, qrX - 22, qrY - 22, QR_SIZE + 44, QR_SIZE + 44, 28)
  ctx.fillStyle = '#ffffff'
  ctx.fill()
  ctx.strokeStyle = '#e7e5e4'
  ctx.lineWidth = 3
  ctx.stroke()

  ctx.imageSmoothingEnabled = false
  ctx.drawImage(qrImage, qrX, qrY, QR_SIZE, QR_SIZE)

  roundedRect(ctx, PADDING_X, codeBoxY, MAX_TEXT_WIDTH, codeBoxHeight, 24)
  ctx.fillStyle = '#fafaf9'
  ctx.fill()
  ctx.strokeStyle = '#e7e5e4'
  ctx.lineWidth = 3
  ctx.stroke()

  ctx.textAlign = 'center'
  ctx.fillStyle = '#78716c'
  ctx.font = '700 20px Arial, Helvetica, sans-serif'
  ctx.fillText('KODE PENDAFTARAN', CANVAS_WIDTH / 2, codeBoxY + 42)

  ctx.fillStyle = '#1c1917'
  ctx.font = '700 34px "Courier New", Courier, monospace'
  const codeStartY = codeBoxY + 42 + 46
  codeLines.forEach((line, index) => {
    ctx.fillText(line, CANVAS_WIDTH / 2, codeStartY + index * codeLineHeight, MAX_TEXT_WIDTH - 48)
  })

  ctx.fillStyle = '#78716c'
  ctx.font = '600 22px Arial, Helvetica, sans-serif'
  ctx.fillText('Tunjukkan QR ini saat diperlukan.', CANVAS_WIDTH / 2, footerY)

  return new Promise<Blob>((resolve, reject) => {
    canvas.toBlob((blob) => {
      if (blob) {
        resolve(blob)
      } else {
        reject(new Error('Gagal membuat gambar tiket'))
      }
    }, 'image/png')
  })
}
