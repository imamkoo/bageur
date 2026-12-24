export declare const QR_SCAN_SCRIPT_ID: string
export declare const QR_SCAN_SCRIPT_SRC: string
export declare const QR_SCAN_SCRIPT_FALLBACK_SRC: string

export type ScanQr = (data: Uint8ClampedArray, width: number, height: number) => { data?: string } | null

export declare function extractVoucherCode(rawText: string, length?: number): string

export declare function decodeVoucherFromFrame(
  jsQR: ScanQr,
  imageData: { data: Uint8ClampedArray; width: number; height: number },
): string

export declare function loadQrScanScript(
  win?: Window & { jsQR?: ScanQr },
  doc?: Document,
): Promise<ScanQr>
