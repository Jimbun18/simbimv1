<script setup lang="ts">
import { ref, onMounted, watch } from 'vue'
import api from '../../services/api'
import { getPhotoUrl, getInitials } from './types'
import InfoTooltip from '../common/InfoTooltip.vue'
import { showSuccess, showError, showConfirm } from '../../services/swal'
import Swal from 'sweetalert2'

const props = defineProps<{
  selectedDate: string
}>()

const emit = defineEmits<{
  (e: 'notify', text: string, type?: 'success' | 'error' | 'warning'): void
}>()

const loading = ref(false)
const teacherViewMode = ref<'daily' | 'period' | 'ranking'>('daily')

// Daily monitoring state
const teacherAttendances = ref<any[]>([])
const teacherStatusFilter = ref('')
const teacherCategoryFilter = ref('')
const teacherSearchQuery = ref('')
const selectedTeacherSelfie = ref<string | null>(null)
const selectedTeacherSelfieName = ref('')
const teacherAttendanceSummary = ref({
  total_record: 0,
  total_ptk: 0,
  total_teachers: 0,
  total_staff: 0,
  hadir: 0,
  hadir_tepat_waktu: 0,
  terlambat: 0,
  izin: 0,
  sakit: 0,
  dinas: 0,
  alpa: 0,
  belum_absen: 0,
  total_hadir_fisik: 0,
  persentase_kehadiran: 0,
  kepatuhan_rate: 0,
})

// Period recap state
const teacherRecapStartDate = ref('')
const teacherRecapEndDate = ref('')
const teacherRecapCategory = ref('')
const teacherRecapSearch = ref('')
const teacherRecapData = ref<any | null>(null)
const loadingTeacherRecap = ref(false)
const exportingTeacherRecapExcel = ref(false)
const selectedTeacherLogDetail = ref<any | null>(null)

// Ranking filter state (Per Tanggal | Per Bulan | Per Tahun)
const rankingFilterMode = ref<'date_range' | 'month' | 'year'>('month')
const rankingMonth = ref(new Date().getMonth() + 1)
const rankingYear = ref(new Date().getFullYear())
const rankingStartDate = ref('')
const rankingEndDate = ref('')
const rankingCategory = ref('')
const rankingSearch = ref('')
const rankingData = ref<any | null>(null)
const loadingRanking = ref(false)

const monthOptions = [
  { value: 1, label: 'Januari' },
  { value: 2, label: 'Februari' },
  { value: 3, label: 'Maret' },
  { value: 4, label: 'April' },
  { value: 5, label: 'Mei' },
  { value: 6, label: 'Juni' },
  { value: 7, label: 'Juli' },
  { value: 8, label: 'Agustus' },
  { value: 9, label: 'September' },
  { value: 10, label: 'Oktober' },
  { value: 11, label: 'November' },
  { value: 12, label: 'Desember' },
]

const currentYearNum = new Date().getFullYear()
const yearOptions = [currentYearNum - 2, currentYearNum - 1, currentYearNum, currentYearNum + 1]

const initTeacherRecapDates = () => {
  const now = new Date()
  const pad = (n: number) => String(n).padStart(2, '0')
  const start = new Date(now.getFullYear(), now.getMonth(), 1)
  const end = new Date(now.getFullYear(), now.getMonth() + 1, 0)
  teacherRecapStartDate.value = `${start.getFullYear()}-${pad(start.getMonth() + 1)}-${pad(start.getDate())}`
  teacherRecapEndDate.value = `${end.getFullYear()}-${pad(end.getMonth() + 1)}-${pad(end.getDate())}`
  rankingStartDate.value = teacherRecapStartDate.value
  rankingEndDate.value = teacherRecapEndDate.value
}

// 1. Fetch Teacher Attendance (Daily)
const fetchTeacherAttendances = async () => {
  loading.value = true
  try {
    const params: any = {
      tanggal: props.selectedDate,
      with_all_ptk: true,
    }
    if (teacherStatusFilter.value) {
      params.status = teacherStatusFilter.value
    }
    if (teacherCategoryFilter.value) {
      params.kategori = teacherCategoryFilter.value
    }
    if (teacherSearchQuery.value) {
      params.search = teacherSearchQuery.value
    }

    const res = await api.get('/attendance/teachers', { params })
    teacherAttendances.value = res.data.data?.data || res.data.data || []
    if (res.data.summary) {
      teacherAttendanceSummary.value = {
        ...teacherAttendanceSummary.value,
        ...res.data.summary,
      }
    }
  } catch (err: any) {
    console.error('Failed to fetch teacher attendance:', err)
    emit('notify', 'Gagal memuat presensi guru & tendik', 'error')
  } finally {
    loading.value = false
  }
}

// 2. Fetch Teacher Recap (Period)
const fetchTeacherRecap = async () => {
  loadingTeacherRecap.value = true
  try {
    const params: any = {
      start_date: teacherRecapStartDate.value,
      end_date: teacherRecapEndDate.value,
    }
    if (teacherRecapCategory.value) {
      params.kategori = teacherRecapCategory.value
    }
    if (teacherRecapSearch.value) {
      params.search = teacherRecapSearch.value
    }

    const res = await api.get('/attendance/teachers/recap', { params })
    teacherRecapData.value = res.data.data || null
  } catch (err: any) {
    console.error('Failed to fetch teacher recap:', err)
    emit('notify', 'Gagal memuat rekapitulasi presensi guru & tendik.', 'error')
  } finally {
    loadingTeacherRecap.value = false
  }
}

// 3. Fetch Attendance Ranking
const fetchAttendanceRanking = async () => {
  loadingRanking.value = true
  try {
    const params: any = {}
    if (rankingFilterMode.value === 'date_range') {
      params.start_date = rankingStartDate.value
      params.end_date = rankingEndDate.value
    } else if (rankingFilterMode.value === 'month') {
      params.bulan = rankingMonth.value
      params.tahun = rankingYear.value
    } else if (rankingFilterMode.value === 'year') {
      params.tahun = rankingYear.value
    }

    if (rankingCategory.value) {
      params.kategori = rankingCategory.value
    }
    if (rankingSearch.value) {
      params.search = rankingSearch.value
    }

    const res = await api.get('/attendance/teachers/recap', { params })
    rankingData.value = res.data.data || null
  } catch (err: any) {
    console.error('Failed to fetch attendance ranking:', err)
    emit('notify', 'Gagal memuat peringkat absensi guru & tendik.', 'error')
  } finally {
    loadingRanking.value = false
  }
}

const setTeacherRecapPreset = (preset: 'this_month' | 'last_month' | 'last_30_days' | 'this_semester') => {
  const now = new Date()
  const pad = (n: number) => String(n).padStart(2, '0')

  if (preset === 'this_month') {
    const start = new Date(now.getFullYear(), now.getMonth(), 1)
    const end = new Date(now.getFullYear(), now.getMonth() + 1, 0)
    teacherRecapStartDate.value = `${start.getFullYear()}-${pad(start.getMonth() + 1)}-${pad(start.getDate())}`
    teacherRecapEndDate.value = `${end.getFullYear()}-${pad(end.getMonth() + 1)}-${pad(end.getDate())}`
  } else if (preset === 'last_month') {
    const start = new Date(now.getFullYear(), now.getMonth() - 1, 1)
    const end = new Date(now.getFullYear(), now.getMonth(), 0)
    teacherRecapStartDate.value = `${start.getFullYear()}-${pad(start.getMonth() + 1)}-${pad(start.getDate())}`
    teacherRecapEndDate.value = `${end.getFullYear()}-${pad(end.getMonth() + 1)}-${pad(end.getDate())}`
  } else if (preset === 'last_30_days') {
    const past = new Date()
    past.setDate(past.getDate() - 30)
    teacherRecapStartDate.value = `${past.getFullYear()}-${pad(past.getMonth() + 1)}-${pad(past.getDate())}`
    teacherRecapEndDate.value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`
  } else if (preset === 'this_semester') {
    const m = now.getMonth() + 1
    const y = now.getFullYear()
    if (m >= 7) {
      teacherRecapStartDate.value = `${y}-07-01`
      teacherRecapEndDate.value = `${y}-12-31`
    } else {
      teacherRecapStartDate.value = `${y}-01-01`
      teacherRecapEndDate.value = `${y}-06-30`
    }
  }
  fetchTeacherRecap()
}

const exportTeacherRecapExcel = async () => {
  exportingTeacherRecapExcel.value = true
  try {
    const params: any = {
      start_date: teacherRecapStartDate.value,
      end_date: teacherRecapEndDate.value,
    }
    if (teacherRecapCategory.value) {
      params.kategori = teacherRecapCategory.value
    }
    if (teacherRecapSearch.value) {
      params.search = teacherRecapSearch.value
    }

    const res = await api.get('/attendance/teachers/recap/export', {
      params,
      responseType: 'blob',
    })

    const filename = `Rekap_Presensi_Guru_Tendik_${teacherRecapStartDate.value}_${teacherRecapEndDate.value}.xlsx`
    const url = window.URL.createObjectURL(new Blob([res.data], {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    }))
    const link = document.createElement('a')
    link.href = url
    link.setAttribute('download', filename)
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.URL.revokeObjectURL(url)

    emit('notify', 'Berkas Excel rekap presensi guru & tendik berhasil diunduh.', 'success')
  } catch (err: any) {
    console.error('Failed to export teacher recap:', err)
    emit('notify', 'Terjadi kendala saat mengekspor data ke Excel.', 'error')
  } finally {
    exportingTeacherRecapExcel.value = false
  }
}

const processingLeaveId = ref<number | null>(null)
const processingOvertimeId = ref<number | null>(null)

const reviewOvertime = async (log: any, decision: 'approved' | 'rejected') => {
  if (!log || !log.id) return
  const ptkName = selectedTeacherLogDetail.value?.nama_lengkap || 'PTK Terkait'
  const isApprove = decision === 'approved'

  const result = await Swal.fire({
    title: isApprove ? 'Setujui Pengajuan Lembur?' : 'Tolak Pengajuan Lembur?',
    html: `<div class="text-xs text-slate-600 text-left space-y-1">
      <p><b>${ptkName}</b> • ${log.tanggal}</p>
      <p>Jam: <b>${String(log.lembur_jam_mulai || '15:00').slice(0, 5)} - ${String(log.lembur_jam_selesai || '').slice(0, 5)}</b> (${log.lembur_durasi_label || '0m'})</p>
      <p>Alasan: ${log.lembur_alasan || '-'}</p>
    </div>`,
    input: 'textarea',
    inputLabel: 'Catatan Kepala Sekolah (opsional)',
    inputPlaceholder: isApprove ? 'Contoh: Disetujui sesuai kegiatan sekolah.' : 'Contoh: Tidak termasuk jadwal lembur resmi.',
    showCancelButton: true,
    confirmButtonText: isApprove ? 'Ya, Setujui' : 'Ya, Tolak',
    cancelButtonText: 'Batal',
    confirmButtonColor: isApprove ? '#059669' : '#e11d48',
    icon: isApprove ? 'question' : 'warning',
  })

  if (!result.isConfirmed) return

  processingOvertimeId.value = log.id
  try {
    const res = await api.post(`/attendance/teachers/${log.id}/overtime/review`, {
      decision,
      lembur_catatan_kepsek: result.value?.trim() || null,
    })
    showSuccess('Berhasil!', res.data?.message || (isApprove ? 'Pengajuan lembur disetujui.' : 'Pengajuan lembur ditolak.'))
    emit('notify', isApprove ? `Lembur ${ptkName} disetujui` : `Lembur ${ptkName} ditolak`)
    const prevId = selectedTeacherLogDetail.value?.ptk_id
    const prevType = selectedTeacherLogDetail.value?.ptk_type
    await fetchTeacherRecap()
    if (prevId && teacherRecapData.value?.ptk_list) {
      const updated = teacherRecapData.value.ptk_list.find((p: any) => p.ptk_id === prevId && p.ptk_type === prevType)
      if (updated) selectedTeacherLogDetail.value = updated
    }
  } catch (err: any) {
    showError('Gagal Memproses Lembur', err, 'Terjadi kendala saat memvalidasi pengajuan lembur.')
  } finally {
    processingOvertimeId.value = null
  }
}

const approveLeave = async (att: any, status: 'disetujui' | 'ditolak') => {
  if (!att || !att.id) return

  const ptkName = att.teacher?.nama_lengkap || att.staff?.nama_lengkap || 'PTK Terkait'
  const actionText = status === 'disetujui' ? 'menyetujui' : 'menolak'
  const actionTitle = status === 'disetujui' ? 'Setujui Pengajuan Izin/Cuti?' : 'Tolak Pengajuan Izin/Cuti?'

  const confirmed = await showConfirm(
    actionTitle,
    `Apakah Anda yakin ingin ${actionText} permohonan ${att.status ? att.status.toUpperCase() : 'IZIN'} untuk ${ptkName}?`,
    status === 'disetujui' ? 'Ya, Setujui' : 'Ya, Tolak',
    status === 'disetujui' ? 'question' : 'warning'
  )
  if (!confirmed) return

  processingLeaveId.value = att.id
  try {
    const res = await api.post(`/attendance/teachers/${att.id}/approve-leave`, {
      status_persetujuan: status,
      status_approval: status,
      alasan: null,
    })
    showSuccess('Berhasil!', res.data?.message || `Pengajuan izin ${ptkName} berhasil di-${status}.`)
    emit('notify', `Pengajuan izin ${ptkName} berhasil di-${status}`)
    await fetchTeacherAttendances()
  } catch (err: any) {
    showError('Gagal Memproses Permohonan', err, 'Terjadi kendala saat mengubah status permohonan izin.')
  } finally {
    processingLeaveId.value = null
  }
}

watch(() => props.selectedDate, () => {
  if (teacherViewMode.value === 'daily') {
    fetchTeacherAttendances()
  }
})

onMounted(() => {
  initTeacherRecapDates()
  fetchTeacherAttendances()
})

defineExpose({
  fetchTeacherAttendances,
  fetchTeacherRecap
})
</script>

<template>
  <div class="space-y-6">
    <!-- Switcher Mode Tampilan: Monitoring Harian vs Rekap Bulanan/Rentang Waktu -->
    <div class="flex items-center justify-between flex-wrap gap-3 bg-white p-3 rounded-3xl border border-slate-100 shadow-sm">
      <div class="flex items-center gap-1.5 p-1 bg-slate-100/80 rounded-2xl">
        <button
          type="button"
          @click="teacherViewMode = 'daily'; fetchTeacherAttendances()"
          class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 cursor-pointer"
          :class="teacherViewMode === 'daily' ? 'bg-white text-emerald-800 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
        >
          <span>📅 Monitoring Harian</span>
        </button>
        <button
          type="button"
          @click="teacherViewMode = 'period'; if (!teacherRecapData) fetchTeacherRecap()"
          class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 cursor-pointer"
          :class="teacherViewMode === 'period' ? 'bg-white text-emerald-800 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
        >
          <span>📊 Rekap Bulanan & Rentang Waktu</span>
        </button>
        <button
          type="button"
          @click="teacherViewMode = 'ranking'; if (!rankingData) fetchAttendanceRanking()"
          class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 cursor-pointer"
          :class="teacherViewMode === 'ranking' ? 'bg-white text-emerald-800 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
        >
          <span>🏆 Peringkat Absen</span>
        </button>
      </div>

      <div class="text-xs text-slate-500 font-medium px-2">
        <span v-if="teacherViewMode === 'daily'">Pantau kehadiran real-time GPS hari ini</span>
        <span v-else-if="teacherViewMode === 'period'">Akumulasi kehadiran, keterlambatan & dispensasi per periode / bulan</span>
        <span v-else>Peringkat disiplin berdasarkan persentase, banyaknya kehadiran & rata-rata jam absen</span>
      </div>
    </div>

    <!-- VIEW A: MONITORING HARIAN PTK (GPS CHECK-IN) -->
    <div v-if="teacherViewMode === 'daily'" class="space-y-6">
      <div class="bg-white rounded-3xl p-6 border border-slate-100 shadow-sm space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-100">
          <div>
            <div class="inline-flex items-center gap-2">
              <h2 class="text-base font-black text-slate-900 leading-tight">
                Presensi Guru & Tendik Hari Ini
              </h2>
              <InfoTooltip text="Pantau kepatuhan check-in, ketepatan waktu hadir, dan koordinat GPS guru & staf secara real-time." />
            </div>
          </div>
          <div class="flex items-center gap-2.5 shrink-0">
            <span
              class="px-3.5 py-2 rounded-2xl text-xs font-bold flex items-center gap-2 shadow-xs"
              :class="(teacherAttendanceSummary.kepatuhan_rate || 0) >= 80
                ? 'bg-emerald-50 text-emerald-800 border border-emerald-300'
                : 'bg-amber-50 text-amber-900 border border-amber-300'"
            >
              <span class="w-2.5 h-2.5 rounded-full" :class="(teacherAttendanceSummary.kepatuhan_rate || 0) >= 80 ? 'bg-emerald-500' : 'bg-amber-500 animate-pulse'"></span>
              <span>
                <strong>{{ teacherAttendanceSummary.total_record || 0 }} dari {{ teacherAttendanceSummary.total_ptk || 10 }} PTK</strong> Sudah Absen ({{ teacherAttendanceSummary.kepatuhan_rate || 0 }}%)
              </span>
            </span>
          </div>
        </div>

        <!-- STAT CARDS RINGKASAN KEHADIRAN GURU & TENDIK -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
          <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Total PTK</span>
            <span class="text-xl font-black text-slate-800 mt-1 block">{{ teacherAttendanceSummary.total_ptk || 10 }}</span>
            <span class="text-[10px] text-slate-400">Guru & Tendik</span>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold text-emerald-600 uppercase tracking-wider block">% Kehadiran</span>
            <span class="text-xl font-black text-emerald-700 mt-1 block">{{ teacherAttendanceSummary.persentase_kehadiran || 0 }}%</span>
            <span class="text-[10px] text-emerald-600/70">Tingkat Hadir</span>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold text-emerald-600 uppercase tracking-wider block">Tepat Waktu</span>
            <span class="text-xl font-black text-emerald-700 mt-1 block">{{ teacherAttendanceSummary.hadir_tepat_waktu || 0 }}</span>
            <span class="text-[10px] text-slate-400">Pendidik / Staf</span>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold text-amber-600 uppercase tracking-wider block">Terlambat</span>
            <span class="text-xl font-black text-amber-700 mt-1 block">{{ teacherAttendanceSummary.terlambat || 0 }}</span>
            <span class="text-[10px] text-slate-400">Lewat Toleransi</span>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold text-sky-600 uppercase tracking-wider block">Izin / Sakit</span>
            <span class="text-xl font-black text-sky-700 mt-1 block">{{ (teacherAttendanceSummary.izin || 0) + (teacherAttendanceSummary.sakit || 0) + (teacherAttendanceSummary.dinas || 0) }}</span>
            <span class="text-[10px] text-slate-400">Keterangan Resmi</span>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
            <span class="text-[10px] font-bold text-rose-600 uppercase tracking-wider block">Belum Absen</span>
            <span class="text-xl font-black text-rose-700 mt-1 block">{{ teacherAttendanceSummary.belum_absen ?? teacherAttendanceSummary.alpa ?? 0 }}</span>
            <span class="text-[10px] text-slate-400">Belum Check-In</span>
          </div>
        </div>
      </div>

      <!-- FILTER CONTROLS TOOLBAR -->
      <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
        <div class="flex flex-wrap items-center gap-2.5 flex-1">
          <!-- Filter Kategori PTK -->
          <div class="w-44">
            <select
              v-model="teacherCategoryFilter"
              @change="fetchTeacherAttendances"
              class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-emerald-500"
            >
              <option value="">Semua Guru & Tendik</option>
              <option value="guru">Hanya Guru (Pendidik)</option>
              <option value="tendik">Hanya Tendik (Staf)</option>
            </select>
          </div>

          <!-- Filter Status Kehadiran -->
          <div class="w-48">
            <select
              v-model="teacherStatusFilter"
              @change="fetchTeacherAttendances"
              class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-emerald-500"
            >
              <option value="">Semua Status Kehadiran</option>
              <option value="hadir">Hadir (Tepat Waktu)</option>
              <option value="terlambat">Terlambat</option>
              <option value="izin">Izin</option>
              <option value="sakit">Sakit</option>
              <option value="dinas">Dinas Luar</option>
              <option value="belum_absen">Belum Absen</option>
            </select>
          </div>

          <!-- Pencarian Guru / Tendik Input -->
          <div class="relative flex-1 min-w-[200px]">
            <input
              v-model="teacherSearchQuery"
              @keyup.enter="fetchTeacherAttendances"
              type="text"
              placeholder="Cari nama guru/staf atau NIP lalu tekan Enter..."
              class="w-full pl-8 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:ring-2 focus:ring-emerald-500"
            />
            <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
          </div>
        </div>

        <div class="flex items-center gap-2 shrink-0">
          <button
            type="button"
            @click="fetchTeacherAttendances"
            class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl transition flex items-center gap-1.5 cursor-pointer"
          >
            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
            </svg>
            <span>Refresh</span>
          </button>
        </div>
      </div>

      <!-- TABEL DAFTAR KEHADIRAN PENDIDIK & TENAGA KEPENDIDIKAN -->
      <div class="bg-white rounded-3xl border border-slate-100 shadow-sm overflow-hidden p-5 sm:p-7 space-y-4">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 pb-2 border-b border-slate-100">
          <div>
            <h3 class="font-bold text-slate-900 text-sm sm:text-base flex items-center gap-2">
              <span>Daftar Kehadiran Pendidik & Tenaga Kependidikan</span>
              <span class="px-2.5 py-0.5 bg-emerald-100 text-emerald-800 text-[10px] font-black rounded-full">
                {{ teacherAttendances.length }} PTK Ditampilkan
              </span>
            </h3>
            <p class="text-xs text-slate-500">Rekap status check-in / check-out GPS mandiri guru dan staf per tanggal terpilih.</p>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs min-w-[850px]">
            <thead>
              <tr class="bg-slate-50/80 border-b border-slate-100 text-slate-500 font-bold uppercase text-[11px]">
                <th class="p-3.5 w-12 text-center">No</th>
                <th class="p-3.5 min-w-[220px]">Guru / Tendik</th>
                <th class="p-3.5 text-center w-32">Status</th>
                <th class="p-3.5 text-center w-24">Jam Masuk</th>
                <th class="p-3.5 text-center w-24">Jam Pulang</th>
                <th class="p-3.5 text-center w-28">
                  <div class="inline-flex items-center justify-center gap-1">
                    <span>Jarak GPS</span>
                    <InfoTooltip size="xs" text="Jarak GPS check-in guru terhadap titik koordinat sekolah (radius toleransi ≤ 100 m)." />
                  </div>
                </th>
                <th class="p-3.5 text-center w-20">Foto</th>
                <th class="p-3.5 min-w-[180px]">Keterangan</th>
                <th class="p-3.5 text-right w-32">Aksi / Approval</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium">
              <tr v-if="loading">
                <td colspan="9" class="text-center py-12 text-slate-400">
                  <div class="flex flex-col items-center justify-center gap-2">
                    <svg class="animate-spin w-6 h-6 text-emerald-600" viewBox="0 0 24 24" fill="none">
                      <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                      <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>Memuat data presensi guru & tendik...</span>
                  </div>
                </td>
              </tr>
              <tr v-else-if="teacherAttendances.length === 0">
                <td colspan="9" class="text-center py-12 text-slate-400">
                  <div class="flex flex-col items-center justify-center gap-1">
                    <span class="text-3xl">📭</span>
                    <span class="font-bold text-slate-600 mt-2">Tidak ada data presensi yang sesuai</span>
                    <span class="text-xs text-slate-400">Coba sesuaikan filter status atau kata kunci pencarian</span>
                  </div>
                </td>
              </tr>
              <tr v-for="(att, idx) in teacherAttendances" :key="att.id || `ptk-${idx}`" class="hover:bg-slate-50/70 transition-colors">
                <td class="p-3.5 text-center font-bold text-slate-400">{{ Number(idx) + 1 }}</td>
                <td class="p-3.5">
                  <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-full overflow-hidden bg-slate-100 border border-slate-200 shrink-0 flex items-center justify-center font-bold text-[10px] text-slate-500 shadow-2xs">
                      <img
                        v-if="att.teacher?.foto_path || att.staff?.foto_path"
                        :src="getPhotoUrl(att.teacher?.foto_path || att.staff?.foto_path)"
                        class="w-full h-full object-cover"
                      />
                      <span v-else>{{ getInitials(att.teacher?.nama_lengkap || att.staff?.nama_lengkap || att.user?.nama || 'PTK') }}</span>
                    </div>
                    <div>
                      <span class="font-bold text-slate-800 block text-xs">
                        {{ att.teacher?.nama_lengkap || att.staff?.nama_lengkap || att.user?.nama || 'Guru/Staf' }}
                      </span>
                      <div class="flex items-center gap-2 text-[10px] text-slate-400 mt-0.5">
                        <span>{{ att.teacher?.nip ? `NIP: ${att.teacher.nip}` : (att.staff?.nik ? `NIK: ${att.staff.nik}` : 'NIP: -') }}</span>
                        <span>•</span>
                        <span class="px-1.5 py-0.2 rounded font-bold uppercase text-[9px]" :class="att.staff ? 'bg-purple-100 text-purple-700' : 'bg-emerald-100 text-emerald-700'">
                          {{ att.staff ? (att.staff.jabatan || 'Tendik') : (att.teacher?.jenis_ptk || 'Guru') }}
                        </span>
                      </div>
                    </div>
                  </div>
                </td>
                <td class="p-3.5 text-center">
                  <span 
                    class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider inline-block"
                    :class="{
                      'bg-emerald-100 text-emerald-800 border border-emerald-200': att.status === 'hadir' && !att.is_terlambat,
                      'bg-amber-100 text-amber-900 border border-amber-300': att.status === 'terlambat' || att.is_terlambat,
                      'bg-sky-100 text-sky-800 border border-sky-200': att.status === 'izin',
                      'bg-purple-100 text-purple-800 border border-purple-200': att.status === 'sakit',
                      'bg-indigo-100 text-indigo-800 border border-indigo-200': att.status === 'dinas',
                      'bg-rose-100 text-rose-800 border border-rose-200': att.status === 'alpa',
                      'bg-slate-100 text-slate-500 border border-slate-200': att.status === 'belum_absen'
                    }"
                  >
                    {{ att.status === 'belum_absen' ? 'Belum Absen' : att.status }}
                    <span v-if="(att.status === 'terlambat' || att.is_terlambat) && att.menit_keterlambatan" class="text-[9px] font-bold block sm:inline">
                      (+{{ att.menit_keterlambatan }}m)
                    </span>
                  </span>
                </td>
                <td class="p-3.5 text-center font-mono text-slate-700 text-xs">
                  <span v-if="att.jam_masuk" class="font-bold text-slate-800">{{ att.jam_masuk }}</span>
                  <span v-else class="text-slate-300">-</span>
                </td>
                <td class="p-3.5 text-center font-mono text-slate-700 text-xs">
                  <span v-if="att.jam_keluar || att.jam_pulang" class="font-bold text-slate-800">{{ att.jam_keluar || att.jam_pulang }}</span>
                  <span v-else class="text-slate-300">-</span>
                </td>
                <td class="p-3.5 text-center font-mono text-xs">
                  <span v-if="att.jarak_masuk_m !== null && att.jarak_masuk_m !== undefined" class="px-2 py-0.5 rounded-md font-bold text-[11px]" :class="att.jarak_masuk_m <= 100 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'">
                    {{ att.jarak_masuk_m }} m
                  </span>
                  <span v-else class="text-slate-300">-</span>
                </td>
                <td class="p-3.5 text-center">
                  <button
                    v-if="att.foto_masuk"
                    type="button"
                    @click="selectedTeacherSelfie = getPhotoUrl(att.foto_masuk); selectedTeacherSelfieName = (att.teacher?.nama_lengkap || att.staff?.nama_lengkap || 'PTK')"
                    class="w-7 h-7 rounded-lg overflow-hidden border border-slate-200 hover:ring-2 hover:ring-emerald-500 transition mx-auto cursor-pointer"
                    title="Klik untuk melihat foto selfie presensi"
                  >
                    <img :src="getPhotoUrl(att.foto_masuk)" class="w-full h-full object-cover" alt="Selfie" />
                  </button>
                  <span v-else class="text-slate-300">-</span>
                </td>
                <td class="p-3.5 text-xs text-slate-600 max-w-xs truncate">
                  {{ att.keterangan || att.catatan || att.alasan_izin || '-' }}
                </td>
                <td class="p-3.5 text-right">
                  <!-- Permohonan Izin / Sakit yang Masih Menunggu Persetujuan (Pending / Diajukan) -->
                  <div
                    v-if="(att.status === 'izin' || att.status === 'sakit') && (att.status_persetujuan === 'diajukan' || att.status_persetujuan === 'pending' || !att.status_persetujuan) && att.id"
                    class="flex justify-end gap-1.5"
                  >
                    <button 
                      type="button"
                      :disabled="processingLeaveId === att.id"
                      @click="approveLeave(att, 'disetujui')"
                      class="inline-flex items-center gap-1 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs px-2.5 py-1.5 rounded-lg font-semibold shadow-xs cursor-pointer transition active:scale-95"
                      title="Setujui Izin / Cuti"
                    >
                      <svg v-if="processingLeaveId === att.id" class="w-3.5 h-3.5 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                      </svg>
                      <svg v-else class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                      </svg>
                      <span>Setujui</span>
                    </button>
                    <button 
                      type="button"
                      :disabled="processingLeaveId === att.id"
                      @click="approveLeave(att, 'ditolak')"
                      class="inline-flex items-center gap-1 bg-rose-50 hover:bg-rose-100 disabled:opacity-50 text-rose-700 border border-rose-200 text-xs px-2.5 py-1.5 rounded-lg font-semibold cursor-pointer transition active:scale-95"
                      title="Tolak Izin / Cuti"
                    >
                      <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                      </svg>
                      <span>Tolak</span>
                    </button>
                  </div>

                  <!-- Izin / Sakit yang Sudah Disetujui -->
                  <span
                    v-else-if="(att.status === 'izin' || att.status === 'sakit') && att.status_persetujuan === 'disetujui'"
                    class="inline-flex items-center gap-1 px-2.5 py-1 bg-emerald-50 text-emerald-800 border border-emerald-200 rounded-lg text-xs font-bold shadow-2xs"
                  >
                    <span>✓</span>
                    <span>Disetujui</span>
                  </span>

                  <!-- Izin / Sakit yang Ditolak -->
                  <span
                    v-else-if="(att.status === 'izin' || att.status === 'sakit') && att.status_persetujuan === 'ditolak'"
                    class="inline-flex items-center gap-1 px-2.5 py-1 bg-rose-50 text-rose-800 border border-rose-200 rounded-lg text-xs font-bold shadow-2xs"
                  >
                    <span>✕</span>
                    <span>Ditolak</span>
                  </span>

                  <span v-else-if="att.status === 'belum_absen'" class="text-[11px] text-slate-400 font-medium">
                    Belum Check-In
                  </span>
                  <span v-else class="text-[11px] text-emerald-600 font-bold flex items-center justify-end gap-1">
                    <span>✓</span>
                    <span>Terverifikasi</span>
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- VIEW B: REKAP BULANAN & RENTANG WAKTU PTK -->
    <div v-else-if="teacherViewMode === 'period'" class="space-y-6">
      <div class="bg-white p-5 rounded-3xl border border-slate-100 shadow-sm space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 flex-1">
            <div>
              <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Kategori PTK</label>
              <select
                v-model="teacherRecapCategory"
                @change="fetchTeacherRecap"
                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-emerald-500"
              >
                <option value="">Semua Guru & Tendik</option>
                <option value="guru">Hanya Guru (Pendidik)</option>
                <option value="tendik">Hanya Tendik (Staf)</option>
              </select>
            </div>

            <div class="sm:col-span-2">
              <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Cari Guru / Tendik</label>
              <div class="relative">
                <input
                  v-model="teacherRecapSearch"
                  @keyup.enter="fetchTeacherRecap"
                  type="text"
                  placeholder="Ketik nama lengkap atau NIP lalu tekan Enter..."
                  class="w-full pl-8 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:ring-2 focus:ring-emerald-500"
                />
                <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
              </div>
            </div>
          </div>

          <div class="flex items-end gap-2.5 shrink-0 pt-2 lg:pt-0">
            <button
              type="button"
              @click="fetchTeacherRecap"
              :disabled="loadingTeacherRecap"
              class="px-4 py-2.5 bg-slate-800 hover:bg-slate-900 text-white rounded-xl font-bold text-xs transition shadow-xs flex items-center gap-1.5 cursor-pointer"
            >
              <svg v-if="loadingTeacherRecap" class="animate-spin w-3.5 h-3.5" viewBox="0 0 24 24" fill="none">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
              </svg>
              <span>Terapkan</span>
            </button>

            <button
              type="button"
              @click="exportTeacherRecapExcel"
              :disabled="exportingTeacherRecapExcel"
              class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white rounded-xl font-bold text-xs transition shadow-xs flex items-center gap-2 cursor-pointer"
              title="Download file Excel Rekap Presensi PTK"
            >
              <svg v-if="exportingTeacherRecapExcel" class="animate-spin w-4 h-4" viewBox="0 0 24 24" fill="none">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
              </svg>
              <svg v-else class="w-4 h-4 text-emerald-200" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
              </svg>
              <span>{{ exportingTeacherRecapExcel ? 'Mengekspor...' : 'Export Excel (.xlsx)' }}</span>
            </button>
          </div>
        </div>

        <div class="pt-3 border-t border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-slate-500 font-medium">Rentang Waktu:</span>
            <input
              type="date"
              v-model="teacherRecapStartDate"
              @change="fetchTeacherRecap"
              class="border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs font-semibold bg-slate-50 text-slate-800 focus:ring-2 focus:ring-emerald-500"
            />
            <span class="text-slate-400">s/d</span>
            <input
              type="date"
              v-model="teacherRecapEndDate"
              @change="fetchTeacherRecap"
              class="border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs font-semibold bg-slate-50 text-slate-800 focus:ring-2 focus:ring-emerald-500"
            />
          </div>

          <div class="flex items-center gap-1.5 flex-wrap">
            <span class="text-slate-400 font-medium text-[11px] mr-1">Preset:</span>
            <button
              type="button"
              @click="setTeacherRecapPreset('this_month')"
              class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-[11px] font-semibold transition cursor-pointer"
            >
              Bulan Ini
            </button>
            <button
              type="button"
              @click="setTeacherRecapPreset('last_month')"
              class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-[11px] font-semibold transition cursor-pointer"
            >
              Bulan Lalu
            </button>
            <button
              type="button"
              @click="setTeacherRecapPreset('last_30_days')"
              class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-[11px] font-semibold transition cursor-pointer"
            >
              30 Hari Terakhir
            </button>
            <button
              type="button"
              @click="setTeacherRecapPreset('this_semester')"
              class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-[11px] font-semibold transition cursor-pointer"
            >
              Semester Ini
            </button>
          </div>
        </div>
      </div>

      <!-- STAT CARDS AKUMULASI PERIODE -->
      <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
          <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Hari Kerja Efektif</span>
          <span class="text-xl font-black text-slate-800 mt-1 block">{{ teacherRecapData?.summary?.total_hari_kerja || 0 }}</span>
          <span class="text-[10px] text-slate-400">Hari dalam Periode</span>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
          <span class="text-[10px] font-bold text-emerald-600 uppercase tracking-wider block">Rata-Rata Kehadiran</span>
          <span class="text-xl font-black text-emerald-700 mt-1 block">{{ teacherRecapData?.summary?.rata_rata_kehadiran || 0 }}%</span>
          <span class="text-[10px] text-emerald-600/70">Kedisiplinan PTK</span>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
          <span class="text-[10px] font-bold text-emerald-600 uppercase tracking-wider block">Tepat Waktu</span>
          <span class="text-xl font-black text-emerald-700 mt-1 block">{{ teacherRecapData?.summary?.total_hadir_tepat_waktu || 0 }}</span>
          <span class="text-[10px] text-slate-400">Total Sesi Hadir</span>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
          <span class="text-[10px] font-bold text-amber-600 uppercase tracking-wider block">Total Terlambat</span>
          <span class="text-xl font-black text-amber-700 mt-1 block">{{ teacherRecapData?.summary?.total_terlambat || 0 }}</span>
          <span class="text-[10px] text-amber-600/70">{{ teacherRecapData?.summary?.total_menit_terlambat || 0 }} Menit Akumulasi</span>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
          <span class="text-[10px] font-bold text-sky-600 uppercase tracking-wider block">Izin / Cuti</span>
          <span class="text-xl font-black text-sky-700 mt-1 block">{{ teacherRecapData?.summary?.total_izin || 0 }}</span>
          <span class="text-[10px] text-slate-400">Dispensasi Resmi</span>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
          <span class="text-[10px] font-bold text-purple-600 uppercase tracking-wider block">Sakit & Dinas</span>
          <span class="text-xl font-black text-purple-700 mt-1 block">{{ (teacherRecapData?.summary?.total_sakit || 0) + (teacherRecapData?.summary?.total_dinas || 0) }}</span>
          <span class="text-[10px] text-slate-400">Surat Dokter & Tugas</span>
        </div>
      </div>

      <!-- TABEL LEDGER REKAPITULASI PRESENSI PTK -->
      <div class="bg-white rounded-3xl border border-slate-100 shadow-sm overflow-hidden p-5 sm:p-7 space-y-4">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 pb-2 border-b border-slate-100">
          <div>
            <h3 class="font-bold text-slate-900 text-sm sm:text-base flex items-center gap-2">
              <span>Buku Rekap Presensi Pendidik & Tenaga Kependidikan</span>
              <span class="px-2.5 py-0.5 bg-emerald-100 text-emerald-800 text-[10px] font-black rounded-full">
                {{ teacherRecapData?.ptk_list?.length || 0 }} PTK Terdaftar
              </span>
            </h3>
            <p class="text-xs text-slate-500">
              Periode: <strong class="text-slate-700">{{ teacherRecapStartDate }} s/d {{ teacherRecapEndDate }}</strong> • 
              Total Hari Kerja: <strong class="text-slate-700">{{ teacherRecapData?.period?.total_hari_kerja || 0 }} Hari</strong>
            </p>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs min-w-[950px]">
            <thead>
              <tr class="bg-slate-50/80 border-b border-slate-100 text-slate-500 font-bold uppercase text-[11px]">
                <th class="p-3.5 w-12 text-center">No</th>
                <th class="p-3.5 min-w-[220px]">Guru / Tendik</th>
                <th class="p-3.5 text-center w-24 text-emerald-700 bg-emerald-50/40">Hadir</th>
                <th class="p-3.5 text-center w-28 text-amber-700 bg-amber-50/40">Terlambat</th>
                <th class="p-3.5 text-center w-16 text-sky-700 bg-sky-50/40">Izin</th>
                <th class="p-3.5 text-center w-16 text-purple-700 bg-purple-50/40">Sakit</th>
                <th class="p-3.5 text-center w-16 text-indigo-700 bg-indigo-50/40">Dinas</th>
                <th class="p-3.5 text-center w-16 text-rose-700 bg-rose-50/40">Alpa</th>
                <th class="p-3.5 text-center w-24">Total Hadir</th>
                <th class="p-3.5 text-center w-24 text-teal-700 bg-teal-50/40">Jam Kerja</th>
                <th class="p-3.5 text-center w-24 text-orange-700 bg-orange-50/40">Lembur</th>
                <th class="p-3.5 text-center w-24 text-slate-800 bg-slate-100/60">Total Jam</th>
                <th class="p-3.5 text-center min-w-[140px]">% Kehadiran</th>
                <th class="p-3.5 text-center w-28">Predikat</th>
                <th class="p-3.5 text-center w-28">Rincian Log</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium">
              <tr v-if="loadingTeacherRecap">
                <td colspan="15" class="text-center py-12 text-slate-400">
                  <div class="flex flex-col items-center justify-center gap-2">
                    <svg class="animate-spin w-6 h-6 text-emerald-600" viewBox="0 0 24 24" fill="none">
                      <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                      <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>Memuat rekapitulasi presensi guru & tendik...</span>
                  </div>
                </td>
              </tr>
              <tr v-else-if="!teacherRecapData?.ptk_list || teacherRecapData.ptk_list.length === 0">
                <td colspan="15" class="text-center py-12 text-slate-400">
                  <div class="flex flex-col items-center justify-center gap-1">
                    <span class="text-3xl">📭</span>
                    <span class="font-bold text-slate-600 mt-2">Belum ada data presensi pada rentang waktu ini</span>
                    <span class="text-xs text-slate-400">Silakan sesuaikan pilihan tanggal atau filter</span>
                  </div>
                </td>
              </tr>
              <tr
                v-for="(ptk, idx) in (teacherRecapData?.ptk_list || [])"
                :key="`recap-${ptk.ptk_type}-${ptk.ptk_id}`"
                class="hover:bg-slate-50/70 transition-colors"
              >
                <td class="p-3.5 text-center font-bold text-slate-400">{{ Number(idx) + 1 }}</td>
                <td class="p-3.5">
                  <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-full overflow-hidden bg-slate-100 border border-slate-200 shrink-0 flex items-center justify-center font-bold text-[10px] text-slate-500 shadow-2xs">
                      <img v-if="ptk.foto_path" :src="getPhotoUrl(ptk.foto_path)" class="w-full h-full object-cover" />
                      <span v-else>{{ getInitials(ptk.nama_lengkap) }}</span>
                    </div>
                    <div>
                      <span class="font-bold text-slate-800 block text-xs">{{ ptk.nama_lengkap }}</span>
                      <div class="flex items-center gap-2 text-[10px] text-slate-400 mt-0.5">
                        <span>NIP: {{ ptk.nip || ptk.nik || '-' }}</span>
                        <span>•</span>
                        <span class="px-1.5 py-0.2 rounded font-bold uppercase text-[9px]" :class="ptk.ptk_type === 'tendik' ? 'bg-purple-100 text-purple-700' : 'bg-emerald-100 text-emerald-700'">
                          {{ ptk.peran }}
                        </span>
                      </div>
                    </div>
                  </div>
                </td>
                <td class="p-3.5 text-center bg-emerald-50/30">
                  <span class="px-2 py-0.5 rounded-full font-bold text-xs bg-emerald-100 text-emerald-800">
                    {{ ptk.hadir_tepat_waktu }}
                  </span>
                </td>
                <td class="p-3.5 text-center bg-amber-50/30">
                  <span class="px-2 py-0.5 rounded-full font-bold text-xs" :class="ptk.terlambat > 0 ? 'bg-amber-100 text-amber-900 font-black' : 'text-slate-400'">
                    {{ ptk.terlambat }}
                  </span>
                  <span v-if="ptk.menit_terlambat > 0" class="text-[9px] text-amber-700 font-semibold block">
                    {{ ptk.menit_terlambat }}m
                  </span>
                </td>
                <td class="p-3.5 text-center bg-sky-50/30">
                  <span class="px-2 py-0.5 rounded-full font-bold text-xs" :class="ptk.izin > 0 ? 'bg-sky-100 text-sky-800 font-bold' : 'text-slate-400'">
                    {{ ptk.izin }}
                  </span>
                </td>
                <td class="p-3.5 text-center bg-purple-50/30">
                  <span class="px-2 py-0.5 rounded-full font-bold text-xs" :class="ptk.sakit > 0 ? 'bg-purple-100 text-purple-800 font-bold' : 'text-slate-400'">
                    {{ ptk.sakit }}
                  </span>
                </td>
                <td class="p-3.5 text-center bg-indigo-50/30">
                  <span class="px-2 py-0.5 rounded-full font-bold text-xs" :class="ptk.dinas > 0 ? 'bg-indigo-100 text-indigo-800 font-bold' : 'text-slate-400'">
                    {{ ptk.dinas }}
                  </span>
                </td>
                <td class="p-3.5 text-center bg-rose-50/30">
                  <span class="px-2 py-0.5 rounded-full font-bold text-xs" :class="ptk.alpa > 0 ? 'bg-rose-100 text-rose-800 font-black' : 'text-slate-400'">
                    {{ ptk.alpa }}
                  </span>
                </td>
                <td class="p-3.5 text-center font-bold text-slate-800">
                  {{ ptk.total_hadir_fisik }} Hari
                </td>
                <td class="p-3.5 text-center font-mono font-bold text-teal-800 bg-teal-50/30 whitespace-nowrap">
                  {{ ptk.total_jam_kerja || '0j 0m' }}
                </td>
                <td class="p-3.5 text-center bg-orange-50/30 whitespace-nowrap">
                  <span class="font-mono font-bold" :class="(ptk.total_menit_lembur || 0) > 0 ? 'text-orange-700' : 'text-slate-400'">
                    {{ ptk.total_jam_lembur || '0j 0m' }}
                  </span>
                  <span
                    v-if="ptk.lembur_pending_count > 0"
                    class="block mt-0.5 px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[9px] font-black"
                  >
                    {{ ptk.lembur_pending_count }} Pending
                  </span>
                </td>
                <td class="p-3.5 text-center font-mono font-black text-slate-900 bg-slate-50/70 whitespace-nowrap">
                  {{ ptk.total_jam_keseluruhan || ptk.total_jam_kerja || '0j 0m' }}
                </td>
                <td class="p-3.5">
                  <div class="flex flex-col gap-1 items-center">
                    <span class="text-xs font-black" :class="ptk.persentase_kehadiran >= 85 ? 'text-emerald-700' : ptk.persentase_kehadiran >= 75 ? 'text-amber-700' : 'text-rose-700'">
                      {{ ptk.persentase_kehadiran }}%
                    </span>
                    <div class="w-full bg-slate-100 rounded-full h-1.5 overflow-hidden">
                      <div
                        class="h-full rounded-full transition-all duration-300"
                        :class="ptk.persentase_kehadiran >= 85 ? 'bg-emerald-500' : ptk.persentase_kehadiran >= 75 ? 'bg-amber-500' : 'bg-rose-500'"
                        :style="{ width: `${Math.min(ptk.persentase_kehadiran, 100)}%` }"
                      ></div>
                    </div>
                  </div>
                </td>
                <td class="p-3.5 text-center">
                  <span
                    class="px-2 py-0.5 text-[10px] font-bold rounded-full inline-block"
                    :class="{
                      'bg-emerald-100 text-emerald-800': ptk.persentase_kehadiran >= 95,
                      'bg-teal-100 text-teal-800': ptk.persentase_kehadiran >= 85 && ptk.persentase_kehadiran < 95,
                      'bg-amber-100 text-amber-800': ptk.persentase_kehadiran >= 75 && ptk.persentase_kehadiran < 85,
                      'bg-rose-100 text-rose-800 font-black': ptk.persentase_kehadiran < 75,
                    }"
                  >
                    {{ ptk.predikat }}
                  </span>
                </td>
                <td class="p-3.5 text-center">
                  <button
                    type="button"
                    @click="selectedTeacherLogDetail = ptk"
                    class="px-2.5 py-1.5 rounded-xl bg-slate-100 hover:bg-emerald-100 text-slate-700 hover:text-emerald-800 font-bold text-[11px] transition flex items-center justify-center gap-1 w-full cursor-pointer"
                    title="Lihat riwayat log kehadiran harian guru ini"
                  >
                    <span>📋</span>
                    <span>Rincian Log</span>
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- VIEW C: PERINGKAT ABSENSI GURU & TENDIK -->
    <div v-else-if="teacherViewMode === 'ranking'" class="space-y-6">
      <div class="bg-white p-5 rounded-3xl border border-slate-100 shadow-sm space-y-4">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
          <div class="flex items-center gap-1.5 p-1 bg-slate-100 rounded-2xl w-fit">
            <button
              type="button"
              @click="rankingFilterMode = 'date_range'; fetchAttendanceRanking()"
              class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer"
              :class="rankingFilterMode === 'date_range' ? 'bg-white text-emerald-800 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
            >
              📅 Per Tanggal
            </button>
            <button
              type="button"
              @click="rankingFilterMode = 'month'; fetchAttendanceRanking()"
              class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer"
              :class="rankingFilterMode === 'month' ? 'bg-white text-emerald-800 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
            >
              🗓️ Per Bulan
            </button>
            <button
              type="button"
              @click="rankingFilterMode = 'year'; fetchAttendanceRanking()"
              class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer"
              :class="rankingFilterMode === 'year' ? 'bg-white text-emerald-800 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
            >
              📆 Per Tahun
            </button>
          </div>

          <div class="text-xs text-slate-500">
            Periode aktif:
            <span class="font-bold text-slate-800">{{ rankingData?.period?.start_date || '-' }} s/d {{ rankingData?.period?.end_date || '-' }}</span>
            <span class="ml-1.5 text-slate-400">({{ rankingData?.period?.total_hari_kerja || 0 }} hari kerja)</span>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
          <!-- Filter Tanggal -->
          <template v-if="rankingFilterMode === 'date_range'">
            <div>
              <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Tanggal Mulai</label>
              <input
                type="date"
                v-model="rankingStartDate"
                @change="fetchAttendanceRanking"
                class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold bg-slate-50 text-slate-800 focus:ring-2 focus:ring-emerald-500"
              />
            </div>
            <div>
              <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Tanggal Selesai</label>
              <input
                type="date"
                v-model="rankingEndDate"
                @change="fetchAttendanceRanking"
                class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold bg-slate-50 text-slate-800 focus:ring-2 focus:ring-emerald-500"
              />
            </div>
          </template>

          <!-- Filter Per Bulan -->
          <template v-else-if="rankingFilterMode === 'month'">
            <div>
              <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Bulan</label>
              <select
                v-model.number="rankingMonth"
                @change="fetchAttendanceRanking"
                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-emerald-500"
              >
                <option v-for="m in monthOptions" :key="m.value" :value="m.value">{{ m.label }}</option>
              </select>
            </div>
            <div>
              <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Tahun</label>
              <select
                v-model.number="rankingYear"
                @change="fetchAttendanceRanking"
                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-emerald-500"
              >
                <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
              </select>
            </div>
          </template>

          <!-- Filter Per Tahun -->
          <template v-else>
            <div class="sm:col-span-2">
              <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Tahun</label>
              <select
                v-model.number="rankingYear"
                @change="fetchAttendanceRanking"
                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-emerald-500"
              >
                <option v-for="y in yearOptions" :key="y" :value="y">Tahun {{ y }}</option>
              </select>
            </div>
          </template>

          <div>
            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Kategori PTK</label>
            <select
              v-model="rankingCategory"
              @change="fetchAttendanceRanking"
              class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-emerald-500"
            >
              <option value="">Semua Guru & Tendik</option>
              <option value="guru">Hanya Guru (Pendidik)</option>
              <option value="tendik">Hanya Tendik (Staf)</option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Cari Nama / NIP</label>
            <input
              v-model="rankingSearch"
              @keyup.enter="fetchAttendanceRanking"
              type="text"
              placeholder="Ketik nama lalu Enter..."
              class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:ring-2 focus:ring-emerald-500"
            />
          </div>

          <div>
            <button
              type="button"
              @click="fetchAttendanceRanking"
              :disabled="loadingRanking"
              class="w-full px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl font-bold text-xs transition shadow-xs flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-50"
            >
              <svg v-if="loadingRanking" class="animate-spin w-3.5 h-3.5" viewBox="0 0 24 24" fill="none">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
              </svg>
              <span>{{ loadingRanking ? 'Memuat...' : 'Tampilkan Peringkat' }}</span>
            </button>
          </div>
        </div>
      </div>

      <!-- TOP 3 PODIUM -->
      <div v-if="(rankingData?.ranking_list || []).length > 0" class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div
          v-for="(top, idx) in (rankingData?.ranking_list || []).slice(0, 3)"
          :key="`top-${top.ptk_type}-${top.ptk_id}`"
          class="bg-white rounded-3xl p-5 border shadow-sm relative overflow-hidden"
          :class="idx === 0 ? 'border-amber-300 ring-2 ring-amber-100' : idx === 1 ? 'border-slate-300' : 'border-orange-200'"
        >
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
              <div class="w-12 h-12 rounded-2xl overflow-hidden bg-slate-100 border border-slate-200 shrink-0 flex items-center justify-center font-bold text-sm text-slate-600">
                <img v-if="top.foto_path" :src="getPhotoUrl(top.foto_path)" class="w-full h-full object-cover" />
                <span v-else>{{ getInitials(top.nama_lengkap) }}</span>
              </div>
              <div class="min-w-0">
                <span
                  class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black uppercase"
                  :class="idx === 0 ? 'bg-amber-100 text-amber-800' : idx === 1 ? 'bg-slate-200 text-slate-700' : 'bg-orange-100 text-orange-800'"
                >
                  {{ idx === 0 ? '🥇 Peringkat 1' : idx === 1 ? '🥈 Peringkat 2' : '🥉 Peringkat 3' }}
                </span>
                <h4 class="text-sm font-black text-slate-900 truncate mt-1">{{ top.nama_lengkap }}</h4>
                <p class="text-[11px] text-slate-500 truncate">{{ top.peran }}</p>
              </div>
            </div>
            <div class="text-right shrink-0">
              <span class="text-xl font-black text-emerald-700 block">{{ top.persentase_kehadiran }}%</span>
              <span class="text-[10px] text-slate-400">Kehadiran</span>
            </div>
          </div>
          <div class="mt-4 pt-3 border-t border-slate-100 grid grid-cols-2 gap-2 text-xs">
            <div class="bg-slate-50 rounded-xl p-2">
              <span class="text-[10px] text-slate-400 block">Rata-rata Jam Absen</span>
              <span class="font-bold text-slate-800">{{ top.rata_rata_jam_masuk ? `${top.rata_rata_jam_masuk.slice(0, 5)} WIB` : '-' }}</span>
            </div>
            <div class="bg-slate-50 rounded-xl p-2">
              <span class="text-[10px] text-slate-400 block">Banyaknya Kehadiran</span>
              <span class="font-bold text-slate-800">{{ top.total_hadir_fisik }} / {{ rankingData?.period?.total_hari_kerja || 0 }} hari</span>
            </div>
          </div>
        </div>
      </div>

      <!-- TABEL PERINGKAT LENGKAP -->
      <div class="bg-white rounded-3xl border border-slate-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between flex-wrap gap-2">
          <div>
            <h3 class="text-sm font-black text-slate-900">Peringkat Kedisiplinan Presensi Guru & Tendik</h3>
            <p class="text-xs text-slate-500">Diurutkan dari persentase kehadiran tertinggi, banyaknya kehadiran, dan rata-rata jam absen paling awal.</p>
          </div>
          <span class="text-xs font-bold text-slate-600 bg-slate-100 px-3 py-1 rounded-full">
            Total {{ (rankingData?.ranking_list || []).length }} PTK
          </span>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="bg-slate-50 text-[10px] font-bold uppercase text-slate-400 border-b border-slate-100">
                <th class="px-4 py-3 text-center w-20">Peringkat</th>
                <th class="px-4 py-3">Guru / Tendik</th>
                <th class="px-4 py-3 text-center">Rata-rata Jam Absen</th>
                <th class="px-4 py-3 text-center">Banyaknya Kehadiran</th>
                <th class="px-4 py-3">Persentase</th>
                <th class="px-4 py-3 text-center">Predikat</th>
                <th class="px-4 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="loadingRanking">
                <td colspan="7" class="px-4 py-10 text-center text-slate-400">Memuat data peringkat absensi...</td>
              </tr>
              <tr v-else-if="(rankingData?.ranking_list || []).length === 0">
                <td colspan="7" class="px-4 py-10 text-center text-slate-400">Belum ada data presensi pada periode yang dipilih.</td>
              </tr>
              <tr
                v-for="ptk in (rankingData?.ranking_list || [])"
                :key="`rank-${ptk.ptk_type}-${ptk.ptk_id}`"
                class="hover:bg-slate-50/80 transition"
              >
                <td class="px-4 py-3 text-center">
                  <span
                    class="inline-flex items-center justify-center w-8 h-8 rounded-full font-black text-xs"
                    :class="ptk.peringkat === 1 ? 'bg-amber-100 text-amber-800 ring-2 ring-amber-300' : ptk.peringkat === 2 ? 'bg-slate-200 text-slate-800' : ptk.peringkat === 3 ? 'bg-orange-100 text-orange-800' : 'bg-slate-100 text-slate-600'"
                  >
                    #{{ ptk.peringkat }}
                  </span>
                </td>
                <td class="px-4 py-3">
                  <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl overflow-hidden bg-slate-100 border border-slate-200 shrink-0 flex items-center justify-center font-bold text-xs text-slate-500">
                      <img v-if="ptk.foto_path" :src="getPhotoUrl(ptk.foto_path)" class="w-full h-full object-cover" />
                      <span v-else>{{ getInitials(ptk.nama_lengkap) }}</span>
                    </div>
                    <div>
                      <div class="font-bold text-slate-900">{{ ptk.nama_lengkap }}</div>
                      <div class="text-[11px] text-slate-400">{{ ptk.peran }} • {{ ptk.nip }}</div>
                    </div>
                  </div>
                </td>
                <td class="px-4 py-3 text-center">
                  <div class="font-bold text-slate-800">
                    {{ ptk.rata_rata_jam_masuk ? `${ptk.rata_rata_jam_masuk.slice(0, 5)} WIB` : '-' }}
                  </div>
                  <div v-if="ptk.menit_terlambat > 0" class="text-[10px] text-amber-600 font-semibold">
                    {{ ptk.menit_terlambat }} mnt telat
                  </div>
                  <div v-else-if="ptk.rata_rata_jam_masuk" class="text-[10px] text-emerald-600 font-semibold">
                    Tepat waktu
                  </div>
                </td>
                <td class="px-4 py-3 text-center">
                  <div class="font-black text-slate-800">{{ ptk.total_hadir_fisik }} / {{ rankingData?.period?.total_hari_kerja || 0 }} hari</div>
                  <div class="text-[10px] text-slate-500 mt-0.5">
                    H: {{ ptk.hadir_tepat_waktu }} • T: {{ ptk.terlambat }} • I/S: {{ ptk.izin + ptk.sakit }} • A: {{ ptk.alpa }}
                  </div>
                </td>
                <td class="px-4 py-3 min-w-[140px]">
                  <div class="flex items-center justify-between text-xs font-bold mb-1">
                    <span class="text-emerald-700">{{ ptk.persentase_kehadiran }}%</span>
                  </div>
                  <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                    <div
                      class="h-full rounded-full transition-all"
                      :class="ptk.persentase_kehadiran >= 95 ? 'bg-emerald-500' : ptk.persentase_kehadiran >= 85 ? 'bg-sky-500' : ptk.persentase_kehadiran >= 75 ? 'bg-amber-500' : 'bg-rose-500'"
                      :style="{ width: `${Math.min(100, ptk.persentase_kehadiran)}%` }"
                    ></div>
                  </div>
                </td>
                <td class="px-4 py-3 text-center">
                  <span
                    class="px-2.5 py-1 rounded-full text-[10px] font-bold"
                    :class="ptk.persentase_kehadiran >= 95 ? 'bg-emerald-100 text-emerald-800' : ptk.persentase_kehadiran >= 85 ? 'bg-sky-100 text-sky-800' : ptk.persentase_kehadiran >= 75 ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800'"
                  >
                    {{ ptk.predikat }}
                  </span>
                </td>
                <td class="px-4 py-3 text-right">
                  <button
                    type="button"
                    @click="selectedTeacherLogDetail = ptk"
                    class="px-2.5 py-1.5 rounded-xl bg-slate-100 hover:bg-emerald-100 text-slate-700 hover:text-emerald-800 font-bold text-[11px] transition cursor-pointer"
                  >
                    📋 Log
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- MODAL RINCIAN LOG PRESENSI HARIAN PTK -->
    <div
      v-if="selectedTeacherLogDetail"
      class="fixed inset-0 bg-black/60 flex items-center justify-center z-50 p-4 backdrop-blur-xs"
      @click="selectedTeacherLogDetail = null"
    >
      <div class="max-w-4xl w-full bg-white rounded-3xl overflow-hidden p-6 shadow-2xl space-y-5" @click.stop>
        <div class="flex items-center justify-between pb-4 border-b border-slate-100">
          <div class="flex items-center gap-3">
            <div class="w-12 h-12 rounded-2xl overflow-hidden bg-slate-100 border border-slate-200 shrink-0 flex items-center justify-center font-bold text-sm text-slate-500 shadow-2xs">
              <img v-if="selectedTeacherLogDetail.foto_path" :src="getPhotoUrl(selectedTeacherLogDetail.foto_path)" class="w-full h-full object-cover" />
              <span v-else>{{ getInitials(selectedTeacherLogDetail.nama_lengkap) }}</span>
            </div>
            <div>
              <h4 class="text-base font-black text-slate-900">{{ selectedTeacherLogDetail.nama_lengkap }}</h4>
              <p class="text-xs text-slate-400">
                NIP: <span class="font-semibold text-slate-700">{{ selectedTeacherLogDetail.nip || selectedTeacherLogDetail.nik || '-' }}</span> •
                Peran: <span class="font-semibold text-slate-700">{{ selectedTeacherLogDetail.peran }}</span>
              </p>
            </div>
          </div>
          <button @click="selectedTeacherLogDetail = null" class="text-slate-400 hover:text-slate-700 font-bold text-2xl p-1 cursor-pointer">&times;</button>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-6 gap-2 text-center text-xs">
          <div class="p-2.5 bg-emerald-50 rounded-xl border border-emerald-100">
            <span class="text-[10px] font-bold text-emerald-600 block">Hadir Tepat Waktu</span>
            <span class="text-base font-black text-emerald-800">{{ selectedTeacherLogDetail.hadir_tepat_waktu }}</span>
          </div>
          <div class="p-2.5 bg-amber-50 rounded-xl border border-amber-100">
            <span class="text-[10px] font-bold text-amber-600 block">Terlambat</span>
            <span class="text-base font-black text-amber-800">{{ selectedTeacherLogDetail.terlambat }}</span>
          </div>
          <div class="p-2.5 bg-sky-50 rounded-xl border border-sky-100">
            <span class="text-[10px] font-bold text-sky-600 block">Izin / Sakit</span>
            <span class="text-base font-black text-sky-800">{{ selectedTeacherLogDetail.izin + selectedTeacherLogDetail.sakit }}</span>
          </div>
          <div class="p-2.5 bg-teal-50 rounded-xl border border-teal-100">
            <span class="text-[10px] font-bold text-teal-600 block">Jam Reguler</span>
            <span class="text-sm font-black text-teal-800 font-mono">{{ selectedTeacherLogDetail.total_jam_kerja || '0j 0m' }}</span>
          </div>
          <div class="p-2.5 bg-orange-50 rounded-xl border border-orange-100">
            <span class="text-[10px] font-bold text-orange-600 block">Lembur Disetujui</span>
            <span class="text-sm font-black text-orange-800 font-mono">{{ selectedTeacherLogDetail.total_jam_lembur || '0j 0m' }}</span>
          </div>
          <div class="p-2.5 bg-purple-50 rounded-xl border border-purple-100">
            <span class="text-[10px] font-bold text-purple-600 block">% Kehadiran</span>
            <span class="text-base font-black text-purple-800">{{ selectedTeacherLogDetail.persentase_kehadiran }}%</span>
          </div>
        </div>

        <div>
          <span class="text-xs font-bold text-slate-700 block mb-2">Riwayat Log Kehadiran pada Periode Terpilih:</span>
          <div class="max-h-72 overflow-y-auto border border-slate-100 rounded-2xl">
            <table class="w-full text-left text-xs">
              <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-400 sticky top-0">
                <tr>
                  <th class="p-2.5 text-center">Tanggal</th>
                  <th class="p-2.5 text-center">Status</th>
                  <th class="p-2.5 text-center">Jam Masuk</th>
                  <th class="p-2.5 text-center">Jam Pulang</th>
                  <th class="p-2.5 text-center">Jam Kerja</th>
                  <th class="p-2.5">Lembur & Validasi</th>
                  <th class="p-2.5">Keterangan</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-if="!selectedTeacherLogDetail.logs || selectedTeacherLogDetail.logs.length === 0">
                  <td colspan="7" class="p-6 text-center text-slate-400">Belum ada catatan presensi dalam rentang waktu ini.</td>
                </tr>
                <tr v-for="log in selectedTeacherLogDetail.logs" :key="`log-${log.id}`" class="hover:bg-slate-50">
                  <td class="p-2.5 text-center font-bold text-slate-700 whitespace-nowrap">{{ log.tanggal }}</td>
                  <td class="p-2.5 text-center">
                    <span
                      class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase"
                      :class="{
                        'bg-emerald-100 text-emerald-800': log.status === 'hadir' && !log.is_terlambat,
                        'bg-amber-100 text-amber-900': log.status === 'terlambat' || log.is_terlambat,
                        'bg-sky-100 text-sky-800': log.status === 'izin',
                        'bg-purple-100 text-purple-800': log.status === 'sakit',
                        'bg-indigo-100 text-indigo-800': log.status === 'dinas',
                        'bg-rose-100 text-rose-800': log.status === 'alpa',
                      }"
                    >
                      {{ log.status }}
                      <span v-if="log.is_terlambat && log.menit_keterlambatan" class="text-[8px]">
                        (+{{ log.menit_keterlambatan }}m)
                      </span>
                    </span>
                  </td>
                  <td class="p-2.5 text-center font-mono text-slate-600 whitespace-nowrap">{{ log.jam_masuk || '-' }}</td>
                  <td class="p-2.5 text-center font-mono text-slate-600 whitespace-nowrap">
                    <span>{{ log.jam_keluar || '-' }}</span>
                    <span
                      v-if="log.auto_checkout"
                      class="block mt-0.5 px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 text-[9px] font-sans font-bold"
                      title="Otomatis ditutup sistem pukul 15:00"
                    >
                      Auto 15:00
                    </span>
                  </td>
                  <td class="p-2.5 text-center font-mono font-bold text-teal-700 whitespace-nowrap">
                    {{ log.jam_kerja_label || '0j 0m' }}
                  </td>
                  <td class="p-2.5 min-w-[190px]">
                    <div v-if="log.lembur_diajukan" class="space-y-1">
                      <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="font-mono font-bold text-orange-700 text-[11px]">
                          {{ String(log.lembur_jam_mulai || '15:00').slice(0, 5) }}-{{ String(log.lembur_jam_selesai || '').slice(0, 5) }}
                          ({{ log.lembur_durasi_label }})
                        </span>
                        <span
                          class="px-1.5 py-0.5 rounded-full text-[9px] font-black uppercase"
                          :class="{
                            'bg-amber-100 text-amber-800': log.lembur_status === 'pending',
                            'bg-emerald-100 text-emerald-800': log.lembur_status === 'approved',
                            'bg-rose-100 text-rose-800': log.lembur_status === 'rejected',
                          }"
                        >
                          {{ log.lembur_status === 'approved' ? 'Disetujui' : log.lembur_status === 'rejected' ? 'Ditolak' : 'Menunggu' }}
                        </span>
                      </div>
                      <p v-if="log.lembur_alasan" class="text-[10px] text-slate-500 line-clamp-2">{{ log.lembur_alasan }}</p>
                      <p v-if="log.lembur_catatan_kepsek" class="text-[10px] text-indigo-600 italic">Kepsek: {{ log.lembur_catatan_kepsek }}</p>
                      <div v-if="log.lembur_status === 'pending'" class="flex items-center gap-1 pt-0.5">
                        <button
                          type="button"
                          :disabled="processingOvertimeId === log.id"
                          @click="reviewOvertime(log, 'approved')"
                          class="px-2 py-0.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-bold disabled:opacity-50 cursor-pointer"
                        >
                          Setujui
                        </button>
                        <button
                          type="button"
                          :disabled="processingOvertimeId === log.id"
                          @click="reviewOvertime(log, 'rejected')"
                          class="px-2 py-0.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[10px] font-bold disabled:opacity-50 cursor-pointer"
                        >
                          Tolak
                        </button>
                      </div>
                    </div>
                    <span v-else class="text-slate-300">-</span>
                  </td>
                  <td class="p-2.5 text-slate-500 max-w-xs truncate">{{ log.keterangan || '-' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="flex justify-end pt-2">
          <button
            @click="selectedTeacherLogDetail = null"
            class="px-5 py-2.5 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800 transition cursor-pointer"
          >
            Tutup Rincian
          </button>
        </div>
      </div>
    </div>

    <!-- MODAL FOTO SELFIE PRESENSI -->
    <div
      v-if="selectedTeacherSelfie"
      class="fixed inset-0 bg-black/85 flex items-center justify-center z-50 p-4 backdrop-blur-xs"
      @click="selectedTeacherSelfie = null"
    >
      <div class="max-w-md w-full bg-slate-900 rounded-3xl overflow-hidden p-4 shadow-2xl space-y-3" @click.stop>
        <div class="flex items-center justify-between text-white border-b border-slate-800 pb-2">
          <div>
            <h4 class="text-sm font-bold text-white">Foto Masuk Presensi</h4>
            <p class="text-xs text-slate-400">{{ selectedTeacherSelfieName }}</p>
          </div>
          <button @click="selectedTeacherSelfie = null" class="text-white hover:text-slate-300 font-bold text-xl p-1 cursor-pointer">&times;</button>
        </div>
        <div class="flex items-center justify-center max-h-[70vh] overflow-hidden rounded-2xl bg-black">
          <img :src="selectedTeacherSelfie" alt="Selfie Presensi" class="w-full h-auto max-h-[70vh] object-contain rounded-xl" />
        </div>
        <div class="flex justify-end pt-1">
          <button @click="selectedTeacherSelfie = null" class="px-4 py-1.5 rounded-xl bg-slate-800 text-white font-bold hover:bg-slate-700 text-xs cursor-pointer">
            Tutup
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
