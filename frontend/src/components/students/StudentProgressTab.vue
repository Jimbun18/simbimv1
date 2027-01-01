<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import api from '../../services/api'
import StudentProgressCardModal from './StudentProgressCardModal.vue'

const props = defineProps<{
  studentId: number | string
}>()

const loading = ref(false)
const summary = ref<any>(null)
const selectedCategory = ref('semua')
const showCardModal = ref(false)

const fetchSummary = async () => {
  if (!props.studentId) return
  loading.value = true
  try {
    const res = await api.get(`/progress/summary/${props.studentId}`)
    if (res.data?.success) {
      summary.value = res.data.data
    }
  } catch (err) {
    console.error('Gagal memuat catatan progres siswa:', err)
    summary.value = null
  } finally {
    loading.value = false
  }
}

watch(() => props.studentId, fetchSummary)
onMounted(fetchSummary)

const categoryMeta: Record<string, { label: string; color: string; bg: string; text: string }> = {
  tahfidz: { label: 'Tahfidz / Iqro', color: '#10b981', bg: 'bg-emerald-100', text: 'text-emerald-800' },
  sholat: { label: 'Sholat Dhuha', color: '#f59e0b', bg: 'bg-amber-100', text: 'text-amber-800' },
  akademik: { label: 'Akademik / Pagi', color: '#3b82f6', bg: 'bg-blue-100', text: 'text-blue-800' },
  karakter: { label: 'Karakter', color: '#8b5cf6', bg: 'bg-purple-100', text: 'text-purple-800' },
  ekskul: { label: 'Ekskul', color: '#06b6d4', bg: 'bg-cyan-100', text: 'text-cyan-800' },
  lainnya: { label: 'Lainnya', color: '#64748b', bg: 'bg-slate-200', text: 'text-slate-700' },
}

const getMeta = (cat: string) => categoryMeta[cat] || categoryMeta.lainnya

const categoryBars = computed(() => {
  const cats = summary.value?.categories || {}
  const list = Object.keys(cats).map(k => ({
    key: k,
    label: getMeta(k).label,
    color: getMeta(k).color,
    total: cats[k]?.total || 0,
  }))
  const max = Math.max(1, ...list.map(i => i.total))
  return list.map(i => ({ ...i, pct: Math.round((i.total / max) * 100) }))
})

const monthlyTrend = computed(() => summary.value?.monthly_trend || [])
const maxMonthly = computed(() => Math.max(1, ...monthlyTrend.value.map((m: any) => m.total || 0)))

const scorePoints = computed(() => {
  const items = summary.value?.score_trend || []
  if (items.length === 0) return []
  const w = 520
  const h = 150
  const padX = 28
  const padY = 18
  const innerW = w - padX * 2
  const innerH = h - padY * 2

  return items.map((item: any, idx: number) => {
    const x = items.length === 1 ? w / 2 : padX + (idx / (items.length - 1)) * innerW
    const y = padY + innerH - ((item.nilai_num || 0) / 100) * innerH
    return {
      ...item,
      x: Math.round(x * 10) / 10,
      y: Math.round(y * 10) / 10,
    }
  })
})

const scorePolyline = computed(() => scorePoints.value.map((p: any) => `${p.x},${p.y}`).join(' '))

const filteredRecords = computed(() => {
  const list = summary.value?.recent_records || []
  if (selectedCategory.value === 'semua') return list
  return list.filter((r: any) => r.kategori === selectedCategory.value)
})

const catCount = (cat: string) => summary.value?.categories?.[cat]?.total || 0
</script>

<template>
  <div class="space-y-5">
    <div v-if="loading" class="py-12 text-center text-slate-400">
      Memuat grafik & catatan progres siswa...
    </div>

    <template v-else-if="summary">
      <!-- Action Bar -->
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="text-xs text-slate-500">
          Rekap otomatis dari Jurnal Harian Guru (Tahfidz, Calistung, Sholat Dhuha, dan Ulangan Harian).
        </div>
        <button
          type="button"
          @click="showCardModal = true"
          class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs cursor-pointer flex items-center gap-1.5"
        >
          <span>🖨️ Cetak Kartu Progres</span>
        </button>
      </div>

      <!-- KPI Cards -->
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70">
          <div class="text-[10.5px] font-bold text-slate-500 uppercase">Total Catatan</div>
          <div class="text-2xl font-black text-slate-900 mt-1">{{ summary.total_capaian }}</div>
        </div>
        <div class="p-4 rounded-2xl border border-emerald-200 bg-emerald-50/60">
          <div class="text-[10.5px] font-bold text-emerald-700 uppercase">Tahfidz / Iqro</div>
          <div class="text-2xl font-black text-emerald-800 mt-1">{{ catCount('tahfidz') }}</div>
        </div>
        <div class="p-4 rounded-2xl border border-amber-200 bg-amber-50/60">
          <div class="text-[10.5px] font-bold text-amber-700 uppercase">Sholat Dhuha</div>
          <div class="text-2xl font-black text-amber-800 mt-1">{{ catCount('sholat') }}</div>
        </div>
        <div class="p-4 rounded-2xl border border-blue-200 bg-blue-50/60">
          <div class="text-[10.5px] font-bold text-blue-700 uppercase">Rata-rata Nilai</div>
          <div class="text-2xl font-black text-blue-800 mt-1">
            {{ summary.avg_score !== null ? summary.avg_score : '—' }}
          </div>
        </div>
      </div>

      <!-- Charts Row -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Chart 1: Grafik Tren Nilai -->
        <div class="p-4 rounded-2xl border border-slate-200 bg-white space-y-2">
          <div class="flex items-center justify-between">
            <h4 class="text-xs font-bold text-slate-800">Grafik Perkembangan Nilai</h4>
            <span class="text-[10px] text-slate-400">Skala 0–100 (otomatis dari angka / huruf)</span>
          </div>
          <div v-if="scorePoints.length === 0" class="h-36 flex items-center justify-center text-slate-400 italic bg-slate-50 rounded-xl">
            Belum ada catatan progres bernilai.
          </div>
          <svg v-else viewBox="0 0 520 150" class="w-full h-40">
            <!-- Horizontal grid lines -->
            <line v-for="g in [0, 25, 50, 75, 100]" :key="g"
              x1="28" x2="492"
              :y1="18 + 114 - (g / 100) * 114"
              :y2="18 + 114 - (g / 100) * 114"
              stroke="#e2e8f0" stroke-dasharray="3 3" stroke-width="1"
            />
            <text v-for="g in [0, 50, 100]" :key="`lbl-${g}`"
              x="22" :y="22 + 114 - (g / 100) * 114"
              text-anchor="end" font-size="9" fill="#94a3b8"
            >{{ g }}</text>

            <!-- Line -->
            <polyline
              v-if="scorePoints.length > 1"
              fill="none"
              stroke="#10b981"
              stroke-width="2.5"
              stroke-linecap="round"
              stroke-linejoin="round"
              :points="scorePolyline"
            />

            <!-- Data dots with native hover tooltip -->
            <g v-for="(p, i) in scorePoints" :key="i">
              <circle :cx="p.x" :cy="p.y" r="4.5" :fill="getMeta(p.kategori).color" stroke="#ffffff" stroke-width="1.5">
                <title>{{ p.tanggal }} • {{ getMeta(p.kategori).label }}: {{ p.capaian }} (Nilai: {{ p.nilai_raw }})</title>
              </circle>
            </g>
          </svg>
        </div>

        <!-- Chart 2: Grafik Jumlah Catatan 6 Bulan Terakhir -->
        <div class="p-4 rounded-2xl border border-slate-200 bg-white space-y-2">
          <div class="flex items-center justify-between">
            <h4 class="text-xs font-bold text-slate-800">Aktivitas Catatan (6 Bulan Terakhir)</h4>
            <span class="text-[10px] text-slate-400">Jumlah capaian per bulan</span>
          </div>
          <div class="h-40 flex items-end justify-between gap-2 pt-4 px-2">
            <div v-for="m in monthlyTrend" :key="m.periode" class="flex-1 flex flex-col items-center gap-1.5">
              <span class="text-[10px] font-bold text-slate-700">{{ m.total }}</span>
              <div class="w-full bg-slate-100 rounded-t-lg h-24 flex items-end overflow-hidden">
                <div
                  class="w-full bg-emerald-500 rounded-t-lg transition-all duration-300"
                  :style="{ height: `${m.total ? Math.max(10, Math.round((m.total / maxMonthly) * 100)) : 0}%` }"
                  :title="`${m.label}: ${m.total} catatan (Tahfidz ${m.tahfidz}, Sholat ${m.sholat}, Akademik ${m.akademik})`"
                />
              </div>
              <span class="text-[9.5px] text-slate-500 font-medium whitespace-nowrap">{{ m.label.split(' ')[0] }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Category Distribution Bars -->
      <div v-if="categoryBars.length > 0" class="p-4 rounded-2xl border border-slate-200 bg-white space-y-2.5">
        <h4 class="text-xs font-bold text-slate-800">Sebaran Kategori Progres</h4>
        <div class="space-y-2">
          <div v-for="b in categoryBars" :key="b.key" class="flex items-center gap-3">
            <span class="w-28 text-[11px] font-semibold text-slate-600 truncate">{{ b.label }}</span>
            <div class="flex-1 h-2.5 bg-slate-100 rounded-full overflow-hidden">
              <div class="h-full rounded-full" :style="{ width: `${b.pct}%`, backgroundColor: b.color }" />
            </div>
            <span class="w-8 text-right font-mono text-[11px] font-bold text-slate-700">{{ b.total }}</span>
          </div>
        </div>
      </div>

      <!-- History List with Category Filter -->
      <div class="p-4 rounded-2xl border border-slate-200 bg-white space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h4 class="text-xs font-bold text-slate-800">Riwayat Catatan Progres</h4>
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="cat in ['semua', 'tahfidz', 'sholat', 'akademik', 'karakter']"
              :key="cat"
              @click="selectedCategory = cat"
              :class="selectedCategory === cat ? 'bg-slate-800 text-white font-bold' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 font-medium'"
              class="px-2.5 py-1 rounded-lg text-[10.5px] capitalize cursor-pointer"
            >
              {{ cat === 'semua' ? 'Semua' : getMeta(cat).label }}
            </button>
          </div>
        </div>

        <div v-if="filteredRecords.length === 0" class="py-8 text-center text-slate-400 italic">
          Belum ada catatan progres pada kategori ini.
        </div>

        <div v-else class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
          <div v-for="r in filteredRecords" :key="r.id" class="py-2.5 flex items-start justify-between gap-3">
            <div class="space-y-0.5 min-w-0">
              <div class="flex flex-wrap items-center gap-1.5">
                <span :class="[getMeta(r.kategori).bg, getMeta(r.kategori).text]" class="px-2 py-0.5 rounded text-[10px] font-bold uppercase">
                  {{ getMeta(r.kategori).label }}
                </span>
                <span class="font-bold text-slate-800 text-xs">{{ r.capaian }}</span>
              </div>
              <p v-if="r.catatan" class="text-[11px] text-slate-500">{{ r.catatan }}</p>
              <div class="text-[10px] text-slate-400">
                {{ String(r.tanggal).slice(0, 10) }}
                <span v-if="r.teacher?.nama_lengkap"> • Oleh {{ r.teacher.nama_lengkap }}</span>
              </div>
            </div>
            <span v-if="r.nilai" class="shrink-0 px-2.5 py-1 rounded-lg bg-slate-100 font-mono font-bold text-slate-800 text-xs">
              {{ r.nilai }}
            </span>
          </div>
        </div>
      </div>
    </template>

    <div v-else class="py-10 text-center text-slate-400">
      Data progres siswa belum tersedia.
    </div>

    <StudentProgressCardModal
      :open="showCardModal"
      :student-id="studentId"
      @close="showCardModal = false"
    />
  </div>
</template>
