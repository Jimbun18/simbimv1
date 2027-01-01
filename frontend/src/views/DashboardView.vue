<script setup lang="ts">
import { ref, onMounted } from 'vue'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const loading = ref(false)
const errorMessage = ref('')
const data = ref<any>(null)
const lastUpdated = ref('')

const fetchDashboard = async () => {
  loading.value = true
  errorMessage.value = ''
  try {
    const res = await api.get('/dashboard/summary')
    if (res.data?.success) {
      data.value = res.data.data
      lastUpdated.value = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })
    }
  } catch (err: any) {
    errorMessage.value = err.response?.data?.message || 'Gagal memuat ringkasan dashboard.'
  } finally {
    loading.value = false
  }
}

const formatDate = (dateStr?: string) => {
  if (!dateStr) return ''
  try {
    return new Date(dateStr).toLocaleDateString('id-ID', {
      day: 'numeric',
      month: 'long',
      year: 'numeric',
    })
  } catch {
    return dateStr
  }
}

const formatRupiah = (val?: number) => {
  const num = Number(val || 0)
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(num)
}

onMounted(fetchDashboard)
</script>

<template>
  <div class="space-y-6 pb-12">
    <!-- Alert Error Banner -->
    <div
      v-if="errorMessage"
      class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-900 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 shadow-xs"
    >
      <span class="text-xs sm:text-sm font-medium">{{ errorMessage }}</span>
      <button
        @click="fetchDashboard"
        :disabled="loading"
        class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold cursor-pointer disabled:opacity-50"
      >
        {{ loading ? 'Memuat...' : 'Coba Lagi' }}
      </button>
    </div>

    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-emerald-800 via-emerald-700 to-teal-800 rounded-2xl p-5 sm:p-6 text-white shadow-lg relative overflow-hidden">
      <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="max-w-2xl">
          <span class="inline-block px-3 py-1 bg-white/10 rounded-full text-[10.5px] font-semibold uppercase tracking-wider text-emerald-100 mb-2 border border-white/20">
            Dashboard Bidang Kerja
          </span>
          <h1 class="text-xl sm:text-2xl font-black tracking-tight leading-tight">
            Selamat Datang, {{ auth.userName }}!
          </h1>
          <p class="text-emerald-100 text-xs sm:text-sm mt-1">
            Ringkasan operasional SDI Bina Insan Mandiri per bidang kerja. Klik setiap kartu untuk langsung membuka menunya.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs font-medium text-emerald-100 shrink-0">
          <span class="bg-black/20 px-3 py-1.5 rounded-xl border border-white/10">
            {{ data?.hari || 'Hari Ini' }}, {{ formatDate(data?.tanggal) || '-' }}
          </span>
          <button
            type="button"
            @click="fetchDashboard"
            :disabled="loading"
            class="bg-black/20 hover:bg-black/35 px-3 py-1.5 rounded-xl border border-white/10 transition cursor-pointer flex items-center gap-1.5"
          >
            <svg :class="{ 'animate-spin': loading }" class="w-3.5 h-3.5 text-emerald-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
            </svg>
            <span>{{ lastUpdated ? `Update ${lastUpdated}` : 'Muat Ulang' }}</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Loading Skeleton -->
    <div v-if="loading && !data" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 animate-pulse">
      <div v-for="i in 8" :key="i" class="h-28 bg-slate-200 rounded-2xl"></div>
    </div>

    <template v-else-if="data">
      <!-- BIDANG 1: PRESENSI & KEDISIPLINAN -->
      <section class="space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-xs font-black uppercase tracking-wider text-slate-600">
            1. Presensi & Kedisiplinan Hari Ini
          </h2>
          <router-link to="/attendance-management" class="text-[11px] font-bold text-emerald-700 hover:underline">
            Buka Rekap Presensi →
          </router-link>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <router-link
            to="/attendance-management?tab=teachers"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-emerald-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Presensi Guru & Tendik</span>
              <span class="text-xs font-bold text-emerald-600 group-hover:translate-x-0.5 transition">Buka →</span>
            </div>
            <div class="flex items-baseline gap-2 mt-2">
              <span class="text-3xl font-black text-slate-900">{{ data.kehadiran_hari_ini?.guru?.persentase_kehadiran ?? 0 }}%</span>
              <span class="text-xs text-slate-500 font-medium">
                ({{ data.kehadiran_hari_ini?.guru?.hadir ?? 0 }} / {{ data.kehadiran_hari_ini?.guru?.total ?? 0 }})
              </span>
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 flex flex-wrap gap-3 text-[11px] font-semibold">
              <span class="text-emerald-700">Tepat Waktu: {{ data.kehadiran_hari_ini?.guru?.tepat_waktu ?? 0 }}</span>
              <span class="text-amber-600">Terlambat: {{ data.kehadiran_hari_ini?.guru?.terlambat ?? 0 }}</span>
              <span class="text-slate-500">Belum Hadir: {{ data.kehadiran_hari_ini?.guru?.belum_hadir ?? 0 }}</span>
            </div>
          </router-link>

          <router-link
            to="/attendance-management?tab=student_recap"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-emerald-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Presensi Siswa Hari Ini</span>
              <span class="text-xs font-bold text-emerald-600 group-hover:translate-x-0.5 transition">Buka →</span>
            </div>
            <div class="flex items-baseline gap-2 mt-2">
              <span class="text-3xl font-black text-slate-900">{{ data.kehadiran_hari_ini?.siswa?.persentase_kehadiran ?? 0 }}%</span>
              <span class="text-xs text-slate-500 font-medium">
                ({{ data.kehadiran_hari_ini?.siswa?.hadir ?? 0 }} hadir dari {{ data.kehadiran_hari_ini?.siswa?.total_tercatat ?? 0 }} tercatat)
              </span>
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 flex flex-wrap gap-3 text-[11px] font-semibold">
              <span class="text-amber-600">Sakit: {{ data.kehadiran_hari_ini?.siswa?.sakit ?? 0 }}</span>
              <span class="text-blue-600">Izin: {{ data.kehadiran_hari_ini?.siswa?.izin ?? 0 }}</span>
              <span class="text-rose-600">Alpa: {{ data.kehadiran_hari_ini?.siswa?.alpa ?? 0 }}</span>
            </div>
          </router-link>
        </div>
      </section>

      <!-- BIDANG 2: KURIKULUM, KBM & JURNAL HARIAN -->
      <section class="space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-xs font-black uppercase tracking-wider text-slate-600">
            2. Kurikulum, KBM & Jurnal Harian
          </h2>
          <router-link to="/rekap-jurnal-guru" class="text-[11px] font-bold text-emerald-700 hover:underline">
            Buka Rekap Jurnal Tendik →
          </router-link>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          <router-link
            to="/rekap-jurnal-guru"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-blue-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Jurnal Harian Tendik</span>
              <span class="text-xs font-bold text-blue-600 group-hover:translate-x-0.5 transition">Lihat →</span>
            </div>
            <div class="flex items-baseline gap-2 mt-2">
              <span class="text-3xl font-black text-slate-900">
                {{ (data.jurnal_hari_ini?.terkirim ?? 0) + (data.jurnal_hari_ini?.ditinjau ?? 0) }}
              </span>
              <span class="text-xs text-slate-500 font-medium">/ {{ data.jurnal_hari_ini?.total_guru ?? 0 }} guru terkirim</span>
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 flex flex-wrap gap-3 text-[11px] font-semibold">
              <span class="text-blue-700">Terkirim: {{ data.jurnal_hari_ini?.terkirim ?? 0 }}</span>
              <span class="text-emerald-700">Ditinjau: {{ data.jurnal_hari_ini?.ditinjau ?? 0 }}</span>
              <span class="text-amber-600">Draft: {{ data.jurnal_hari_ini?.draft ?? 0 }}</span>
            </div>
          </router-link>

          <router-link
            to="/attendance-management?tab=kbm"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-blue-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Kepatuhan Bukti KBM</span>
              <span class="text-xs font-bold text-blue-600 group-hover:translate-x-0.5 transition">Buka →</span>
            </div>
            <div class="flex items-baseline gap-2 mt-2">
              <span class="text-3xl font-black text-slate-900">{{ data.kehadiran_hari_ini?.bukti_mengajar?.persentase_kepatuhan ?? 0 }}%</span>
              <span class="text-xs text-slate-500 font-medium">
                ({{ data.kehadiran_hari_ini?.bukti_mengajar?.sudah_upload ?? 0 }} / {{ data.kehadiran_hari_ini?.bukti_mengajar?.total_sesi ?? 0 }} sesi)
              </span>
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 text-[11px] text-slate-500 font-medium">
              Tersinkron otomatis dari Jurnal Harian Guru
            </div>
          </router-link>

          <router-link
            to="/classes-schedules"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-blue-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Rombel & Jadwal KBM</span>
              <span class="text-xs font-bold text-blue-600 group-hover:translate-x-0.5 transition">Atur →</span>
            </div>
            <div class="text-3xl font-black text-slate-900 mt-2">{{ data.akademik?.total_kelas ?? 0 }} <span class="text-sm font-semibold text-slate-500">rombel aktif</span></div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 text-[11px] text-slate-500 font-medium">
              Kelola kelas, mapel, pembagian mengajar & jadwal
            </div>
          </router-link>
        </div>
      </section>

      <!-- BIDANG 3: KESISWAAN, TAHFIDZ & BK -->
      <section class="space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-xs font-black uppercase tracking-wider text-slate-600">
            3. Kesiswaan, Tahfidz, PPDB & BK
          </h2>
          <router-link to="/students" class="text-[11px] font-bold text-emerald-700 hover:underline">
            Buka Data Siswa →
          </router-link>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <router-link
            to="/students"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-indigo-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Siswa Aktif</span>
              <span class="text-xs font-bold text-indigo-600 group-hover:translate-x-0.5 transition">→</span>
            </div>
            <div class="text-3xl font-black text-slate-900 mt-2">{{ data.akademik?.total_siswa ?? 0 }}</div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 flex justify-between text-[11px] text-slate-500 font-semibold">
              <span>L: {{ data.akademik?.siswa_laki ?? 0 }}</span>
              <span>P: {{ data.akademik?.siswa_perempuan ?? 0 }}</span>
            </div>
          </router-link>

          <router-link
            to="/kelompok-tahfidz"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-indigo-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Kelompok Program</span>
              <span class="text-xs font-bold text-indigo-600 group-hover:translate-x-0.5 transition">→</span>
            </div>
            <div class="text-3xl font-black text-slate-900 mt-2">
              {{ (data.kesiswaan?.kelompok_tahfidz ?? 0) + (data.kesiswaan?.kelompok_calistung ?? 0) }}
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 flex justify-between text-[11px] text-slate-500 font-semibold">
              <span>Tahfidz: {{ data.kesiswaan?.kelompok_tahfidz ?? 0 }}</span>
              <span>Calistung: {{ data.kesiswaan?.kelompok_calistung ?? 0 }}</span>
            </div>
          </router-link>

          <router-link
            to="/ppdb-management"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-indigo-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">PPDB Online</span>
              <span class="text-xs font-bold text-indigo-600 group-hover:translate-x-0.5 transition">→</span>
            </div>
            <div class="text-3xl font-black text-slate-900 mt-2">{{ data.kesiswaan?.ppdb_total ?? 0 }}</div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 text-[11px] text-indigo-700 font-semibold">
              Menunggu verifikasi: {{ data.kesiswaan?.ppdb_baru ?? 0 }}
            </div>
          </router-link>

          <router-link
            to="/observations"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-indigo-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Observasi & BK</span>
              <span class="text-xs font-bold text-indigo-600 group-hover:translate-x-0.5 transition">→</span>
            </div>
            <div class="text-3xl font-black text-slate-900 mt-2">{{ data.bk?.belum_dilihat_bk ?? 0 }}</div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 text-[11px] text-slate-500 font-semibold">
              Belum dilihat BK • Kasus aktif: {{ data.bk?.kasus_aktif ?? 0 }}
            </div>
          </router-link>
        </div>
      </section>

      <!-- BIDANG 4: KEUANGAN & SPP -->
      <section class="space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-xs font-black uppercase tracking-wider text-slate-600">
            4. Keuangan & SPP Bulan Ini
          </h2>
          <router-link to="/finance" class="text-[11px] font-bold text-emerald-700 hover:underline">
            Buka Keuangan & SPP →
          </router-link>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <router-link
            to="/finance"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-amber-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Tagihan & Pembayaran SPP</span>
              <span class="text-xs font-bold text-amber-600 group-hover:translate-x-0.5 transition">Buka →</span>
            </div>
            <div class="flex items-baseline gap-2 mt-2">
              <span class="text-3xl font-black text-slate-900">{{ data.keuangan_bulan_ini?.persentase_tercapai ?? 0 }}%</span>
              <span class="text-xs text-slate-500">terbayar</span>
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 flex flex-wrap justify-between gap-2 text-[11px] font-semibold">
              <span class="text-emerald-700">Terbayar: {{ formatRupiah(data.keuangan_bulan_ini?.total_terbayar) }}</span>
              <span class="text-rose-600">Sisa: {{ formatRupiah(data.keuangan_bulan_ini?.sisa_tagihan) }}</span>
            </div>
          </router-link>

          <router-link
            to="/finance"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-amber-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Arus Kas Bulan Ini</span>
              <span class="text-xs font-bold text-amber-600 group-hover:translate-x-0.5 transition">Buka →</span>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 mt-2">
              {{ formatRupiah(data.keuangan_bulan_ini?.saldo_kas) }}
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 flex flex-wrap justify-between gap-2 text-[11px] font-semibold">
              <span class="text-emerald-700">Masuk: {{ formatRupiah(data.keuangan_bulan_ini?.kas_masuk) }}</span>
              <span class="text-rose-600">Keluar: {{ formatRupiah(data.keuangan_bulan_ini?.kas_keluar) }}</span>
            </div>
          </router-link>
        </div>
      </section>

      <!-- BIDANG 5: TATA USAHA, KEPEGAWAIAN & ASET -->
      <section class="space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-xs font-black uppercase tracking-wider text-slate-600">
            5. Tata Usaha, Kepegawaian & Aset
          </h2>
          <router-link to="/assets" class="text-[11px] font-bold text-emerald-700 hover:underline">
            Buka Inventaris Aset →
          </router-link>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <router-link
            to="/teachers"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-teal-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Guru & Tendik</span>
              <span class="text-xs font-bold text-teal-600 group-hover:translate-x-0.5 transition">Buka →</span>
            </div>
            <div class="text-3xl font-black text-slate-900 mt-2">
              {{ (data.akademik?.total_guru ?? 0) + (data.akademik?.total_tendik ?? 0) }}
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 flex gap-4 text-[11px] text-slate-500 font-semibold">
              <span>Guru: {{ data.akademik?.total_guru ?? 0 }}</span>
              <span>Tendik: {{ data.akademik?.total_tendik ?? 0 }}</span>
            </div>
          </router-link>

          <router-link
            to="/assets"
            class="group bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-teal-300 transition block"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Sarpras & Inventaris Aset</span>
              <span class="text-xs font-bold text-teal-600 group-hover:translate-x-0.5 transition">Buka →</span>
            </div>
            <div class="flex items-baseline gap-2 mt-2">
              <span class="text-3xl font-black text-slate-900">{{ data.sarpras?.total_aset ?? 0 }}</span>
              <span class="text-xs text-slate-500">unit ({{ formatRupiah(data.sarpras?.total_nilai) }})</span>
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 flex flex-wrap gap-3 text-[11px] font-semibold">
              <span class="text-amber-600">Rusak Ringan: {{ data.sarpras?.rusak_ringan ?? 0 }}</span>
              <span class="text-rose-600">Rusak Berat: {{ data.sarpras?.rusak_berat ?? 0 }}</span>
              <span class="text-blue-600">Dipinjam: {{ data.sarpras?.sedang_dipinjam ?? 0 }}</span>
            </div>
          </router-link>
        </div>
      </section>

      <!-- AKTIVITAS TERKINI -->
      <section v-if="data.aktivitas_terbaru?.length" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
          <h2 class="text-xs font-black uppercase tracking-wider text-slate-600">Aktivitas Terkini Sistem</h2>
        </div>
        <div class="divide-y divide-slate-100 max-h-72 overflow-y-auto text-xs">
          <div v-for="log in data.aktivitas_terbaru" :key="log.id" class="px-5 py-2.5 flex items-start justify-between gap-3">
            <div class="min-w-0">
              <span class="font-bold text-slate-800">{{ log.user || 'Sistem' }}</span>
              <span class="text-slate-600"> — {{ log.keterangan || log.aksi }}</span>
            </div>
            <span class="text-[10.5px] font-mono text-slate-400 whitespace-nowrap shrink-0">
              {{ log.waktu || log.waktu_lengkap || '-' }}
            </span>
          </div>
        </div>
      </section>
    </template>
  </div>
</template>
