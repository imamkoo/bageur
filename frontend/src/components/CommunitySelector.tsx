import { useEffect, useState } from 'react'
import {
  createCommunity,
  getCommunities,
  type ApiCommunity,
  type ApiCommunityPeriod,
} from '../lib/api'
import { communityProgress, communitySelectorState } from '../lib/community-view.mjs'

type CommunitySelectorProps = {
  edition: string
  selectedCommunityId?: number | null
  districtId?: string | number | null
  districtName?: string | null
  onSelect: (community: ApiCommunity | null, period: ApiCommunityPeriod | null) => void
  disabled?: boolean
  error?: string
}

export function CommunitySelector({
  edition,
  selectedCommunityId,
  districtId,
  districtName,
  onSelect,
  disabled,
  error,
}: CommunitySelectorProps) {
  const [search, setSearch] = useState('')
  const [communities, setCommunities] = useState<ApiCommunity[]>([])
  const [activePeriod, setActivePeriod] = useState<ApiCommunityPeriod | null>(null)
  const [isLoading, setIsLoading] = useState(false)
  const [fetchError, setFetchError] = useState<string | null>(null)
  const [isCreateOpen, setIsCreateOpen] = useState(false)
  const [newCommunityName, setNewCommunityName] = useState('')
  const [isCreating, setIsCreating] = useState(false)
  const [createError, setCreateError] = useState('')

  useEffect(() => {
    let ignore = false
    const controller = new AbortController()

    async function load() {
      setIsLoading(true)
      setFetchError(null)
      try {
        const response = await getCommunities({
          edition,
          search,
          signal: controller.signal,
        })
        if (!ignore) {
          setCommunities(response.data)
          setActivePeriod(response.period)
        }
      } catch (err) {
        if (!ignore && !(err instanceof DOMException && err.name === 'AbortError')) {
          setFetchError('Katalog komunitas belum dapat dimuat saat ini.')
        }
      } finally {
        if (!ignore) {
          setIsLoading(false)
        }
      }
    }

    const timer = setTimeout(load, 250)
    return () => {
      ignore = true
      clearTimeout(timer)
      controller.abort()
    }
  }, [edition, search])

  const selectedCommunity = communities.find((item) => item.id === selectedCommunityId) ?? null
  const { isPeriodOpen, notice: periodNotice } = communitySelectorState({ period: activePeriod, isLoading })

  async function handleCreateCommunity() {
    const name = newCommunityName.trim()

    if (!districtId) {
      setCreateError('Pilih kecamatan aktif terlebih dahulu.')
      return
    }

    if (name === '') {
      setCreateError('Nama komunitas wajib diisi.')
      return
    }

    setIsCreating(true)
    setCreateError('')

    try {
      const response = await createCommunity({ name, base_district_id: Number(districtId) })
      const created: ApiCommunity = {
        id: response.data.id,
        name: response.data.name,
        base_district: response.data.base_district,
        success_count: 0,
        full_mushafs: 0,
        remainder: 0,
        period_id: activePeriod?.id ?? null,
        period_state: activePeriod?.status ?? 'unavailable',
      }

      setCommunities((current) => [created, ...current.filter((item) => item.id !== created.id)])
      setNewCommunityName('')
      setIsCreateOpen(false)
      onSelect(created, activePeriod)
    } catch (err) {
      setCreateError(err instanceof Error ? err.message : 'Komunitas belum dapat dibuat.')
    } finally {
      setIsCreating(false)
    }
  }

  return (
    <div className="space-y-3">
      <div className="flex items-center justify-between gap-2">
        <label htmlFor="community-search" className="text-xs font-semibold uppercase tracking-wider text-neutral-600">
          Pilih Komunitas
        </label>
        {activePeriod && (
          <span
            className={`rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${
              isPeriodOpen ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'
            }`}
          >
            {activePeriod.name} ({activePeriod.status})
          </span>
        )}
      </div>

      <input
        id="community-search"
        type="search"
        value={search}
        disabled={disabled}
        placeholder="Cari nama komunitas..."
        onChange={(event) => setSearch(event.target.value)}
        className="w-full rounded-2xl border border-neutral-300 bg-white px-4 py-3 text-sm font-medium text-neutral-900 placeholder:text-neutral-400 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10 disabled:cursor-not-allowed disabled:bg-neutral-100"
      />

      {fetchError && (
        <p className="text-xs text-rose-600" role="alert">
          {fetchError}
        </p>
      )}

      {error && !fetchError && (
        <p className="text-xs text-rose-600" role="alert">
          {error}
        </p>
      )}

      {isLoading && <p className="text-xs text-neutral-500">Memuat komunitas...</p>}

      {!isLoading && communities.length === 0 && !fetchError && (
        <p className="rounded-xl border border-dashed border-neutral-200 p-4 text-center text-xs text-neutral-500">
          Komunitas belum ditemukan.
        </p>
      )}

      <div className="grid max-h-56 grid-cols-1 gap-2 overflow-y-auto pr-1">
        {communities.map((community) => {
          const isSelected = community.id === selectedCommunityId
          const progress =
            typeof community.full_mushafs === 'number' && typeof community.remainder === 'number'
              ? { fullMushafs: community.full_mushafs, remainder: community.remainder }
              : communityProgress(community.success_count)

          return (
            <button
              key={community.id}
              type="button"
              disabled={disabled || !isPeriodOpen}
              onClick={() => onSelect(community, activePeriod)}
              className={`flex flex-col gap-1 rounded-xl border p-3 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand ${
                isSelected
                  ? 'border-brand bg-brand/5 ring-1 ring-brand'
                  : 'border-neutral-200 bg-white hover:border-neutral-300'
              } ${disabled || !isPeriodOpen ? 'cursor-not-allowed opacity-60' : 'cursor-pointer'}`}
            >
              <div className="flex items-start justify-between gap-2">
                <span className="text-sm font-bold text-neutral-900">{community.name}</span>
                <span className="text-[11px] font-semibold text-neutral-500">
                  {community.base_district?.name ?? 'Kecamatan Induk'}
                </span>
              </div>
              <div className="flex items-center gap-3 text-xs text-neutral-600">
                <span>{community.success_count} peserta lunas</span>
                <span>•</span>
                <span>
                  {progress.fullMushafs > 0 ? `${progress.fullMushafs} mushaf penuh` : 'Belum ada mushaf penuh'}
                </span>
                {progress.remainder > 0 && (
                  <>
                    <span>•</span>
                    <span className="text-neutral-500">Sisa antrean: {progress.remainder}</span>
                  </>
                )}
              </div>
            </button>
          )
        })}
      </div>

      <div className="rounded-xl border border-dashed border-neutral-300 bg-neutral-50/70 p-3">
        {isCreateOpen ? (
          <div className="space-y-2">
            <p className="text-xs font-semibold text-neutral-700">
              Komunitas baru {districtName ? `di ${districtName}` : ''}
            </p>
            <input
              type="text"
              value={newCommunityName}
              disabled={disabled || isCreating || !isPeriodOpen}
              placeholder="Nama komunitas"
              maxLength={160}
              onChange={(event) => setNewCommunityName(event.target.value)}
              className="w-full rounded-xl border border-neutral-300 bg-white px-3 py-2 text-sm font-medium text-neutral-900 placeholder:text-neutral-400 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10 disabled:cursor-not-allowed disabled:bg-neutral-100"
            />
            {!districtId && <p className="text-xs text-amber-700">Pilih kecamatan aktif terlebih dahulu.</p>}
            {createError && (
              <p className="text-xs text-rose-600" role="alert">
                {createError}
              </p>
            )}
            <div className="flex flex-wrap gap-2">
              <button
                type="button"
                disabled={disabled || isCreating || !isPeriodOpen || !districtId}
                onClick={() => void handleCreateCommunity()}
                className="rounded-lg bg-brand px-3 py-2 text-xs font-bold text-white transition hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-60"
              >
                {isCreating ? 'Mendaftarkan...' : 'Daftarkan & pilih'}
              </button>
              <button
                type="button"
                disabled={isCreating}
                onClick={() => {
                  setIsCreateOpen(false)
                  setCreateError('')
                }}
                className="rounded-lg border border-neutral-300 px-3 py-2 text-xs font-bold text-neutral-700 transition hover:border-neutral-400"
              >
                Batal
              </button>
            </div>
          </div>
        ) : (
          <button
            type="button"
            disabled={disabled || !isPeriodOpen}
            onClick={() => setIsCreateOpen(true)}
            className="text-xs font-bold text-brand underline-offset-2 hover:underline disabled:cursor-not-allowed disabled:text-neutral-400"
          >
            Komunitas belum terdaftar? Daftarkan komunitas baru
          </button>
        )}
      </div>

      {periodNotice && <p className="rounded-xl bg-amber-50 p-2.5 text-xs text-amber-800">{periodNotice}</p>}

      {selectedCommunity && isPeriodOpen && (
        <div className="rounded-xl bg-emerald-50 p-3 text-xs text-emerald-800">
          Dipilih: <strong>{selectedCommunity.name}</strong> ({selectedCommunity.base_district?.name}).
        </div>
      )}
    </div>
  )
}
