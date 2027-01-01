<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import api from '../../services/api'
import { showError } from '../../services/swal'
import kopResmi from '../../assets/kop-resmi.png'

const props = defineProps<{
  open: boolean
  studentId: number | string
}>()

const emit = defineEmits<{
  (e: 'close'): void
}>()

const loading = ref(false)
const card = ref<any>(null)

const now = new Date()
const selectedMonth = ref(now.getMonth() + 1)
const selectedYear = ref(now.getFullYear())
const periodMode = ref<'month' | 'custom'>('month')
const customStart = ref('')
const customEnd = ref('')
const paperSize = ref<'A4' | 'A5'>('A4')
const showObservations = ref(false)
const showKepsekSignature = ref(false)

const months = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
]

const fetchCard = async () => {
  if (!props.studentId) return
  loading.value = true
  try {
    const params: any = {}
    if (periodMode.value === 'custom' && customStart.value && customEnd.value) {
      params.start_date = customStart.value
      params.end_date = customEnd.value
    } else {
      params.bulan = selectedMonth.value
      params.tahun = selectedYear.value
    }
    const res = await api.get(`/progress/card/${props.studentId}`, { params })
    if (res.data?.success) {
      card.value = res.data.data
    }
  } catch (err: any) {
    showError('Gagal Memuat Kartu Progres', err)
  } finally {
    loading.value = false
  }
}

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) fetchCard()
  }
)

const scorePoints = computed(() => {
  const items = card.value?.score_trend || []
  if (!items.length) return []
  const w = 520
  const h = 110
  const padX = 28
  const padY = 14
  const innerW = w - padX * 2
  const innerH = h - padY * 2
  return items.map((item: any, idx: number) => ({
    ...item,
    x: items.length === 1 ? w / 2 : padX + (idx / (items.length - 1)) * innerW,
    y: padY + innerH - ((item.nilai_num || 0) / 100) * innerH,
  }))
})

const scorePolyline = computed(() => scorePoints.value.map((p: any) => `${p.x},${p.y}`).join(' '))

const catColor = (cat: string) => {
  if (cat === 'tahfidz') return '#10b981'
  if (cat === 'sholat') return '#f59e0b'
  if (cat === 'akademik') return '#3b82f6'
  return '#64748b'
}

const jenisLabel = (jenis: string) => {
  const map: Record<string, string> = {
    iqro_tahfidz: 'Iqro & Tahfidz',
    alquran_tahfidz: "Al-Qur'an & Tahfidz",
    calistung_matrikulasi: 'Calistung Matrikulasi',
    calistung_akselerasi: 'Calistung Akselerasi',
  }
  return map[jenis] || jenis
}

const printDateText = computed(() =>
  new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
)

const doPrint = () => {
  window.print()
}
</script>

<template>
  <div
    v-if="open"
    class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs overflow-y-auto p-3 sm:p-6 progress-card-overlay"
    @click.self="emit('close')"
  >
    <div class="max-w-4xl mx-auto space-y-3">
      <!-- Toolbar Kontrol (Tidak ikut tercetak) -->
      <div class="no-print bg-white rounded-2xl shadow-lg border border-slate-200 p-4 flex flex-col gap-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-sm font-bold text-slate-900">Kartu Progres Perkembangan Murid</h3>
            <p class="text-[11px] text-slate-500">Preview cetak otomatis dari Jurnal Harian Guru, Presensi, dan Kelompok Tahfidz/Calistung.</p>
          </div>
          <div class="flex items-center gap-2">
            <button
              @click="doPrint"
              :disabled="loading || !card"
              class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
            >
              🖨️ Cetak / Simpan PDF
            </button>
            <button
              @click="emit('close')"
              class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer"
            >
              Tutup
            </button>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 text-xs border-t border-slate-100 pt-3">
          <select v-model="periodMode" @change="fetchCard" class="px-2.5 py-1.5 border border-slate-200 rounded-lg bg-white font-semibold">
            <option value="month">Per Bulan</option>
            <option value="custom">Rentang Tanggal</option>
          </select>

          <template v-if="periodMode === 'month'">
            <select v-model.number="selectedMonth" @change="fetchCard" class="px-2.5 py-1.5 border border-slate-200 rounded-lg bg-white">
              <option v-for="(m, i) in months" :key="m" :value="i + 1">{{ m }}</option>
            </select>
            <input v-model.number="selectedYear" @change="fetchCard" type="number" class="w-20 px-2.5 py-1.5 border border-slate-200 rounded-lg" />
          </template>
          <template v-else>
            <input v-model="customStart" type="date" class="px-2.5 py-1.5 border border-slate-200 rounded-lg" />
            <span>s/d</span>
            <input v-model="customEnd" type="date" class="px-2.5 py-1.5 border border-slate-200 rounded-lg" />
            <button @click="fetchCard" class="px-3 py-1.5 rounded-lg bg-slate-800 text-white font-semibold cursor-pointer">Terapkan</button>
          </template>

          <select v-model="paperSize" class="px-2.5 py-1.5 border border-slate-200 rounded-lg bg-white font-semibold ml-auto">
            <option value="A4">Ukuran A4</option>
            <option value="A5">Ukuran A5</option>
          </select>

          <label class="inline-flex items-center gap-1.5 text-slate-700 cursor-pointer">
            <input type="checkbox" v-model="showObservations" class="rounded border-slate-300 text-emerald-600" />
            <span>Tampilkan Catatan Observasi</span>
          </label>
          <label class="inline-flex items-center gap-1.5 text-slate-700 cursor-pointer">
            <input type="checkbox" v-model="showKepsekSignature" class="rounded border-slate-300 text-emerald-600" />
            <span>TTD Kepsek</span>
          </label>
        </div>
      </div>

      <!-- AREA CETAK KARTU -->
      <div
        class="print-card-sheet bg-white rounded-2xl shadow-xl border border-slate-200 mx-auto text-slate-900"
        :class="paperSize === 'A5' ? 'max-w-[148mm] p-4 text-[10px]' : 'max-w-[210mm] p-6 sm:p-8 text-xs'"
      >
        <div v-if="loading" class="py-16 text-center text-slate-400">Menyiapkan kartu progres murid...</div>

        <template v-else-if="card">
          <!-- Kop Resmi -->
          <div class="border-b-2 border-emerald-800 pb-3 mb-4 text-center">
            <img :src="kopResmi" alt="Kop Resmi" class="w-full max-h-24 object-contain mx-auto" />
            <h1 class="text-sm sm:text-base font-black uppercase tracking-wider text-emerald-900 mt-2">
              KARTU PROGRES PERKEMBANGAN MURID
            </h1>
            <p class="text-[11px] font-semibold text-slate-600">
              Periode: {{ card.periode.label }}
              <span v-if="card.academic_year"> • TA {{ card.academic_year }}</span>
              <span v-if="card.semester"> ({{ card.semester }})</span>
            </p>
          </div>

          <!-- Identitas Murid -->
          <div class="grid grid-cols-2 gap-x-6 gap-y-1 bg-slate-50 border border-slate-200 rounded-xl p-3 mb-4 text-[11px]">
            <div><span class="text-slate-500">Nama Murid:</span> <strong>{{ card.student.nama_lengkap }}</strong></div>
            <div><span class="text-slate-500">Kelas:</span> <strong>{{ card.student.kelas || '-' }}</strong></div>
            <div><span class="text-slate-500">NIS / NISN:</span> <strong>{{ card.student.nis || '-' }} / {{ card.student.nisn || '-' }}</strong></div>
            <div><span class="text-slate-500">Wali Kelas:</span> <strong>{{ card.student.wali_kelas || '-' }}</strong></div>
            <div v-if="card.groups?.length" class="col-span-2 pt-1 mt-1 border-t border-slate-200 flex flex-wrap gap-1.5">
              <span
                v-for="g in card.groups"
                :key="g.id"
                class="px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-900 text-[10px] font-semibold"
              >
                {{ jenisLabel(g.jenis) }}: {{ g.nama }}<span v-if="g.pembimbing"> ({{ g.pembimbing }})</span>
              </span>
            </div>
          </div>

          <!-- Ringkasan 4 KPI -->
          <div class="grid grid-cols-4 gap-2 mb-4">
            <div class="border border-slate-200 rounded-xl p-2.5 text-center">
              <div class="text-[9.5px] font-bold uppercase text-slate-500">Total Catatan</div>
              <div class="text-lg font-black text-slate-900">{{ card.summary.total_catatan }}</div>
            </div>
            <div class="border border-emerald-200 bg-emerald-50/50 rounded-xl p-2.5 text-center">
              <div class="text-[9.5px] font-bold uppercase text-emerald-700">Rata-rata Nilai</div>
              <div class="text-lg font-black text-emerald-800">{{ card.summary.avg_score ?? '—' }}</div>
            </div>
            <div class="border border-blue-200 bg-blue-50/50 rounded-xl p-2.5 text-center">
              <div class="text-[9.5px] font-bold uppercase text-blue-700">Kehadiran</div>
              <div class="text-lg font-black text-blue-800">{{ card.attendance.persentase }}%</div>
            </div>
            <div class="border border-amber-200 bg-amber-50/50 rounded-xl p-2.5 text-center">
              <div class="text-[9.5px] font-bold uppercase text-amber-700">S / I / A</div>
              <div class="text-sm font-black text-amber-800 mt-1">
                {{ card.attendance.sakit }} / {{ card.attendance.izin }} / {{ card.attendance.alpa }}
              </div>
            </div>
          </div>

          <!-- Grafik Garis Nilai -->
          <div v-if="scorePoints.length > 0" class="border border-slate-200 rounded-xl p-3 mb-4">
            <div class="text-[10.5px] font-bold text-slate-700 mb-1">Grafik Tren Nilai Periode Ini (Skala 0–100)</div>
            <svg viewBox="0 0 520 110" class="w-full h-24">
              <line v-for="g in [0, 50, 100]" :key="g"
                x1="28" x2="492"
                :y1="14 + 82 - (g / 100) * 82"
                :y2="14 + 82 - (g / 100) * 82"
                stroke="#e2e8f0" stroke-dasharray="3 3" stroke-width="1"
              />
              <text v-for="g in [0, 50, 100]" :key="`t-${g}`"
                x="22" :y="17 + 82 - (g / 100) * 82"
                text-anchor="end" font-size="8.5" fill="#64748b"
              >{{ g }}</text>
              <polyline
                v-if="scorePoints.length > 1"
                fill="none"
                stroke="#059669"
                stroke-width="2"
                stroke-linejoin="round"
                stroke-linecap="round"
                :points="scorePolyline"
              />
              <circle
                v-for="(p, i) in scorePoints"
                :key="i"
                :cx="p.x" :cy="p.y" r="3.5"
                :fill="catColor(p.kategori)"
                stroke="#fff" stroke-width="1"
              />
            </svg>
          </div>

          <!-- Bagian Tahfidz & Iqro -->
          <div v-if="card.sections.tahfidz?.length" class="mb-3.5">
            <h4 class="text-[11px] font-black uppercase text-emerald-800 border-b border-emerald-200 pb-1 mb-1.5">
              A. Perkembangan Tahfidz & Iqro
            </h4>
            <table class="w-full border-collapse border border-slate-200 text-[10.5px]">
              <thead class="bg-emerald-50 text-emerald-900">
                <tr>
                  <th class="border border-slate-200 px-2 py-1 text-left w-22">Tanggal</th>
                  <th class="border border-slate-200 px-2 py-1 text-left">Capaian (Surat / Jilid / Ayat)</th>
                  <th class="border border-slate-200 px-2 py-1 text-center w-14">Nilai</th>
                  <th class="border border-slate-200 px-2 py-1 text-left">Catatan</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in card.sections.tahfidz" :key="r.id">
                  <td class="border border-slate-200 px-2 py-1 font-mono">{{ String(r.tanggal).slice(0, 10) }}</td>
                  <td class="border border-slate-200 px-2 py-1 font-semibold">{{ r.capaian }}</td>
                  <td class="border border-slate-200 px-2 py-1 text-center font-mono font-bold">{{ r.nilai || '-' }}</td>
                  <td class="border border-slate-200 px-2 py-1 text-slate-600">{{ r.catatan || '-' }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Bagian Calistung & UH -->
          <div v-if="card.sections.akademik?.length" class="mb-3.5">
            <h4 class="text-[11px] font-black uppercase text-blue-800 border-b border-blue-200 pb-1 mb-1.5">
              B. Calistung (Matrikulasi / Akselerasi) & Ulangan Harian
            </h4>
            <table class="w-full border-collapse border border-slate-200 text-[10.5px]">
              <thead class="bg-blue-50 text-blue-900">
                <tr>
                  <th class="border border-slate-200 px-2 py-1 text-left w-22">Tanggal</th>
                  <th class="border border-slate-200 px-2 py-1 text-left">Materi / Capaian</th>
                  <th class="border border-slate-200 px-2 py-1 text-center w-14">Nilai</th>
                  <th class="border border-slate-200 px-2 py-1 text-left">Catatan</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in card.sections.akademik" :key="r.id">
                  <td class="border border-slate-200 px-2 py-1 font-mono">{{ String(r.tanggal).slice(0, 10) }}</td>
                  <td class="border border-slate-200 px-2 py-1 font-semibold">{{ r.capaian }}</td>
                  <td class="border border-slate-200 px-2 py-1 text-center font-mono font-bold">{{ r.nilai || '-' }}</td>
                  <td class="border border-slate-200 px-2 py-1 text-slate-600">{{ r.catatan || '-' }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Bagian Sholat Dhuha -->
          <div v-if="card.sections.sholat?.length" class="mb-3.5">
            <h4 class="text-[11px] font-black uppercase text-amber-800 border-b border-amber-200 pb-1 mb-1.5">
              C. Pembiasaan Sholat Dhuha
            </h4>
            <table class="w-full border-collapse border border-slate-200 text-[10.5px]">
              <thead class="bg-amber-50 text-amber-900">
                <tr>
                  <th class="border border-slate-200 px-2 py-1 text-left w-22">Tanggal</th>
                  <th class="border border-slate-200 px-2 py-1 text-left">Progres</th>
                  <th class="border border-slate-200 px-2 py-1 text-center w-14">Nilai</th>
                  <th class="border border-slate-200 px-2 py-1 text-left">Catatan</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in card.sections.sholat" :key="r.id">
                  <td class="border border-slate-200 px-2 py-1 font-mono">{{ String(r.tanggal).slice(0, 10) }}</td>
                  <td class="border border-slate-200 px-2 py-1 font-semibold">{{ r.capaian }}</td>
                  <td class="border border-slate-200 px-2 py-1 text-center font-mono font-bold">{{ r.nilai || '-' }}</td>
                  <td class="border border-slate-200 px-2 py-1 text-slate-600">{{ r.catatan || '-' }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Observasi ABC (Default Tersembunyi!) -->
          <div v-if="showObservations && card.observations?.length" class="mb-3.5">
            <h4 class="text-[11px] font-black uppercase text-indigo-800 border-b border-indigo-200 pb-1 mb-1.5">
              D. Catatan Observasi Perkembangan
            </h4>
            <ul class="space-y-1 text-[10.5px] text-slate-700">
              <li v-for="obs in card.observations" :key="obs.id" class="border-b border-slate-100 pb-1">
                <strong class="font-mono">{{ String(obs.tanggal).slice(0, 10) }}:</strong> {{ obs.perilaku_diamati }}
                <span v-if="obs.catatan_wali_kelas" class="italic text-slate-500"> ({{ obs.catatan_wali_kelas }})</span>
              </li>
            </ul>
          </div>

          <div v-if="card.summary.total_catatan === 0" class="py-8 text-center text-slate-400 italic border border-dashed border-slate-200 rounded-xl mb-4">
            Belum ada catatan progres pada periode {{ card.periode.label }}.
          </div>

          <!-- Tanda Tangan -->
          <div class="mt-6 pt-3 grid gap-4 text-center text-[11px]" :class="showKepsekSignature ? 'grid-cols-3' : 'grid-cols-2'">
            <div>
              <div class="text-slate-500">Mengetahui,</div>
              <div class="font-bold">Orang Tua / Wali Murid</div>
              <div class="h-14"></div>
              <div class="border-b border-slate-400 w-36 mx-auto"></div>
            </div>
            <div v-if="showKepsekSignature">
              <div class="text-slate-500">Mengetahui,</div>
              <div class="font-bold">Kepala Sekolah</div>
              <div class="h-14"></div>
              <div class="border-b border-slate-400 w-36 mx-auto"></div>
            </div>
            <div>
              <div class="text-slate-500">Purwokerto, {{ printDateText }}</div>
              <div class="font-bold">Wali Kelas / Pembimbing</div>
              <div class="h-14"></div>
              <div class="font-bold underline">{{ card.student.wali_kelas || '____________________' }}</div>
              <div v-if="card.student.wali_kelas_nip" class="text-[9.5px] text-slate-500">NIP. {{ card.student.wali_kelas_nip }}</div>
            </div>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<style scoped>
@media print {
  .no-print {
    display: none !important;
  }
  .progress-card-overlay {
    position: static !important;
    background: #ffffff !important;
    padding: 0 !important;
    overflow: visible !important;
  }
  .print-card-sheet {
    box-shadow: none !important;
    border: none !important;
    max-width: 100% !important;
    padding: 0 !important;
  }
}
</style>
