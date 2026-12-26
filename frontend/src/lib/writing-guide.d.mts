export function writingGuideImage(title: string | null | undefined): { src: string; alt: string } | null
export function resolveWritingGuideImage(item: { title?: string | null; image_url?: string | null } | null | undefined): {
  src: string
  alt: string
} | null
