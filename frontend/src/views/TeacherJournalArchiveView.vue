<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import { showSuccess, showError, showWarning } from '../services/swal'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

// Drill-down view: 'teachers' | 'journals' | 'detail'
const viewMode = ref<'teachers' | 'journals' | 'detail'>('teachers')
const loading = ref(false)
const savingReview = ref(false)
const searchQuery = ref('')
const statusFilter = ref<'all' | 'submitted' | 'draft' | 'reviewed'>('all')
const reviewNotes = ref('')
const previewPhotoUrl = ref<string | null>(null)

const teachersList = ref<any[]>([])
const selectedTeacher = ref<any>(null)
const teacherJournals = ref<any[]>([])
const selectedJournal = ref<any>(null)

const showNotify = (text: string, type: 'success' | 'error' | 'warning' = 'success') => {
  if (type === 'success') {
    showSuccess('Berhasil', text)
  } else if (type === 'warning') {
    showWarning('Perhatian', text)
  } else {
    showError('Perhatian', text)
  }
}

const filteredTeachers = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  if (!q) return teachersList.value
  return teachersList.value.filter(t =>
    (t.nama_lengkap || '').toLowerCase().includes(q) ||
    (t.nip || '').toLowerCase().includes(q)
  )
})

const filteredJournals = computed(() => {
  if (statusFilter.value === 'all') return teacherJournals.value
  return teacherJournals.value.filter(j => j.status === statusFilter.value)
})

const photoUrl = (path?: string | null) => {
  if (!path) return ''
  return path.startsWith('http') ? path : `/storage/${path}`
}

const statusBadge = (status: string) => {
  if (status === 'submitted') return { label: 'Terkirim', cls: 'bg-blue-100 text-blue-800 border-blue-200' }
  if (status === 'reviewed') return { label: 'Ditinjau', cls: 'bg-emerald-100 text-emerald-800 border-emerald-200' }
  return { label: 'Draft', cls: 'bg-amber-100 text-amber-800 border-amber-200' }
}

const subTaskLabel = (code?: string | null) => {
  const map: Record<string, string> = {
    tupoksi: 'Tugas Pokok Fungsi',
    tugas_piket: 'Piket',
    pengembangan_diri: 'Pengembangan Diri',
    tugas_tambahan: 'Tugas Tambahan / Kedinasan',
    spiritual_amaliah: 'Aspek Spiritual / Amaliah',
    dinas_luar: 'Dinas Luar',
  }
  return code ? (map[code] || code) : ''
}

const jenisBadge = (jenis: string) => {
  const map: Record<string, string> = {
    tahfidz: 'bg-emerald-100 text-emerald-800',
    program_pagi: 'bg-teal-100 text-teal-800',
    madin: 'bg-purple-100 text-purple-800',
    kokurikuler: 'bg-sky-100 text-sky-800',
    pembiasaan: 'bg-amber-100 text-amber-800',
    tugas_lain: 'bg-slate-200 text-slate-700',
    kbm: 'bg-blue-100 text-blue-800',
  }
  return map[jenis] || 'bg-slate-100 text-slate-700'
}

const loadTeachers = async () => {
  loading.value = true
  try {
    const res = await api.get('/daily-journals/teachers')
    if (res.data?.success) {
      teachersList.value = res.data.data || []
    }
  } catch (err: any) {
    showNotify(err.response?.data?.message || 'Gagal memuat daftar tendik/guru.', 'error')
  } finally {
    loading.value = false
  }
}

const openTeacher = async (teacherId: number, pushQuery = true) => {
  loading.value = true
  viewMode.value = 'journals'
  statusFilter.value = 'all'
  try {
    const res = await api.get(`/daily-journals/teachers/${teacherId}`)
    if (res.data?.success) {
      selectedTeacher.value = res.data.data.teacher
      teacherJournals.value = res.data.data.journals || []
      if (pushQuery) {
        router.replace({ path: '/rekap-jurnal-guru', query: { teacher_id: String(teacherId) } })
      }
    }
  } catch (err: any) {
    showNotify(err.response?.data?.message || 'Gagal memuat daftar jurnal guru.', 'error')
  } finally {
    loading.value = false
  }
}

const openJournalDetail = async (journalId: number, pushQuery = true) => {
  loading.value = true
  viewMode.value = 'detail'
  try {
    const res = await api.get(`/daily-journals/${journalId}`)
    if (res.data?.success) {
      selectedJournal.value = res.data.data
      selectedTeacher.value = res.data.data.teacher
      reviewNotes.value = res.data.data.catatan_umum || ''
      if (pushQuery && selectedTeacher.value?.id) {
        router.replace({
          path: '/rekap-jurnal-guru',
          query: { teacher_id: String(selectedTeacher.value.id), journal_id: String(journalId) },
        })
      }
    }
  } catch (err: any) {
    showNotify(err.response?.data?.message || 'Gagal memuat detail jurnal.', 'error')
  } finally {
    loading.value = false
  }
}

const backToTeachers = () => {
  viewMode.value = 'teachers'
  selectedTeacher.value = null
  selectedJournal.value = null
  router.replace({ path: '/rekap-jurnal-guru' })
  loadTeachers()
}

const backToTeacherJournals = () => {
  if (selectedTeacher.value?.id) {
    openTeacher(selectedTeacher.value.id)
  } else {
    backToTeachers()
  }
}

const submitReview = async () => {
  if (!selectedJournal.value?.id) return
  if (!reviewNotes.value.trim()) {
    showNotify('Isi catatan Kepala Sekolah terlebih dahulu.', 'error')
    return
  }
  savingReview.value = true
  try {
    const res = await api.post(`/daily-journals/${selectedJournal.value.id}/review`, {
      catatan_review: reviewNotes.value.trim(),
    })
    if (res.data?.success) {
      showNotify(res.data.message)
      await openJournalDetail(selectedJournal.value.id, false)
    }
  } catch (err: any) {
    showNotify(err.response?.data?.message || 'Gagal mengirim catatan Kepala Sekolah.', 'error')
  } finally {
    savingReview.value = false
  }
}

onMounted(async () => {
  await loadTeachers()
  const qJournal = Number(route.query.journal_id)
  const qTeacher = Number(route.query.teacher_id)
  if (qJournal) {
    await openJournalDetail(qJournal, false)
  } else if (qTeacher) {
    await openTeacher(qTeacher, false)
  }
})
</script>

<template>
  <div class="space-y-5 max-w-6xl mx-auto pb-14">
    <!-- Header & Breadcrumb -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div>
        <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-slate-400 mb-1">
          <button @click="backToTeachers" class="hover:text-emerald-700 cursor-pointer">Rekap Jurnal Tendik</button>
          <span v-if="selectedTeacher">/</span>
          <button
            v-if="selectedTeacher"
            @click="backToTeacherJournals"
            class="hover:text-emerald-700 cursor-pointer"
            :class="viewMode === 'journals' ? 'text-slate-700' : ''"
          >
            {{ selectedTeacher.nama_lengkap }}
          </button>
          <span v-if="viewMode === 'detail' && selectedJournal">/</span>
          <span v-if="viewMode === 'detail' && selectedJournal" class="text-slate-700">
            {{ selectedJournal.tanggal }}
          </span>
        </div>
        <h1 class="text-xl font-bold text-slate-900">
          <template v-if="viewMode === 'teachers'">Arsip & Rekap Jurnal Tendik</template>
          <template v-else-if="viewMode === 'journals'">Daftar Jurnal — {{ selectedTeacher?.nama_lengkap }}</template>
          <template v-else>Detail Jurnal — {{ selectedJournal?.tanggal }}</template>
        </h1>
        <p class="text-xs text-slate-500 mt-0.5">
          <template v-if="viewMode === 'teachers'">Klik nama guru / tendik untuk melihat seluruh jurnal harian yang pernah dibuat.</template>
          <template v-else-if="viewMode === 'journals'">Pilih tanggal jurnal untuk melihat rincian sesi, foto bukti, dan progres siswa.</template>
          <template v-else>Tinjau seluruh kegiatan, lampiran foto, progres siswa, lalu kirim catatan Kepala Sekolah.</template>
        </p>
      </div>

      <div class="flex items-center gap-2">
        <button
          v-if="viewMode === 'detail'"
          @click="backToTeacherJournals"
          class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer"
        >
          ← Daftar Jurnal
        </button>
        <button
          v-else-if="viewMode === 'journals'"
          @click="backToTeachers"
          class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer"
        >
          ← Daftar Tendik
        </button>
        <input
          v-else
          v-model="searchQuery"
          type="text"
          placeholder="Cari nama tendik / NIP..."
          class="px-3.5 py-2 border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-emerald-400 w-56"
        />
      </div>
    </div>

    <!-- LEVEL 1: DAFTAR NAMA TENDIK -->
    <div v-if="viewMode === 'teachers'" class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
      <div v-if="loading" class="p-10 text-center text-xs text-slate-400">Memuat daftar tendik...</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-xs">
          <thead class="bg-slate-50 text-slate-600">
            <tr>
              <th class="px-5 py-3 text-left font-semibold">Nama Tendik / Guru</th>
              <th class="px-4 py-3 text-center font-semibold">Total Jurnal</th>
              <th class="px-4 py-3 text-center font-semibold">Terkirim</th>
              <th class="px-4 py-3 text-center font-semibold">Ditinjau</th>
              <th class="px-4 py-3 text-center font-semibold">Draft</th>
              <th class="px-4 py-3 text-right font-semibold">Terakhir Dikirim</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="t in filteredTeachers"
              :key="t.id"
              @click="openTeacher(t.id)"
              class="hover:bg-emerald-50/50 cursor-pointer transition"
            >
              <td class="px-5 py-3.5">
                <div class="font-bold text-slate-900 hover:text-emerald-700">{{ t.nama_lengkap }}</div>
                <div class="text-[10.5px] text-slate-400">
                  {{ t.jabatan || 'Pendidik / Tendik' }}<span v-if="t.nip"> • NIP {{ t.nip }}</span>
                </div>
              </td>
              <td class="px-4 py-3.5 text-center font-mono font-bold text-slate-800">{{ t.total_journals }}</td>
              <td class="px-4 py-3.5 text-center">
                <span v-if="t.submitted_count > 0" class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 font-bold text-[10.5px]">
                  {{ t.submitted_count }}
                </span>
                <span v-else class="text-slate-300">0</span>
              </td>
              <td class="px-4 py-3.5 text-center">
                <span v-if="t.reviewed_count > 0" class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10.5px]">
                  {{ t.reviewed_count }}
                </span>
                <span v-else class="text-slate-300">0</span>
              </td>
              <td class="px-4 py-3.5 text-center">
                <span v-if="t.draft_count > 0" class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold text-[10.5px]">
                  {{ t.draft_count }}
                </span>
                <span v-else class="text-slate-300">0</span>
              </td>
              <td class="px-4 py-3.5 text-right text-[11px] text-slate-500 font-mono whitespace-nowrap">
                {{ t.last_submitted_at ? String(t.last_submitted_at).slice(0, 16).replace('T', ' ') : '—' }}
              </td>
            </tr>
            <tr v-if="filteredTeachers.length === 0">
              <td colspan="6" class="px-4 py-10 text-center text-slate-400">Tidak ada nama tendik yang cocok.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- LEVEL 2: DAFTAR SEMUA JURNAL MILIK 1 TENDIK -->
    <div v-else-if="viewMode === 'journals'" class="space-y-3">
      <div class="flex flex-wrap gap-2">
        <button
          v-for="st in ['all', 'submitted', 'reviewed', 'draft']"
          :key="st"
          @click="statusFilter = st as any"
          :class="statusFilter === st ? 'bg-slate-800 text-white font-bold' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50 font-semibold'"
          class="px-3 py-1.5 rounded-xl text-xs capitalize cursor-pointer"
        >
          {{ st === 'all' ? 'Semua' : (st === 'submitted' ? 'Terkirim' : (st === 'reviewed' ? 'Ditinjau' : st)) }}
        </button>
      </div>

      <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        <div v-if="loading" class="p-10 text-center text-xs text-slate-400">Memuat daftar jurnal...</div>
        <div v-else-if="filteredJournals.length === 0" class="p-10 text-center text-xs text-slate-400">
          Tendik ini belum memiliki jurnal harian pada filter tersebut.
        </div>
        <table v-else class="w-full text-xs">
          <thead class="bg-slate-50 text-slate-600">
            <tr>
              <th class="px-5 py-3 text-left font-semibold">Tanggal</th>
              <th class="px-4 py-3 text-center font-semibold">Jumlah Sesi Terisi</th>
              <th class="px-4 py-3 text-center font-semibold">Status</th>
              <th class="px-4 py-3 text-right font-semibold">Dikirim</th>
              <th class="px-5 py-3 text-right font-semibold">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="j in filteredJournals"
              :key="j.id"
              @click="openJournalDetail(j.id)"
              class="hover:bg-emerald-50/50 cursor-pointer transition"
            >
              <td class="px-5 py-3.5 font-mono font-bold text-slate-900">{{ j.tanggal }}</td>
              <td class="px-4 py-3.5 text-center font-mono font-bold text-emerald-700">{{ j.entries_count }} sesi</td>
              <td class="px-4 py-3.5 text-center">
                <span :class="statusBadge(j.status).cls" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border uppercase">
                  {{ statusBadge(j.status).label }}
                </span>
              </td>
              <td class="px-4 py-3.5 text-right text-[11px] text-slate-500 font-mono">
                {{ j.submitted_at ? String(j.submitted_at).slice(0, 16).replace('T', ' ') : '—' }}
              </td>
              <td class="px-5 py-3.5 text-right">
                <span class="px-3 py-1 rounded-lg bg-emerald-50 text-emerald-700 font-semibold border border-emerald-200">
                  Lihat Detail →
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- LEVEL 3: DETAIL LENGKAP 1 JURNAL HARIAN -->
    <div v-else-if="viewMode === 'detail'" class="space-y-4">
      <div v-if="loading" class="bg-white rounded-2xl border border-slate-100 p-10 text-center text-xs text-slate-400">
        Memuat detail jurnal...
      </div>

      <template v-else-if="selectedJournal">
        <!-- Status & Review Panel -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <div class="space-y-1 text-xs">
            <div class="flex flex-wrap items-center gap-2">
              <span :class="statusBadge(selectedJournal.status).cls" class="px-2.5 py-0.5 rounded-full text-[10.5px] font-bold border uppercase">
                {{ statusBadge(selectedJournal.status).label }}
              </span>
              <span class="font-bold text-slate-800">{{ selectedJournal.teacher?.nama_lengkap }}</span>
              <span class="text-slate-400">• {{ selectedJournal.tanggal }}</span>
            </div>
            <div class="text-[11px] text-slate-500">
              <span v-if="selectedJournal.submitted_at">Dikirim: {{ String(selectedJournal.submitted_at).slice(0, 16).replace('T', ' ') }}</span>
              <span v-if="selectedJournal.reviewed_at"> • Ditinjau oleh <strong>{{ selectedJournal.reviewer?.nama || 'Kepsek' }}</strong> ({{ String(selectedJournal.reviewed_at).slice(0, 16).replace('T', ' ') }})</span>
            </div>
          </div>

          <div v-if="auth.isAdmin" class="flex flex-col sm:flex-row sm:items-center gap-2">
            <input
              v-model="reviewNotes"
              type="text"
              placeholder="Tulis catatan Kepala Sekolah..."
              class="px-3 py-2 border border-slate-200 rounded-xl text-xs w-full sm:w-72"
            />
            <button
              @click="submitReview"
              :disabled="savingReview"
              class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
            >
              {{ savingReview ? 'Mengirim...' : 'Kirim' }}
            </button>
          </div>
        </div>

        <!-- Entries List -->
        <div class="space-y-3">
          <div
            v-for="entry in selectedJournal.entries || []"
            :key="entry.id"
            class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-3 text-xs"
          >
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex flex-wrap items-center gap-2">
                <span class="font-mono font-bold text-slate-700 bg-slate-100 px-2.5 py-1 rounded-lg">
                  {{ String(entry.jam_mulai).slice(0, 5) }} – {{ String(entry.jam_selesai).slice(0, 5) }}
                </span>
                <span :class="jenisBadge(entry.jenis_entri)" class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase">
                  {{ entry.jenis_entri.replace('_', ' ') }}
                </span>
                <span class="font-bold text-slate-900 text-sm">{{ entry.label_sesi }}</span>
                <span v-if="entry.school_class?.nama" class="text-slate-500">• {{ entry.school_class.nama }}</span>
              </div>
              <span v-if="entry.sub_tipe_tugas" class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-semibold text-[10.5px]">
                {{ subTaskLabel(entry.sub_tipe_tugas) }}
              </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
              <div class="md:col-span-2 space-y-1">
                <div><strong>Materi / Kegiatan:</strong> {{ entry.judul_atau_materi || '-' }}</div>
                <div v-if="entry.catatan" class="text-slate-600"><strong>Catatan:</strong> {{ entry.catatan }}</div>
              </div>
              <div v-if="entry.photo_path" class="flex md:justify-end">
                <img
                  :src="photoUrl(entry.photo_path)"
                  @click="previewPhotoUrl = photoUrl(entry.photo_path)"
                  class="h-24 w-36 object-cover rounded-xl border border-slate-200 cursor-zoom-in hover:opacity-90"
                />
              </div>
            </div>

            <!-- Students progress table -->
            <div v-if="entry.students?.length" class="border border-slate-200 rounded-xl overflow-hidden">
              <table class="w-full text-[11px]">
                <thead class="bg-slate-50 text-slate-600">
                  <tr>
                    <th class="px-3 py-1.5 text-left font-semibold">Kelompok</th>
                    <th class="px-3 py-1.5 text-left font-semibold">Nama Siswa</th>
                    <th class="px-3 py-1.5 text-left font-semibold">Progres</th>
                    <th class="px-3 py-1.5 text-center font-semibold">Nilai</th>
                    <th class="px-3 py-1.5 text-left font-semibold">Catatan</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                  <tr v-for="st in entry.students" :key="st.id">
                    <td class="px-3 py-1.5 text-slate-600">{{ st.kelompok || '-' }}</td>
                    <td class="px-3 py-1.5 font-semibold text-slate-800">{{ st.student?.nama_lengkap || '-' }}</td>
                    <td class="px-3 py-1.5">{{ st.progres }}</td>
                    <td class="px-3 py-1.5 text-center font-mono font-bold text-emerald-700">{{ st.nilai || '-' }}</td>
                    <td class="px-3 py-1.5 text-slate-500">{{ st.catatan || '-' }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Linked Observations -->
            <div v-if="entry.observations?.length" class="p-2.5 rounded-xl bg-indigo-50/70 border border-indigo-200/80 space-y-1">
              <div class="font-bold text-indigo-900 text-[11px]">Catatan Observasi ABC ({{ entry.observations.length }})</div>
              <div v-for="obs in entry.observations" :key="obs.id" class="text-[11px] text-indigo-800">
                • <strong>{{ obs.student?.nama_lengkap }}:</strong> {{ obs.perilaku_diamati }}
              </div>
            </div>
          </div>
        </div>
      </template>
    </div>

    <!-- Photo Preview Modal -->
    <div
      v-if="previewPhotoUrl"
      @click="previewPhotoUrl = null"
      class="fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4 cursor-zoom-out"
    >
      <img :src="previewPhotoUrl" class="max-h-[90vh] max-w-[90vw] rounded-2xl shadow-2xl" />
    </div>
  </div>
</template>
