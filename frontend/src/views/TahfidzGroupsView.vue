<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import api from '../services/api'
import { showSuccess, showError, showWarning, showConfirm } from '../services/swal'

const loading = ref(false)
const saving = ref(false)
const groups = ref<any[]>([])
const teachers = ref<any[]>([])
const classes = ref<any[]>([])
const allStudents = ref<any[]>([])

type GroupJenis = 'iqro_tahfidz' | 'alquran_tahfidz' | 'calistung_matrikulasi' | 'calistung_akselerasi'

const activeFilter = ref<'semua' | GroupJenis>('semua')
const alertMsg = ref<{ text: string; type: 'success' | 'error' } | null>(null)

const showModal = ref(false)
const editingId = ref<number | null>(null)
const studentSearch = ref('')
const studentClassFilter = ref('')

const form = ref({
  nama: '',
  jenis: 'iqro_tahfidz' as GroupJenis,
  class_id: '' as string | number,
  teacher_ids: [] as number[],
  target_juz_atau_jilid: '',
  keterangan: '',
  status: 'aktif' as 'aktif' | 'nonaktif',
  student_ids: [] as number[],
})

const isCalistungJenis = (jenis: string) => jenis === 'calistung_matrikulasi' || jenis === 'calistung_akselerasi'

const jenisMeta: Record<string, { label: string; badge: string }> = {
  iqro_tahfidz: { label: 'Iqro & Tahfidz', badge: 'bg-emerald-100 text-emerald-800' },
  alquran_tahfidz: { label: "Al-Qur'an & Tahfidz", badge: 'bg-teal-100 text-teal-800' },
  calistung_matrikulasi: { label: 'Calistung — Matrikulasi', badge: 'bg-blue-100 text-blue-800' },
  calistung_akselerasi: { label: 'Calistung — Akselerasi', badge: 'bg-indigo-100 text-indigo-800' },
}

const toggleTeacher = (teacherId: number) => {
  const idx = form.value.teacher_ids.indexOf(teacherId)
  if (idx >= 0) form.value.teacher_ids.splice(idx, 1)
  else form.value.teacher_ids.push(teacherId)
}

const formatTeacherNames = (g: any): string => {
  if (g.teachers?.length) return g.teachers.map((t: any) => t.nama_lengkap).join(', ')
  if (g.teacher?.nama_lengkap) return g.teacher.nama_lengkap
  return 'Belum ditetapkan'
}

const showNotify = (text: string, type: 'success' | 'error' | 'warning' = 'success') => {
  if (type === 'success') {
    showSuccess('Berhasil', text)
  } else if (type === 'warning') {
    showWarning('Perhatian', text)
  } else {
    showError('Perhatian', text)
  }
}

const filteredGroups = computed(() => {
  if (activeFilter.value === 'semua') return groups.value
  return groups.value.filter(g => g.jenis === activeFilter.value)
})

const filteredStudentsForModal = computed(() => {
  return allStudents.value.filter(s => {
    const matchClass = !studentClassFilter.value || String(s.class_id) === String(studentClassFilter.value)
    const q = studentSearch.value.trim().toLowerCase()
    const matchQuery = !q || (s.nama_lengkap || '').toLowerCase().includes(q) || (s.nis || '').toLowerCase().includes(q)
    return matchClass && matchQuery
  })
})

const fetchData = async () => {
  loading.value = true
  try {
    const [gRes, tRes, cRes, sRes] = await Promise.allSettled([
      api.get('/tahfidz-groups'),
      api.get('/teachers'),
      api.get('/classes', { params: { all: true } }),
      api.get('/students', { params: { per_page: 500 } }),
    ])
    if (gRes.status === 'fulfilled') groups.value = gRes.value.data?.data || []
    if (tRes.status === 'fulfilled') teachers.value = tRes.value.data?.data || []
    if (cRes.status === 'fulfilled') classes.value = cRes.value.data?.data || []
    if (sRes.status === 'fulfilled') {
      allStudents.value = sRes.value.data?.data?.data || sRes.value.data?.data || []
    }
  } catch (err) {
    showNotify('Gagal memuat data kelompok Tahfidz.', 'error')
  } finally {
    loading.value = false
  }
}

const openCreate = (defaultJenis: GroupJenis = 'iqro_tahfidz') => {
  editingId.value = null
  studentSearch.value = ''
  studentClassFilter.value = ''
  form.value = {
    nama: '',
    jenis: defaultJenis,
    class_id: '',
    teacher_ids: [],
    target_juz_atau_jilid: '',
    keterangan: '',
    status: 'aktif',
    student_ids: [],
  }
  showModal.value = true
}

const openEdit = (g: any) => {
  editingId.value = g.id
  studentSearch.value = ''
  studentClassFilter.value = g.class_id ? String(g.class_id) : ''
  const existingTeacherIds = g.teachers?.length
    ? g.teachers.map((t: any) => t.id)
    : (g.teacher_id ? [g.teacher_id] : [])
  form.value = {
    nama: g.nama,
    jenis: g.jenis,
    class_id: g.class_id || '',
    teacher_ids: existingTeacherIds,
    target_juz_atau_jilid: g.target_juz_atau_jilid || '',
    keterangan: g.keterangan || '',
    status: g.status || 'aktif',
    student_ids: (g.students || []).map((s: any) => s.id),
  }
  showModal.value = true
}

const toggleStudent = (studentId: number) => {
  const idx = form.value.student_ids.indexOf(studentId)
  if (idx >= 0) form.value.student_ids.splice(idx, 1)
  else form.value.student_ids.push(studentId)
}

const submit = async () => {
  if (!form.value.nama.trim()) {
    showNotify('Nama kelompok wajib diisi.', 'error')
    return
  }

  if (isCalistungJenis(form.value.jenis) && !form.value.class_id) {
    showNotify('Kelas wajib dipilih untuk kelompok Calistung.', 'error')
    return
  }

  saving.value = true
  try {
    const payload = {
      ...form.value,
      class_id: isCalistungJenis(form.value.jenis) ? Number(form.value.class_id) : (form.value.class_id ? Number(form.value.class_id) : null),
      teacher_ids: form.value.teacher_ids,
    }
    if (editingId.value) {
      await api.put(`/tahfidz-groups/${editingId.value}`, payload)
      showNotify('Kelompok Tahfidz berhasil diperbarui.')
    } else {
      await api.post('/tahfidz-groups', payload)
      showNotify('Kelompok Tahfidz berhasil ditambahkan.')
    }
    showModal.value = false
    await fetchData()
  } catch (err: any) {
    showNotify(err.response?.data?.message || 'Gagal menyimpan kelompok.', 'error')
  } finally {
    saving.value = false
  }
}

const removeGroup = async (g: any) => {
  const confirmed = await showConfirm('Hapus Kelompok?', `Hapus kelompok "${g.nama}"?`, 'Ya, Hapus')
  if (!confirmed) return
  try {
    await api.delete(`/tahfidz-groups/${g.id}`)
    showNotify('Kelompok berhasil dihapus.')
    await fetchData()
  } catch (err: any) {
    showNotify(err.response?.data?.message || 'Gagal menghapus kelompok.', 'error')
  }
}

onMounted(fetchData)
</script>

<template>
  <div class="space-y-5 max-w-6xl mx-auto pb-12">
    <!-- Header -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-xl font-bold text-slate-900">Kelompok Tahfidz & Calistung</h1>
        <p class="text-xs text-slate-500 mt-1">
          Kelola kelompok halaqoh (Iqro/Al-Qur'an & Tahfidz) serta kelompok <strong>Calistung per Kelas</strong> (Matrikulasi & Akselerasi) beserta guru pembimbing & anggotanya.
        </p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button
          @click="openCreate('iqro_tahfidz')"
          class="px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer"
        >
          + Iqro & Tahfidz
        </button>
        <button
          @click="openCreate('alquran_tahfidz')"
          class="px-3 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold cursor-pointer"
        >
          + Al-Qur'an & Tahfidz
        </button>
        <button
          @click="openCreate('calistung_matrikulasi')"
          class="px-3 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer"
        >
          + Matrikulasi (Kelas)
        </button>
        <button
          @click="openCreate('calistung_akselerasi')"
          class="px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold cursor-pointer"
        >
          + Akselerasi (Kelas)
        </button>
      </div>
    </div>

    <!-- Filter Tabs -->
    <div class="flex flex-wrap items-center gap-2">
      <button
        @click="activeFilter = 'semua'"
        :class="activeFilter === 'semua' ? 'bg-slate-800 text-white font-bold' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50 font-semibold'"
        class="px-3 py-1.5 rounded-xl text-xs cursor-pointer"
      >
        Semua ({{ groups.length }})
      </button>
      <button
        @click="activeFilter = 'iqro_tahfidz'"
        :class="activeFilter === 'iqro_tahfidz' ? 'bg-emerald-600 text-white font-bold' : 'bg-white text-emerald-700 border border-emerald-200 hover:bg-emerald-50 font-semibold'"
        class="px-3 py-1.5 rounded-xl text-xs cursor-pointer"
      >
        Iqro & Tahfidz ({{ groups.filter(g => g.jenis === 'iqro_tahfidz').length }})
      </button>
      <button
        @click="activeFilter = 'alquran_tahfidz'"
        :class="activeFilter === 'alquran_tahfidz' ? 'bg-teal-600 text-white font-bold' : 'bg-white text-teal-700 border border-teal-200 hover:bg-teal-50 font-semibold'"
        class="px-3 py-1.5 rounded-xl text-xs cursor-pointer"
      >
        Al-Qur'an & Tahfidz ({{ groups.filter(g => g.jenis === 'alquran_tahfidz').length }})
      </button>
      <button
        @click="activeFilter = 'calistung_matrikulasi'"
        :class="activeFilter === 'calistung_matrikulasi' ? 'bg-blue-600 text-white font-bold' : 'bg-white text-blue-700 border border-blue-200 hover:bg-blue-50 font-semibold'"
        class="px-3 py-1.5 rounded-xl text-xs cursor-pointer"
      >
        Matrikulasi ({{ groups.filter(g => g.jenis === 'calistung_matrikulasi').length }})
      </button>
      <button
        @click="activeFilter = 'calistung_akselerasi'"
        :class="activeFilter === 'calistung_akselerasi' ? 'bg-indigo-600 text-white font-bold' : 'bg-white text-indigo-700 border border-indigo-200 hover:bg-indigo-50 font-semibold'"
        class="px-3 py-1.5 rounded-xl text-xs cursor-pointer"
      >
        Akselerasi ({{ groups.filter(g => g.jenis === 'calistung_akselerasi').length }})
      </button>
    </div>

    <!-- Grid Cards -->
    <div v-if="loading" class="bg-white rounded-2xl border border-slate-100 p-10 text-center text-xs text-slate-400">
      Memuat kelompok Tahfidz...
    </div>

    <div
      v-else-if="filteredGroups.length === 0"
      class="bg-white rounded-2xl border border-dashed border-slate-200 p-10 text-center text-xs text-slate-500"
    >
      Belum ada kelompok pada kategori ini. Klik tombol <strong>+ Kelompok</strong> di atas untuk menambahkan.
    </div>

    <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
      <div
        v-for="g in filteredGroups"
        :key="g.id"
        class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 flex flex-col justify-between gap-3"
      >
        <div class="space-y-2">
          <div class="flex items-start justify-between gap-2">
            <div>
              <span
                :class="jenisMeta[g.jenis]?.badge || 'bg-slate-100 text-slate-700'"
                class="inline-block px-2 py-0.5 rounded-md text-[10px] font-bold uppercase mb-1"
              >
                {{ jenisMeta[g.jenis]?.label || g.jenis }}
              </span>
              <span v-if="g.school_class?.nama" class="ml-1 inline-block px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700 mb-1">
                {{ g.school_class.nama }}
              </span>
              <h3 class="text-sm font-bold text-slate-900">{{ g.nama }}</h3>
            </div>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 whitespace-nowrap">
              {{ g.students_count || 0 }} siswa
            </span>
          </div>

          <div class="text-xs text-slate-600 space-y-0.5">
            <div><strong>Pembimbing:</strong> {{ formatTeacherNames(g) }}</div>
            <div v-if="g.target_juz_atau_jilid"><strong>Target:</strong> {{ g.target_juz_atau_jilid }}</div>
            <div v-if="g.keterangan" class="text-[11px] text-slate-400">{{ g.keterangan }}</div>
          </div>

          <div v-if="g.students?.length" class="flex flex-wrap gap-1 pt-1">
            <span
              v-for="st in g.students.slice(0, 6)"
              :key="st.id"
              class="px-2 py-0.5 rounded-lg bg-slate-50 border border-slate-200 text-[10.5px] text-slate-700"
            >
              {{ st.nama_lengkap }}
            </span>
            <span v-if="g.students.length > 6" class="px-2 py-0.5 rounded-lg bg-slate-100 text-[10.5px] text-slate-500 font-semibold">
              +{{ g.students.length - 6 }} lainnya
            </span>
          </div>
        </div>

        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
          <button
            @click="openEdit(g)"
            class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer"
          >
            Edit
          </button>
          <button
            @click="removeGroup(g)"
            class="px-3 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-semibold cursor-pointer"
          >
            Hapus
          </button>
        </div>
      </div>
    </div>

    <!-- Modal Create / Edit -->
    <div
      v-if="showModal"
      class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
      @click.self="showModal = false"
    >
      <div class="bg-white rounded-2xl shadow-2xl border border-slate-100 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-emerald-50/70">
          <h3 class="text-sm font-bold text-slate-900">
            {{ editingId ? 'Edit Kelompok Tahfidz' : 'Tambah Kelompok Tahfidz' }}
          </h3>
          <button @click="showModal = false" class="text-slate-400 hover:text-slate-700 text-xl font-bold cursor-pointer">&times;</button>
        </div>

        <form @submit.prevent="submit" class="p-5 overflow-y-auto space-y-4 text-xs flex-1">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block font-semibold text-slate-700 mb-1">Nama Kelompok *</label>
              <input v-model="form.nama" type="text" required placeholder="Mis. Iqro Kel. A / Juz 30 Kel. 1" class="w-full px-3 py-2 border border-slate-200 rounded-xl" />
            </div>
            <div>
              <label class="block font-semibold text-slate-700 mb-1">Jenis Program *</label>
              <select v-model="form.jenis" class="w-full px-3 py-2 border border-slate-200 rounded-xl bg-white">
                <option value="iqro_tahfidz">Iqro & Tahfidz</option>
                <option value="alquran_tahfidz">Al-Qur'an & Tahfidz</option>
                <option value="calistung_matrikulasi">Calistung — Matrikulasi (per Kelas)</option>
                <option value="calistung_akselerasi">Calistung — Akselerasi (per Kelas)</option>
              </select>
            </div>
            <div v-if="isCalistungJenis(form.jenis)" class="sm:col-span-2">
              <label class="block font-semibold text-slate-700 mb-1">Kelas (Wajib untuk Calistung) *</label>
              <select
                v-model="form.class_id"
                @change="studentClassFilter = String(form.class_id || '')"
                class="w-full px-3 py-2 border border-blue-300 rounded-xl bg-white font-medium"
              >
                <option value="">-- Pilih Kelas --</option>
                <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nama }}</option>
              </select>
            </div>
            <div>
              <label class="block font-semibold text-slate-700 mb-1">Target Jilid / Juz</label>
              <input v-model="form.target_juz_atau_jilid" type="text" placeholder="Mis. Iqro 1-3 / Juz 30" class="w-full px-3 py-2 border border-slate-200 rounded-xl" />
            </div>
            <div>
              <label class="block font-semibold text-slate-700 mb-1">Keterangan (Opsional)</label>
              <input v-model="form.keterangan" type="text" placeholder="Catatan singkat kelompok..." class="w-full px-3 py-2 border border-slate-200 rounded-xl" />
            </div>
          </div>

          <!-- Multi-teacher picker -->
          <div class="space-y-1.5 border-t border-slate-100 pt-3">
            <span class="font-bold text-slate-800 block">Guru Pembimbing ({{ form.teacher_ids.length }} dipilih)</span>
            <div class="max-h-36 overflow-y-auto border border-slate-200 rounded-xl divide-y divide-slate-100 bg-slate-50/40">
              <label
                v-for="t in teachers"
                :key="t.id"
                class="flex items-center gap-2.5 px-3 py-1.5 hover:bg-emerald-50/60 cursor-pointer"
              >
                <input
                  type="checkbox"
                  :checked="form.teacher_ids.includes(t.id)"
                  @change="toggleTeacher(t.id)"
                  class="rounded border-slate-300 text-emerald-600"
                />
                <span class="font-medium text-slate-800">{{ t.nama_lengkap }}</span>
              </label>
            </div>
          </div>

          <!-- Multi-student picker -->
          <div class="space-y-2 border-t border-slate-100 pt-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span class="font-bold text-slate-800">Pilih Anggota Siswa ({{ form.student_ids.length }} dipilih)</span>
              <div class="flex items-center gap-2">
                <select v-model="studentClassFilter" class="px-2.5 py-1 border border-slate-200 rounded-lg bg-white text-[11px]">
                  <option value="">Semua Kelas</option>
                  <option v-for="c in classes" :key="c.id" :value="String(c.id)">{{ c.nama }}</option>
                </select>
                <input v-model="studentSearch" type="text" placeholder="Cari nama siswa..." class="px-2.5 py-1 border border-slate-200 rounded-lg text-[11px]" />
              </div>
            </div>

            <div class="max-h-52 overflow-y-auto border border-slate-200 rounded-xl divide-y divide-slate-100 bg-slate-50/40">
              <label
                v-for="s in filteredStudentsForModal"
                :key="s.id"
                class="flex items-center gap-2.5 px-3 py-1.5 hover:bg-emerald-50/60 cursor-pointer"
              >
                <input
                  type="checkbox"
                  :checked="form.student_ids.includes(s.id)"
                  @change="toggleStudent(s.id)"
                  class="rounded border-slate-300 text-emerald-600"
                />
                <span class="font-medium text-slate-800">{{ s.nama_lengkap }}</span>
                <span class="text-[10px] text-slate-400 ml-auto">{{ s.nis || '' }}</span>
              </label>
              <div v-if="filteredStudentsForModal.length === 0" class="px-3 py-6 text-center text-slate-400">
                Tidak ada siswa sesuai filter.
              </div>
            </div>
          </div>

          <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
            <button type="button" @click="showModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50 cursor-pointer">
              Batal
            </button>
            <button type="submit" :disabled="saving" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold disabled:opacity-50 cursor-pointer">
              {{ saving ? 'Menyimpan...' : 'Simpan Kelompok' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
