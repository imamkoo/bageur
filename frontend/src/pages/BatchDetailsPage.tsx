import { Link, useParams } from 'react-router-dom'
import { photos } from '../assets/projectAssets'
import { AppNavbar } from '../components/AppNavbar'
import { useHut500Data } from '../hooks/useHut500Data'
import { getBatchBadgeLabel, getBatchLocationLabel } from '../lib/batchDisplay'
import { formatRupiah } from '../lib/payment'
import type { Batch } from '../types/batch'

const statusConfig: Record<NonNullable<Batch['status']>, { label: string; description: string; tone: string }> = {
  available: {
    label: 'Tersedia',
    description: 'Gelombang ini siap dipilih peserta sesuai wilayah, jenjang, dan kuota tersisa.',
    tone: 'bg-[#f59e0b] text-white',
  },
  full: {
    label: 'Penuh',
    description: 'Kuota gelombang ini sudah terpenuhi. Pilih gelombang lain yang masih tersedia.',
    tone: 'bg-[#ea580c] text-white',
  },
  closed: {
    label: 'Ditutup',
    description: 'Pendaftaran gelombang ini sedang ditutup sementara.',
    tone: 'bg-[#fff7ed] text-[#f59e0b]',
  },
}

export function BatchDetailsPage() {
  const { slug } = useParams()
  const { batches, isLoading, error } = useHut500Data()
  const batch = batches.find((item) => item.slug === slug)

  if (!batch) {
    return (
      <>
        <AppNavbar />
        <main className="bg-[#f8fafc] px-5 py-8">
          <section className="mx-auto rounded-[38px] bg-white p-6 shadow-[0_24px_90px_rgba(0,0,0,0.06)] sm:p-8 lg:max-w-[900px] lg:p-10">
            <p className="text-sm font-black uppercase tracking-[0.16em] text-[#f59e0b]">Data gelombang</p>
            <h1 className="mt-4 text-[42px] font-black leading-[0.96] tracking-[-0.06em] text-[#1e293b] sm:text-[64px]">
              {isLoading ? 'Memuat data...' : error ? 'Data gelombang belum dapat dimuat.' : 'Data gelombang tidak ditemukan.'}
            </h1>
            <p className="mt-5 text-base font-medium leading-7 text-[#1e293b]/70">
              {error || 'Informasi gelombang ini belum tersedia atau tautan tidak valid. Silakan kembali ke daftar gelombang.'}
            </p>
          </section>
        </main>
      </>
    )
  }

  const remainingSlots = Math.max(batch.maxCapacity - batch.registrationsCount, 0)
  const status = batch.status ?? (batch.isFull ? 'full' : 'available')
  const config = statusConfig[status]
  const canRegister = status === 'available'

  return (
    <>
      <AppNavbar />
      <main className="bg-[#f8fafc] px-5 py-8">
        <section className="mx-auto grid w-full max-w-[1180px] gap-6 lg:grid-cols-[1.12fr_0.88fr] lg:items-start">
          <div className="grid gap-4 sm:grid-cols-2">
            {[batch.imageUrl, photos.batches[1], photos.batches[2], photos.batches[3]].map((image, index) => (
              <div key={`${image}-${index}`} className={index === 0 ? 'relative min-h-[360px] overflow-hidden rounded-[38px] bg-[#ea580c] sm:col-span-2' : 'relative min-h-[220px] overflow-hidden rounded-[30px] bg-[#ea580c]'}>
                <img src={image} className="absolute inset-0 h-full w-full object-cover opacity-90" alt={batch.name} />
              </div>
            ))}
          </div>

          <aside className="sticky top-[96px] flex flex-col gap-6 rounded-[38px] border border-black/10 bg-white p-6 shadow-[0_24px_90px_rgba(0,0,0,0.06)] sm:p-8">
            <p className={`w-fit rounded-full px-4 py-2 text-sm font-black ${config.tone}`}>{config.label}</p>
            <div>
              <p className="text-sm font-black uppercase tracking-[0.16em] text-[#f59e0b]">{getBatchBadgeLabel(batch)}</p>
              <h1 className="mt-4 text-[38px] font-black leading-[0.98] tracking-[-0.06em] text-[#1e293b] sm:text-[52px]">
                {isLoading ? 'Memuat data gelombang...' : batch.name}
              </h1>
              <p className="mt-5 text-base font-medium leading-7 text-[#1e293b]/70">
                {error ? 'Informasi status gelombang belum dapat diperbarui saat ini.' : config.description}
              </p>
            </div>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <Info label={batch.isGlobal ? 'Wilayah' : 'Kecamatan'} value={getBatchLocationLabel(batch)} />
              <Info label="Jenjang" value={batch.educationLevel || 'Umum'} />
              <Info label="Kuota" value={`${remainingSlots} tersisa`} />
              <Info label="Harga" value={formatRupiah(batch.basePrice)} />
            </div>
            {canRegister ? (
              <Link to="/booking" className="flex items-center justify-center rounded-full bg-[#f59e0b] px-6 py-4 font-black text-white transition hover:bg-[#9a3412]">
                Mulai Pendaftaran
              </Link>
            ) : (
              <Link to="/#batches" className="flex items-center justify-center rounded-full border border-black/10 bg-white px-6 py-4 font-black text-[#1e293b] transition hover:border-[#f59e0b] hover:text-[#f59e0b]">
                Lihat Gelombang Lain
              </Link>
            )}
          </aside>
        </section>
      </main>
    </>
  )
}

type InfoProps = {
  label: string
  value: string
}

function Info({ label, value }: InfoProps) {
  return (
    <div className="rounded-2xl bg-[#f8fafc] p-4">
      <p className="text-xs font-black uppercase tracking-[0.12em] text-[#1e293b]/70">{label}</p>
      <p className="mt-2 font-black text-[#1e293b]">{value}</p>
    </div>
  )
}
