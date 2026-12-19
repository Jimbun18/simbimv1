<script setup lang="ts">
import { ref, computed, watch, onMounted, nextTick } from 'vue'
import api from '../../services/api'

const props = defineProps<{
  classes: any[]
  selectedClassId: string | number
}>()

const emit = defineEmits<{
  (e: 'update:selectedClassId', val: string | number): void
  (e: 'notify', text: string, type?: 'success' | 'error' | 'warning'): void
}>()

const classIdModel = computed({
  get: () => props.selectedClassId,
  set: (v) => emit('update:selectedClassId', v),
})

const loading = ref(false)
const exportingAll = ref(false)
const exportingStudentId = ref<number | null>(null)
const tanggalRapor = ref('Purwokerto, 20 Desember 2026')
const searchQuery = ref('')
const rows = ref<any[]>([])
const kepalaSekolahNama = ref('Yuniatul Inayah, A.Md., S.Pd.')
const className = ref('')
const previewRow = ref<any | null>(null)
const printRows = ref<any[]>([])

const triggerPrint = async (list: any[]) => {
  if (!list || list.length === 0) return
  printRows.value = list
  await nextTick()
  setTimeout(() => {
    window.print()
  }, 150)
}

const filteredRows = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  if (!q) return rows.value
  return rows.value.filter(
    (r) =>
      (r.nama_lengkap || '').toLowerCase().includes(q) ||
      (r.nis || '').toLowerCase().includes(q) ||
      (r.nisn || '').toLowerCase().includes(q)
  )
})

const loadIdentities = async () => {
  if (!classIdModel.value) return
  loading.value = true
  try {
    const res = await api.get('/report-cards/student-identity', {
      params: { class_id: classIdModel.value },
    })
    if (res.data?.success) {
      rows.value = res.data.data?.rows || []
      kepalaSekolahNama.value = res.data.data?.kepala_sekolah_nama || 'Yuniatul Inayah, A.Md., S.Pd.'
      className.value = res.data.data?.class_name || ''
    }
  } catch (err: any) {
    emit('notify', err.response?.data?.message || 'Gagal memuat data identitas murid.', 'error')
  } finally {
    loading.value = false
  }
}

const downloadPdf = async (studentId?: number, studentName?: string) => {
  if (!classIdModel.value) return
  if (studentId) {
    exportingStudentId.value = studentId
  } else {
    exportingAll.value = true
  }

  try {
    const res = await api.get('/report-cards/student-identity/export-pdf', {
      params: {
        class_id: classIdModel.value,
        student_id: studentId || undefined,
        tanggal_rapor: tanggalRapor.value.trim() || 'Purwokerto, 20 Desember 2026',
      },
      responseType: 'blob',
    })

    const blob = new Blob([res.data], { type: 'application/pdf' })
    const url = window.URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    const safeBase = studentId && studentName
      ? `Identitas_Murid_${studentName.replace(/[^a-zA-Z0-9_-]/g, '_')}`
      : `Identitas_Murid_${(className.value || 'Kelas').replace(/[^a-zA-Z0-9_-]/g, '_')}`
    link.setAttribute('download', `${safeBase}.pdf`)
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.URL.revokeObjectURL(url)

    emit('notify', studentId ? 'PDF Identitas Murid berhasil diunduh.' : 'PDF Identitas seluruh siswa kelas berhasil diunduh dalam 1 file.', 'success')
  } catch (err: any) {
    emit('notify', err.response?.data?.message || 'Gagal mengexport PDF Identitas Murid.', 'error')
  } finally {
    exportingStudentId.value = null
    exportingAll.value = false
  }
}

watch(
  () => props.selectedClassId,
  (newId) => {
    if (newId) loadIdentities()
  }
)

onMounted(() => {
  if (props.selectedClassId) {
    loadIdentities()
  }
})
</script>

<template>
  <div>
  <div class="space-y-4 print:hidden">
    <!-- HEADER -->
    <div class="bg-white rounded-2xl p-4 sm:p-5 border border-slate-200/80 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
      <div class="flex items-center gap-3">
        <div class="w-11 h-11 rounded-2xl bg-indigo-500/10 text-indigo-600 flex items-center justify-center text-2xl shrink-0">
          🪪
        </div>
        <div>
          <h1 class="text-lg font-black text-slate-900 tracking-tight">Cover Rapor — Identitas Murid</h1>
          <p class="text-xs text-slate-500 mt-0.5">
            Cetak / Export PDF halaman identitas murid satuan maupun seluruh kelas dalam 1 file PDF (beda halaman per siswa).
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2 shrink-0">
        <button
          type="button"
          @click="triggerPrint(filteredRows)"
          :disabled="loading || filteredRows.length === 0"
          class="px-4 py-2.5 bg-slate-800 hover:bg-slate-900 text-white rounded-xl font-bold text-xs transition shadow-sm flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50 shrink-0"
        >
          <span>🖨️</span>
          <span>Cetak Semua ({{ filteredRows.length }})</span>
        </button>
        <button
          type="button"
          @click="downloadPdf()"
          :disabled="exportingAll || loading || rows.length === 0"
          class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs transition shadow-sm flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50 shrink-0"
        >
          <span>📄</span>
          <span>{{ exportingAll ? 'Membuat PDF...' : 'Export PDF Semua Siswa (1 File)' }}</span>
        </button>
      </div>
    </div>

    <!-- FILTER BAR -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-2xs grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
      <div>
        <label class="block font-bold text-slate-600 mb-1">Kelas</label>
        <select
          v-model="classIdModel"
          class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold text-slate-800 bg-slate-50/70 focus:outline-none focus:ring-2 focus:ring-emerald-500"
        >
          <option v-for="cl in classes" :key="cl.id" :value="cl.id">{{ cl.nama_kelas || cl.nama }}</option>
        </select>
      </div>
      <div>
        <label class="block font-bold text-slate-600 mb-1">Tanggal Rapor (Semua Siswa)</label>
        <input
          v-model="tanggalRapor"
          type="text"
          placeholder="Contoh: Purwokerto, 20 Desember 2026"
          class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold text-slate-800 bg-slate-50/70 focus:outline-none focus:ring-2 focus:ring-emerald-500"
        />
      </div>
      <div>
        <label class="block font-bold text-slate-600 mb-1">Cari Murid / NIS / NISN</label>
        <input
          v-model="searchQuery"
          type="text"
          placeholder="Ketik nama, NIS, atau NISN..."
          class="w-full border border-slate-200 rounded-xl px-3 py-2 text-slate-800 bg-slate-50/70 focus:outline-none focus:ring-2 focus:ring-emerald-500"
        />
      </div>
    </div>

    <!-- TABLE -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
      <div v-if="loading" class="py-16 text-center text-slate-500 text-xs font-bold">
        Memuat data Identitas Murid...
      </div>
      <div v-else-if="filteredRows.length === 0" class="py-16 text-center text-slate-400 text-xs">
        Tidak ada siswa aktif di kelas ini.
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
          <thead>
            <tr class="bg-slate-100 border-b border-slate-200 text-slate-700 font-bold">
              <th class="py-3 px-3 w-10 text-center">No</th>
              <th class="py-3 px-3">Nama Murid</th>
              <th class="py-3 px-3">NIS / NISN</th>
              <th class="py-3 px-3">TTL</th>
              <th class="py-3 px-3">Orang Tua (Ayah / Ibu)</th>
              <th class="py-3 px-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="(st, idx) in filteredRows" :key="st.student_id" class="hover:bg-slate-50/80">
              <td class="py-3 px-3 text-center text-slate-500 font-semibold">{{ idx + 1 }}</td>
              <td class="py-3 px-3 font-bold text-slate-900">{{ st.nama_lengkap }}</td>
              <td class="py-3 px-3 text-slate-600">
                <div>NIS: {{ st.nis }}</div>
                <div class="text-[11px] text-slate-400">NISN: {{ st.nisn }}</div>
              </td>
              <td class="py-3 px-3 text-slate-700">{{ st.ttl }}</td>
              <td class="py-3 px-3 text-slate-700">
                <div>Ayah: {{ st.nama_ayah }}</div>
                <div class="text-[11px] text-slate-500">Ibu: {{ st.nama_ibu }}</div>
              </td>
              <td class="py-3 px-3 text-right whitespace-nowrap">
                <div class="inline-flex items-center gap-1.5">
                  <button
                    type="button"
                    @click="previewRow = st"
                    class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px] cursor-pointer"
                  >
                    👁️ Preview
                  </button>
                  <button
                    type="button"
                    @click="triggerPrint([st])"
                    class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white font-bold text-[11px] cursor-pointer"
                  >
                    🖨️ Cetak
                  </button>
                  <button
                    type="button"
                    @click="downloadPdf(st.student_id, st.nama_lengkap)"
                    :disabled="exportingStudentId === st.student_id || exportingAll"
                    class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] cursor-pointer disabled:opacity-50"
                  >
                    {{ exportingStudentId === st.student_id ? 'Mengunduh...' : '📄 Export PDF' }}
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- MODAL PREVIEW -->
    <div v-if="previewRow" class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 backdrop-blur-xs" @click="previewRow = null">
      <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden shadow-2xl" @click.stop>
        <div class="px-5 py-3.5 bg-slate-900 text-white flex items-center justify-between">
          <span class="font-bold text-sm">Pratinjau Identitas Murid — {{ previewRow.nama_lengkap }}</span>
          <div class="flex items-center gap-2">
            <button
              type="button"
              @click="triggerPrint([previewRow])"
              class="px-3 py-1.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-xs font-bold cursor-pointer"
            >
              🖨️ Cetak
            </button>
            <button
              type="button"
              @click="downloadPdf(previewRow.student_id, previewRow.nama_lengkap)"
              class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer"
            >
              📄 Export PDF
            </button>
            <button type="button" @click="previewRow = null" class="text-white/80 hover:text-white text-xl font-bold px-1 cursor-pointer">&times;</button>
          </div>
        </div>
        <div class="p-8 overflow-y-auto text-black text-xs leading-relaxed" style="font-family: Arial, Helvetica, sans-serif;">
          <h2 class="text-center font-bold text-sm tracking-wide mb-5">IDENTITAS MURID</h2>
          <table class="w-full border-collapse">
            <tbody>
              <tr><td class="w-6 py-0.5">1.</td><td class="w-48 py-0.5">Nama Murid</td><td class="w-3 text-center">:</td><td class="py-0.5">{{ previewRow.nama_lengkap }}</td></tr>
              <tr><td class="py-0.5">2.</td><td class="py-0.5">NIS</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.nis }}</td></tr>
              <tr><td class="py-0.5">3.</td><td class="py-0.5">NISN</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.nisn }}</td></tr>
              <tr><td class="py-0.5">4.</td><td class="py-0.5">Tempat, Tanggal Lahir</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.ttl }}</td></tr>
              <tr><td class="py-0.5">5.</td><td class="py-0.5">Jenis Kelamin</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.jenis_kelamin }}</td></tr>
              <tr><td class="py-0.5">6.</td><td class="py-0.5">Agama</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.agama }}</td></tr>
              <tr><td class="py-0.5">7.</td><td class="py-0.5">Pendidikan Sebelumnya</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.pendidikan_sebelumnya }}</td></tr>
              <tr><td class="py-0.5">8.</td><td class="py-0.5">Alamat Murid</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.alamat_murid }}</td></tr>
              <tr><td class="py-0.5">9.</td><td class="py-0.5">Diterima Tanggal</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.diterima_tanggal }}</td></tr>
              <tr><td class="py-0.5">10.</td><td class="py-0.5">Nama Orang Tua</td><td class="text-center">:</td><td></td></tr>
              <tr><td></td><td class="pl-4 py-0.5">a. Ayah</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.nama_ayah }}</td></tr>
              <tr><td></td><td class="pl-4 py-0.5">b. Ibu</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.nama_ibu }}</td></tr>
              <tr><td class="py-0.5">11.</td><td class="py-0.5">Pekerjaan Orang Tua</td><td class="text-center">:</td><td></td></tr>
              <tr><td></td><td class="pl-4 py-0.5">a. Ayah</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.pekerjaan_ayah }}</td></tr>
              <tr><td></td><td class="pl-4 py-0.5">b. Ibu</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.pekerjaan_ibu }}</td></tr>
              <tr><td class="py-0.5">12.</td><td class="py-0.5">Alamat Orang Tua</td><td class="text-center">:</td><td></td></tr>
              <tr><td></td><td class="pl-4 py-0.5">Jalan</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.ortu_jalan }}</td></tr>
              <tr><td></td><td class="pl-4 py-0.5">Kelurahan/Desa</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.ortu_kelurahan }}</td></tr>
              <tr><td></td><td class="pl-4 py-0.5">Kecamatan</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.ortu_kecamatan }}</td></tr>
              <tr><td></td><td class="pl-4 py-0.5">Kabupaten/Kota</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.ortu_kab_kota }}</td></tr>
              <tr><td></td><td class="pl-4 py-0.5">Provinsi</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.ortu_provinsi }}</td></tr>
              <tr><td class="py-0.5">13.</td><td class="py-0.5">Wali Peserta Didik</td><td class="text-center">:</td><td></td></tr>
              <tr><td></td><td class="pl-4 py-0.5">a. Nama</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.wali_nama }}</td></tr>
              <tr><td></td><td class="pl-4 py-0.5">b. Pekerjaan</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.wali_pekerjaan }}</td></tr>
              <tr><td></td><td class="pl-4 py-0.5">c. Alamat</td><td class="text-center">:</td><td class="py-0.5">{{ previewRow.wali_alamat }}</td></tr>
            </tbody>
          </table>

          <div class="mt-8 flex items-start justify-between pl-12 pr-2">
            <div class="w-24 h-32 border border-black flex items-center justify-center font-bold">
              Foto 3x4
            </div>
            <div class="w-48">
              <div>{{ tanggalRapor }}</div>
              <div>Kepala Sekolah</div>
              <div class="h-14"></div>
              <div>{{ kepalaSekolahNama }}</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- AREA CETAK IDENTITAS MURID -->
  <div v-if="printRows.length > 0" class="hidden print:block text-black">
    <div
      v-for="(st, pIdx) in printRows"
      :key="st.student_id"
      class="identity-print-page bg-white text-black"
      :class="{ 'break-after-page': pIdx < printRows.length - 1 }"
      style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; line-height: 1.5;"
    >
      <h2 class="text-center font-bold tracking-wide mb-7" style="font-size: 13pt;">IDENTITAS MURID</h2>
      <table class="w-full border-collapse">
        <tbody>
          <tr><td class="w-7 py-0.5 align-top">1.</td><td class="w-52 py-0.5 align-top">Nama Murid</td><td class="w-4 text-center align-top">:</td><td class="py-0.5 align-top">{{ st.nama_lengkap }}</td></tr>
          <tr><td class="py-0.5 align-top">2.</td><td class="py-0.5 align-top">NIS</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.nis }}</td></tr>
          <tr><td class="py-0.5 align-top">3.</td><td class="py-0.5 align-top">NISN</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.nisn }}</td></tr>
          <tr><td class="py-0.5 align-top">4.</td><td class="py-0.5 align-top">Tempat, Tanggal Lahir</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.ttl }}</td></tr>
          <tr><td class="py-0.5 align-top">5.</td><td class="py-0.5 align-top">Jenis Kelamin</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.jenis_kelamin }}</td></tr>
          <tr><td class="py-0.5 align-top">6.</td><td class="py-0.5 align-top">Agama</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.agama }}</td></tr>
          <tr><td class="py-0.5 align-top">7.</td><td class="py-0.5 align-top">Pendidikan Sebelumnya</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.pendidikan_sebelumnya }}</td></tr>
          <tr><td class="py-0.5 align-top">8.</td><td class="py-0.5 align-top">Alamat Murid</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.alamat_murid }}</td></tr>
          <tr><td class="py-0.5 align-top">9.</td><td class="py-0.5 align-top">Diterima Tanggal</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.diterima_tanggal }}</td></tr>
          <tr><td class="py-0.5 align-top">10.</td><td class="py-0.5 align-top">Nama Orang Tua</td><td class="text-center align-top">:</td><td></td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">a. Ayah</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.nama_ayah }}</td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">b. Ibu</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.nama_ibu }}</td></tr>
          <tr><td class="py-0.5 align-top">11.</td><td class="py-0.5 align-top">Pekerjaan Orang Tua</td><td class="text-center align-top">:</td><td></td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">a. Ayah</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.pekerjaan_ayah }}</td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">b. Ibu</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.pekerjaan_ibu }}</td></tr>
          <tr><td class="py-0.5 align-top">12.</td><td class="py-0.5 align-top">Alamat Orang Tua</td><td class="text-center align-top">:</td><td></td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">Jalan</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.ortu_jalan }}</td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">Kelurahan/Desa</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.ortu_kelurahan }}</td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">Kecamatan</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.ortu_kecamatan }}</td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">Kabupaten/Kota</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.ortu_kab_kota }}</td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">Provinsi</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.ortu_provinsi }}</td></tr>
          <tr><td class="py-0.5 align-top">13.</td><td class="py-0.5 align-top">Wali Peserta Didik</td><td class="text-center align-top">:</td><td></td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">a. Nama</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.wali_nama }}</td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">b. Pekerjaan</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.wali_pekerjaan }}</td></tr>
          <tr><td></td><td class="pl-4 py-0.5 align-top">c. Alamat</td><td class="text-center align-top">:</td><td class="py-0.5 align-top">{{ st.wali_alamat }}</td></tr>
        </tbody>
      </table>

      <div class="mt-10 flex items-start justify-between pl-14 pr-4">
        <div class="w-24 h-32 border border-black flex items-center justify-center font-bold">
          Foto 3x4
        </div>
        <div class="w-56">
          <div>{{ tanggalRapor }}</div>
          <div>Kepala Sekolah</div>
          <div class="h-16"></div>
          <div>{{ kepalaSekolahNama }}</div>
        </div>
      </div>
    </div>
  </div>
  </div>
</template>

<style>
@media print {
  @page {
    size: A4 portrait;
    margin: 0;
  }
  .identity-print-page {
    width: 100%;
    padding: 20mm 22mm;
    box-sizing: border-box;
  }
  .break-after-page {
    page-break-after: always;
    break-after: page;
  }
}
</style>
