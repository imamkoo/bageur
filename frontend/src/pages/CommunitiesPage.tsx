import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { AppNavbar } from '../components/AppNavbar'
import { getCommunities, type ApiCommunity, type ApiCommunityPeriod } from '../lib/api'
import { communitySelectorState } from '../lib/community-view.mjs'
import { editionLabels } from '../lib/editions'

const communityEditions = ['reguler', 'vip'] as const
type CommunityEdition = (typeof communityEditions)[number]

export function CommunitiesPage() {
  const [edition, setEdition] = useState<CommunityEdition>('reguler')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [communities, setCommunities] = useState<ApiCommunity[]>([])
  const [period, setPeriod] = useState<ApiCommunityPeriod | null>(null)
  const [meta, setMeta] = useState<{ current_page: number; last_page: number; per_page: number; total: number } | null>(null)
  const [isLoading, setIsLoading] = useState(true)
  const [errorMessage, setErrorMessage] = useState('')

  useEffect(() => {
    let active = true
    const controller = new AbortController()

    async function fetchData() {
      setIsLoading(true)
      setErrorMessage('')

      try {
        const response = await getCommunities({
          edition,
          search,
          page,
          signal: controller.signal,
        })

        if (!active) {
          return
        }

        setCommunities(response.data)
        setPeriod(response.period)
        setMeta(response.meta)
      } catch (error) {
        if (!active || (error instanceof DOMException && error.name === 'AbortError')) {
          return
        }

        setErrorMessage(error instanceof Error ? error.message : 'Data komunitas belum dapat dimuat.')
        setCommunities([])
        setPeriod(null)
        setMeta(null)
      } finally {
        if (active) {
          setIsLoading(false)
        }
      }
    }

    void fetchData()

    return () => {
      active = false
      controller.abort()
    }
  }, [edition, page, search])

  const { notice: periodNotice } = communitySelectorState({ period, isLoading })

  return (
    <>
      <AppNavbar />
      <main className="min-h-[calc(100vh-73px)] bg-cream px-5 py-10">
        <section className="mx-auto w-full max-w-[1080px]">
          <header className="rounded-[32px] bg-primary p-6 text-white shadow-[0_30px_80px_-52px_rgba(0,0,0,0.8)] sm:p-9">
            <p className="text-xs font-black uppercase tracking-[0.2em] text-white/70">Katalog Komunitas</p>
            <h1 className="mt-4 max-w-[720px] text-[40px] font-black leading-[0.94] tracking-[-0.06em] sm:text-[58px]">
              Progres mushaf tiap komunitas.
            </h1>
            <p className="mt-5 max-w-[640px] text-base font-medium leading-7 text-white/75">
              Angka di bawah hanya menghitung peserta dengan pembayaran lunas pada periode aktif, dipisahkan per
              edisi {editionLabels.reguler} dan {editionLabels.vip}.
            </p>
          </header>

          <div
            role="tablist"
            aria-label="Pilih edisi komunitas"
            className="mt-6 flex w-fit gap-1 rounded-full border border-black/10 bg-white p-1 shadow-[0_16px_50px_rgba(30,41,59,0.06)]"
          >
            {communityEditions.map((value) => (
              <button
                key={value}
                role="tab"
                type="button"
                aria-selected={edition === value}
                onClick={() => {
                  setEdition(value)
                  setPage(1)
                }}
                className={`rounded-full px-5 py-2.5 text-sm font-black transition ${
                  edition === value
                    ? 'bg-brand text-white shadow-[0_14px_32px_-16px_rgba(194,65,12,0.8)]'
                    : 'text-ink/70 hover:bg-black/5'
                }`}
              >
                {editionLabels[value]}
              </button>
            ))}
          </div>

          <div className="mt-5 grid gap-4 rounded-[28px] border border-black/10 bg-white p-5 shadow-[0_24px_90px_rgba(0,0,0,0.05)] sm:p-6">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <input
                type="search"
                value={search}
                placeholder="Cari nama komunitas..."
                onChange={(event) => {
                  setSearch(event.target.value)
                  setPage(1)
                }}
                className="w-full rounded-full border border-black/15 px-5 py-3 text-sm font-semibold outline-none transition focus:border-brand focus:ring-4 focus:ring-brand/10 sm:max-w-sm"
              />
              <p className="text-xs font-bold uppercase tracking-[0.14em] text-ink/60">
                {meta ? `${meta.total} komunitas` : 'Memuat katalog'}
              </p>
            </div>

            {periodNotice ? (
              <p className="rounded-2xl bg-amber-50 p-4 text-sm font-semibold text-amber-900">{periodNotice}</p>
            ) : null}

            {errorMessage ? (
              <p className="rounded-2xl bg-[#fff7ed] p-4 text-sm font-bold text-[#f59e0b]">{errorMessage}</p>
            ) : null}

            {isLoading ? (
              <p className="py-10 text-center text-sm font-semibold text-ink/60">Memuat komunitas...</p>
            ) : communities.length === 0 ? (
              <p className="py-10 text-center text-sm font-semibold text-ink/60">
                Belum ada komunitas aktif untuk edisi ini.
              </p>
            ) : (
              <ul className="grid gap-3 sm:grid-cols-2">
                {communities.map((community) => (
                  <li
                    key={community.id}
                    className="rounded-[22px] border border-black/8 bg-white p-5 shadow-[0_12px_34px_rgba(30,41,59,0.05)]"
                  >
                    <div className="flex items-start justify-between gap-3">
                      <div>
                        <p className="text-lg font-black leading-tight tracking-[-0.03em] text-ink">{community.name}</p>
                        <p className="mt-1 text-xs font-bold uppercase tracking-[0.12em] text-ink/55">
                          {community.base_district?.name ?? 'Kecamatan Induk'}
                        </p>
                      </div>
                      <span className="rounded-full bg-brand/10 px-3 py-1 text-xs font-black text-brand">
                        {community.success_count} lunas
                      </span>
                    </div>
                    <div className="mt-4 grid grid-cols-2 gap-2 text-center">
                      <div className="rounded-2xl bg-cream p-3">
                        <p className="text-2xl font-black text-ink">{community.full_mushafs}</p>
                        <p className="text-[10px] font-black uppercase tracking-[0.12em] text-ink/55">Mushaf penuh</p>
                      </div>
                      <div className="rounded-2xl bg-cream p-3">
                        <p className="text-2xl font-black text-ink">{community.remainder}</p>
                        <p className="text-[10px] font-black uppercase tracking-[0.12em] text-ink/55">Sisa antrean</p>
                      </div>
                    </div>
                  </li>
                ))}
              </ul>
            )}

            {meta && meta.last_page > 1 ? (
              <div className="flex items-center justify-between gap-3 border-t border-black/8 pt-4">
                <button
                  type="button"
                  disabled={page <= 1}
                  onClick={() => setPage((current) => Math.max(1, current - 1))}
                  className="rounded-full border border-black/15 px-4 py-2 text-sm font-bold text-ink transition hover:border-brand hover:text-brand disabled:cursor-not-allowed disabled:opacity-40"
                >
                  Sebelumnya
                </button>
                <p className="text-xs font-bold text-ink/60">
                  Halaman {meta.current_page} / {meta.last_page}
                </p>
                <button
                  type="button"
                  disabled={page >= meta.last_page}
                  onClick={() => setPage((current) => current + 1)}
                  className="rounded-full border border-black/15 px-4 py-2 text-sm font-bold text-ink transition hover:border-brand hover:text-brand disabled:cursor-not-allowed disabled:opacity-40"
                >
                  Berikutnya
                </button>
              </div>
            ) : null}
          </div>

          <p className="mt-6 text-center text-sm font-semibold text-ink/60">
            Ingin mendaftar sebagai komunitas?{' '}
            <Link to="/booking" className="font-black text-brand underline-offset-2 hover:underline">
              Buka halaman pendaftaran
            </Link>
          </p>
        </section>
      </main>
    </>
  )
}
