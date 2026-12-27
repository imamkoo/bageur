import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { AppNavbar } from '../components/AppNavbar'
import { CheckIcon, ArrowRight } from '../components/icons'
import { MobileAppNavigation } from '../components/MobileAppNavigation'
import { SealEmblem } from '../components/SealEmblem'
import { createSupportComplaint, getSupportInformation } from '../lib/api'
import type {
  SupportInformation,
  SupportInformationItem,
  SupportStageItem,
  SupportTutorialVideo,
  SupportWritingTechnique,
} from '../lib/api'
import { youtubeEmbedUrl, youtubeThumbnailUrl } from '../lib/youtube.mjs'
import { resolveWritingGuideImage } from '../lib/writing-guide.mjs'
import { resolveWritingTechniqueImage, resolveWritingTechniqueVideo } from '../lib/writing-technique.mjs'
import { TAHAPAN_VIDEO_Hp, resolveTahapanVideo } from '../lib/tahapan-video.mjs'
import { useMediaQuery } from '../hooks/useMediaQuery'
import { readMitraToken } from '../lib/mitraSession.mjs'
import {
  SUPPORT_CATEGORY_OPTIONS,
  buildSupportPayload,
  initialSupportFormValues,
  validateSupportForm,
} from '../lib/support-form.mjs'
import type { SupportFormErrors, SupportFormValues } from '../lib/support-form.mjs'

const SUPPORT_EMAIL = 'support@followtheline.id'

const inputClass =
  'mt-1.5 w-full rounded-2xl border border-black/[0.1] bg-white px-4 py-3 text-sm font-medium text-ink shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)] transition placeholder:text-ink/35 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15'
const labelClass = 'text-xs font-black uppercase tracking-[0.14em] text-ink/60'
const errorClass = 'mt-1.5 text-xs font-semibold text-[#b91c1c]'

export function SupportPage() {
  const [values, setValues] = useState<SupportFormValues>(initialSupportFormValues)
  const [errors, setErrors] = useState<SupportFormErrors>({})
  const [message, setMessage] = useState('')
  const [isError, setIsError] = useState(false)
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [isSubmitted, setIsSubmitted] = useState(false)
  const [information, setInformation] = useState<SupportInformation | null>(null)
  const isMitra = Boolean(readMitraToken())

  useEffect(() => {
    const controller = new AbortController()
    let active = true

    getSupportInformation(controller.signal)
      .then((data) => {
        if (active) {
          setInformation(data)
        }
      })
      .catch(() => {
        // Informasi bersifat pelengkap; formulir pengaduan tetap bisa dipakai.
      })

    return () => {
      active = false
      controller.abort()
    }
  }, [])

  function updateField<K extends keyof SupportFormValues>(field: K, value: SupportFormValues[K]) {
    setValues((current) => ({ ...current, [field]: value }))
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    const nextErrors = validateSupportForm(values)
    setErrors(nextErrors)

    if (Object.keys(nextErrors).length > 0) {
      setMessage('Ada isian yang perlu diperiksa sebelum dikirim.')
      setIsError(true)
      return
    }

    setIsSubmitting(true)
    setMessage('')
    setIsError(false)

    try {
      await createSupportComplaint(buildSupportPayload(values))
      setIsSubmitted(true)
      setValues(initialSupportFormValues())
    } catch (error) {
      setMessage(
        error instanceof Error
          ? error.message
          : 'Pengaduan belum dapat dikirim. Silakan coba beberapa saat lagi.',
      )
      setIsError(true)
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div className="min-h-dvh bg-cream text-ink">
      <AppNavbar />

      <main className="mx-auto w-full max-w-[820px] px-5 pb-28 pt-10 sm:pt-14 lg:pb-20">
        <div className="flex items-center gap-3">
          <SealEmblem size={44} />
          <p className="text-xs font-black uppercase tracking-[0.2em] text-brand">Bantuan & Informasi</p>
        </div>

        <h1 className="mt-4 text-3xl font-black leading-tight tracking-[-0.04em] text-ink sm:text-4xl">
          Panduan menulis, tahapan program, dan pengaduan
        </h1>
        <p className="mt-3 max-w-[620px] text-sm font-medium leading-6 text-ink/65 sm:text-base">
          Pelajari tata cara penulisan mushaf, tahapan pendaftaran, tahapan menjadi Mitra, dan video tutorial. Bila
          ada kendala, sampaikan lewat formulir pengaduan di bawah ini dan tim BAGEUR akan membalas melalui email.
        </p>

        {information ? (
          <>
            <InformationSection
              kicker="Panduan menulis mushaf"
              title="Tata cara penulisan"
              items={information.writing_guide}
              withImages
            />
            <VideoTutorialSection videos={information.tutorial_videos} />
            <WritingTechniqueSection technique={information.writing_technique} />
            <StageSection
              slug="pendaftaran"
              kicker="Alur pendaftaran peserta"
              title="Tahapan pendaftaran"
              items={information.registration_stages}
            />
            <StageSection
              slug="jadi-mitra"
              kicker="Alur Mitra"
              title="Tahapan jadi Mitra"
              items={information.mitra_join_stages}
            />
            {isMitra ? (
              <StageSection
                slug="kelola-voucher"
                kicker="Khusus Mitra"
                title="Tahapan kelola voucher"
                items={information.mitra_voucher_stages ?? []}
              />
            ) : null}
          </>
        ) : null}

        <section className="mt-10">
          <p className="text-[11px] font-black uppercase tracking-[0.2em] text-brand">Pengaduan</p>
          <h2 className="mt-2 text-2xl font-black tracking-[-0.03em] text-ink">Sampaikan kendala Anda</h2>
          <p className="mt-2 max-w-[620px] text-sm font-medium leading-6 text-ink/65">
            Untuk urusan pendaftaran, sertakan kode pendaftaran Anda agar penanganan lebih cepat.
          </p>
        </section>

        <div className="mt-6 rounded-3xl border border-black/[0.06] bg-gold-soft/20 p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)] sm:p-9">
          {isSubmitted ? (
            <div className="flex flex-col items-start gap-4" role="status">
              <span className="flex h-12 w-12 items-center justify-center rounded-full bg-brand text-white">
                <CheckIcon className="h-6 w-6" />
              </span>
              <div>
                <h2 className="text-2xl font-black tracking-[-0.03em] text-ink">Pengaduan Anda sudah kami terima.</h2>
                <p className="mt-2 text-sm font-medium leading-6 text-ink/65">
                  Tim layanan akan membalas ke email yang Anda cantumkan. Jika perlu menambahkan informasi,
                  Anda dapat mengirim pengaduan baru atau menghubungi {SUPPORT_EMAIL}.
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-3">
                <button
                  type="button"
                  onClick={() => {
                    setIsSubmitted(false)
                    setMessage('')
                    setIsError(false)
                  }}
                  className="rounded-full bg-brand px-5 py-2.5 text-xs font-black text-white transition hover:bg-brand-dark focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30"
                >
                  Kirim pengaduan lain
                </button>
                <Link
                  to="/"
                  className="inline-flex items-center gap-2 rounded-full border border-black/[0.12] bg-white px-5 py-2.5 text-xs font-bold text-ink transition hover:bg-black/[0.04] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/20"
                >
                  Kembali ke Beranda
                  <ArrowRight className="h-3.5 w-3.5" />
                </Link>
              </div>
            </div>
          ) : (
            <form onSubmit={handleSubmit} noValidate className="grid gap-5">
              <div className="grid gap-5 sm:grid-cols-2">
                <div>
                  <label htmlFor="support-name" className={labelClass}>
                    Nama Pelapor
                  </label>
                  <input
                    id="support-name"
                    name="name"
                    type="text"
                    required
                    autoComplete="name"
                    maxLength={100}
                    value={values.name}
                    onChange={(event) => updateField('name', event.target.value)}
                    aria-invalid={Boolean(errors.name)}
                    aria-describedby={errors.name ? 'support-name-error' : undefined}
                    className={inputClass}
                    placeholder="Nama lengkap Anda"
                  />
                  {errors.name ? (
                    <p id="support-name-error" className={errorClass}>
                      {errors.name}
                    </p>
                  ) : null}
                </div>

                <div>
                  <label htmlFor="support-email" className={labelClass}>
                    Email
                  </label>
                  <input
                    id="support-email"
                    name="email"
                    type="email"
                    required
                    autoComplete="email"
                    maxLength={255}
                    value={values.email}
                    onChange={(event) => updateField('email', event.target.value)}
                    aria-invalid={Boolean(errors.email)}
                    aria-describedby={errors.email ? 'support-email-error' : undefined}
                    className={inputClass}
                    placeholder="nama@email.com"
                  />
                  {errors.email ? (
                    <p id="support-email-error" className={errorClass}>
                      {errors.email}
                    </p>
                  ) : null}
                </div>
              </div>

              <div className="grid gap-5 sm:grid-cols-2">
                <div>
                  <label htmlFor="support-category" className={labelClass}>
                    Kategori Masalah
                  </label>
                  <select
                    id="support-category"
                    name="category"
                    required
                    value={values.category}
                    onChange={(event) => updateField('category', event.target.value as SupportFormValues['category'])}
                    aria-invalid={Boolean(errors.category)}
                    aria-describedby={errors.category ? 'support-category-error' : undefined}
                    className={inputClass}
                  >
                    <option value="">Pilih kategori</option>
                    {SUPPORT_CATEGORY_OPTIONS.map((option) => (
                      <option key={option.value} value={option.value}>
                        {option.label}
                      </option>
                    ))}
                  </select>
                  {errors.category ? (
                    <p id="support-category-error" className={errorClass}>
                      {errors.category}
                    </p>
                  ) : null}
                </div>

                <div>
                  <label htmlFor="support-registration-code" className={labelClass}>
                    Kode Pendaftaran <span className="font-bold normal-case tracking-normal text-ink/40">(opsional)</span>
                  </label>
                  <input
                    id="support-registration-code"
                    name="registration_code"
                    type="text"
                    maxLength={60}
                    value={values.registration_code}
                    onChange={(event) => updateField('registration_code', event.target.value)}
                    aria-invalid={Boolean(errors.registration_code)}
                    aria-describedby={errors.registration_code ? 'support-registration-code-error' : undefined}
                    className={inputClass}
                    placeholder="Contoh: BAGEUR-3273-..."
                  />
                  {errors.registration_code ? (
                    <p id="support-registration-code-error" className={errorClass}>
                      {errors.registration_code}
                    </p>
                  ) : null}
                </div>
              </div>

              <div>
                <label htmlFor="support-message" className={labelClass}>
                  Pesan
                </label>
                <textarea
                  id="support-message"
                  name="message"
                  required
                  rows={6}
                  maxLength={2000}
                  value={values.message}
                  onChange={(event) => updateField('message', event.target.value)}
                  aria-invalid={Boolean(errors.message)}
                  aria-describedby={errors.message ? 'support-message-error' : undefined}
                  className={inputClass}
                  placeholder="Ceritakan kendala Anda secara rinci: apa yang terjadi, kapan, dan langkah apa yang sudah dicoba."
                />
                {errors.message ? (
                  <p id="support-message-error" className={errorClass}>
                    {errors.message}
                  </p>
                ) : null}
              </div>

              <p aria-live="polite" className={isError ? `${errorClass} !mt-0` : 'text-xs font-medium text-ink/55'}>
                {message ||
                  `Pengaduan dikirim ke ${SUPPORT_EMAIL}. Pastikan email Anda aktif agar balasan kami sampai.`}
              </p>

              <div className="flex flex-wrap items-center gap-3">
                <button
                  type="submit"
                  disabled={isSubmitting}
                  className="inline-flex items-center gap-2 rounded-full bg-brand px-6 py-3 text-sm font-black text-white transition hover:bg-brand-dark focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/30 disabled:cursor-not-allowed disabled:opacity-60"
                >
                  {isSubmitting ? 'Mengirim…' : 'Kirim Pengaduan'}
                  <ArrowRight className="h-4 w-4" />
                </button>
                <span className="text-xs font-medium text-ink/50">
                  Balasan dikirim ke {SUPPORT_EMAIL}
                </span>
              </div>
            </form>
          )}
        </div>
      </main>

      <MobileAppNavigation />
    </div>
  )
}

function InformationSection({
  kicker,
  title,
  items,
  withImages = false,
}: {
  kicker: string
  title: string
  items: SupportInformationItem[]
  withImages?: boolean
}) {
  if (items.length === 0) {
    return null
  }

  return (
    <section className="mt-10">
      <p className="text-[11px] font-black uppercase tracking-[0.2em] text-brand">{kicker}</p>
      <h2 className="mt-2 text-2xl font-black tracking-[-0.03em] text-ink">{title}</h2>
      <ol className="mt-4 grid gap-3 sm:grid-cols-2">
        {items.map((item, index) => {
          const image = withImages ? resolveWritingGuideImage(item) : null

          return (
            <li
              key={`${item.title}-${index}`}
              className="overflow-hidden rounded-3xl border border-black/[0.06] bg-white shadow-[0_24px_50px_-46px_rgba(17,17,17,0.5)]"
            >
              {image ? (
                <img
                  src={image.src}
                  alt={image.alt}
                  loading="lazy"
                  className="aspect-[16/9] w-full bg-gold-soft/30 object-cover"
                />
              ) : null}
              <div className="p-5">
                <span className="flex h-8 w-8 items-center justify-center rounded-full bg-brand/10 text-sm font-black text-brand">
                  {index + 1}
                </span>
                <h3 className="mt-3 text-base font-black leading-tight text-ink">{item.title}</h3>
                <p className="mt-2 text-sm font-medium leading-6 text-ink/65">{item.body}</p>
              </div>
            </li>
          )
        })}
      </ol>
    </section>
  )
}

function StageSection({
  slug,
  kicker,
  title,
  items,
}: {
  slug: 'pendaftaran' | 'jadi-mitra' | 'kelola-voucher'
  kicker: string
  title: string
  items: SupportStageItem[]
}) {
  const isCompact = useMediaQuery(TAHAPAN_VIDEO_Hp)

  if (items.length === 0) {
    return null
  }

  return (
    <section className="mt-10 max-w-[620px]">
      <p className="text-[11px] font-black uppercase tracking-[0.2em] text-brand">{kicker}</p>
      <h2 className="mt-2 text-2xl font-black tracking-[-0.03em] text-ink">{title}</h2>
      <div className="mt-4 grid gap-4">
        {items.map((item, index) => {
          const videoUrl = resolveTahapanVideo(item, slug, isCompact)

          return (
            <figure
              key={`${item.title}-${index}`}
              className="overflow-hidden rounded-3xl border border-black/[0.06] bg-white shadow-[0_24px_50px_-46px_rgba(17,17,17,0.5)]"
            >
              <div className={isCompact ? 'aspect-[9/16] bg-ink' : 'aspect-video bg-ink'}>
                <video
                  src={videoUrl}
                  controls
                  playsInline
                  preload="metadata"
                  className="h-full w-full object-contain"
                >
                  Maaf, peramban Anda tidak mendukung pemutar video.
                </video>
              </div>
              <figcaption className="p-5">
                <span className="flex h-8 w-8 items-center justify-center rounded-full bg-brand/10 text-sm font-black text-brand">
                  {index + 1}
                </span>
                <h3 className="mt-3 text-base font-black leading-tight text-ink">{item.title}</h3>
                <p className="mt-2 text-sm font-medium leading-6 text-ink/65">{item.body}</p>
              </figcaption>
            </figure>
          )
        })}
      </div>
    </section>
  )
}

function WritingTechniqueSection({ technique }: { technique: SupportWritingTechnique }) {
  const imageUrl = resolveWritingTechniqueImage(technique)
  const fileUrl = resolveWritingTechniqueVideo(technique)
  const embedUrl = youtubeEmbedUrl(technique.url)
  const title = technique.title || 'Teknik penulisan'

  return (
    <section className="mt-10 max-w-[620px]">
      <p className="text-[11px] font-black uppercase tracking-[0.2em] text-brand">Panduan menulis mushaf</p>
      <h2 className="mt-2 text-2xl font-black tracking-[-0.03em] text-ink">{title}</h2>
      <img
        src={imageUrl}
        alt="Ilustrasi urutan menulis: mulai dari tubuh huruf, lanjut titik terakhir kharakat"
        loading="lazy"
        className="mt-4 aspect-[16/9] w-full rounded-3xl border border-black/[0.06] bg-gold-soft/30 object-cover"
      />
      <p className="mt-4 text-sm font-medium leading-6 text-ink/65">{technique.body}</p>
      {fileUrl ? (
        <figure className="mt-4 overflow-hidden rounded-3xl border border-black/[0.06] bg-white shadow-[0_24px_50px_-46px_rgba(17,17,17,0.5)]">
          <div className="aspect-video bg-ink">
            <video
              src={fileUrl}
              controls
              playsInline
              preload="metadata"
              className="h-full w-full object-contain"
            >
              Maaf, peramban Anda tidak mendukung pemutar video.
            </video>
          </div>
        </figure>
      ) : embedUrl ? (
        <div className="mt-4 aspect-video overflow-hidden rounded-3xl border border-black/[0.06] bg-ink">
          <iframe
            src={embedUrl}
            title={title}
            className="h-full w-full"
            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
            allowFullScreen
          />
        </div>
      ) : null}
    </section>
  )
}

function VideoTutorialSection({ videos }: { videos: SupportTutorialVideo[] }) {
  return (
    <section className="mt-10 max-w-[620px]">
      <p className="text-[11px] font-black uppercase tracking-[0.2em] text-brand">Video panduan</p>
      <h2 className="mt-2 text-2xl font-black tracking-[-0.03em] text-ink">Video tutorial</h2>
      {videos.length === 0 ? (
        <p className="mt-4 rounded-3xl border border-dashed border-black/15 bg-white/60 px-5 py-6 text-sm font-medium text-ink/60">
          Video tutorial sedang disiapkan. Pantau halaman ini.
        </p>
      ) : (
        <div className="mt-4 grid gap-4">
          {videos.map((video) => (
            <TutorialVideoCard key={`${video.title}-${video.url ?? video.video_url ?? ''}`} video={video} />
          ))}
        </div>
      )}
    </section>
  )
}

function TutorialVideoCard({ video }: { video: SupportTutorialVideo }) {
  const [isPlaying, setIsPlaying] = useState(false)
  const fileUrl = video.video_url?.trim() || null
  const embedUrl = youtubeEmbedUrl(video.url)
  const thumbnailUrl = youtubeThumbnailUrl(video.url)

  if (fileUrl) {
    return (
      <figure className="overflow-hidden rounded-3xl border border-black/[0.06] bg-white shadow-[0_24px_50px_-46px_rgba(17,17,17,0.5)]">
        <div className="aspect-video bg-ink">
          <video
            src={fileUrl}
            controls
            playsInline
            preload="metadata"
            className="h-full w-full object-contain"
          >
            Maaf, peramban Anda tidak mendukung pemutar video.
          </video>
        </div>
        <figcaption className="px-4 py-3">
          <span className="text-sm font-black leading-tight text-ink">{video.title}</span>
        </figcaption>
      </figure>
    )
  }

  return (
    <figure className="overflow-hidden rounded-3xl border border-black/[0.06] bg-white shadow-[0_24px_50px_-46px_rgba(17,17,17,0.5)]">
      <div className="relative aspect-video bg-ink">
        {isPlaying && embedUrl ? (
          <iframe
            src={embedUrl}
            title={video.title}
            className="absolute inset-0 h-full w-full"
            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
            allowFullScreen
          />
        ) : embedUrl && thumbnailUrl ? (
          <button
            type="button"
            onClick={() => setIsPlaying(true)}
            aria-label={`Putar video: ${video.title}`}
            className="group absolute inset-0"
          >
            <img src={thumbnailUrl} alt="" loading="lazy" className="h-full w-full object-cover" />
            <span className="absolute inset-0 flex items-center justify-center bg-ink/30 transition group-hover:bg-ink/45">
              <span
                aria-hidden="true"
                className="flex h-14 w-14 items-center justify-center rounded-full bg-brand text-lg text-white shadow-[0_18px_40px_-18px_rgba(0,0,0,0.8)]"
              >
                ▶
              </span>
            </span>
          </button>
        ) : (
          <a
            href={video.url ?? undefined}
            target="_blank"
            rel="noreferrer"
            className="flex h-full items-center justify-center px-5 text-sm font-black text-white underline"
          >
            Buka video di YouTube
          </a>
        )}
      </div>
      <figcaption className="flex items-start justify-between gap-3 px-4 py-3">
        <span className="text-sm font-black leading-tight text-ink">{video.title}</span>
        {video.url ? (
          <a
            href={video.url}
            target="_blank"
            rel="noreferrer"
            className="shrink-0 text-xs font-bold text-brand underline"
          >
            Buka di YouTube
          </a>
        ) : null}
      </figcaption>
    </figure>
  )
}
