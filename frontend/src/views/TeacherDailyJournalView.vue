<script setup lang="ts">
import { ref, computed, onMounted, reactive } from 'vue'
import { useRouter } from 'vue-router'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import { showSuccess, showError, showWarning } from '../services/swal'
import JournalStudentRowsEditor, { type JournalStudentRow } from '../components/daily-journal/JournalStudentRowsEditor.vue'
import JournalQuickObservationModal from '../components/daily-journal/JournalQuickObservationModal.vue'
import JournalExtraTaskModal from '../components/daily-journal/JournalExtraTaskModal.vue'

const auth = useAuthStore()
const router = useRouter()

const activeDate = ref(new Date().toISOString().split('T')[0])
const loading = ref(false)
const savingKey = ref<string | null>(null)
const submittingJournal = ref(false)
const expandedKey = ref<string | null>(null)

const journalData = ref<any>(null)
const activeTab = ref<'my-journal' | 'monitoring'>('my-journal')
const monitoringRows = ref<any[]>([])
const loadingMonitoring = ref(false)

const studentsByClass = reactive<Record<number, Array<{ id: number; nama_lengkap: string }>>>({})
const allStudents = ref<Array<{ id: number; nama_lengkap: string }>>([])

const formStates = reactive<Record<string, {
  status: 'selesai' | 'tugas_lain' | 'dilewati'
  sub_tipe_tugas: string
  judul_atau_materi: string
  catatan: string
  publish_to_activities: boolean
  photo_file: File | null
  photo_preview: string
  students: JournalStudentRow[]
}>>({})

const showNotify = (text: string, type: 'success' | 'error' | 'warning' = 'success') => {
  if (type === 'success') {
    showSuccess('Berhasil', text)
  } else if (type === 'warning') {
    showWarning('Perhatian', text)
  } else {
    showError('Perhatian', text)
  }
}

const showExtraModal = ref(false)
const obsModal = ref<{
  open: boolean
  waktuLabel: string
  className: string | null
  classId: number | null
  journalEntryId: number | null
}>({
  open: false,
  waktuLabel: '',
  className: null,
  classId: null,
  journalEntryId: null,
})

const progressPct = computed(() => {
  const p = journalData.value?.progress
  if (!p || !p.total) return 0
  return Math.round((p.filled / p.total) * 100)
})

const isSemesterLocked = computed(() => Boolean(journalData.value?.semester?.is_locked) && !auth.isAdmin)

const badgeStyle = (jenis: string) => {
  switch (jenis) {
    case 'tahfidz': return { border: 'border-l-emerald-500', pill: 'bg-emerald-100 text-emerald-800', label: 'Tahfidz / Iqro' }
    case 'program_pagi': return { border: 'border-l-teal-500', pill: 'bg-teal-100 text-teal-800', label: 'Program Pagi' }
    case 'madin': return { border: 'border-l-purple-500', pill: 'bg-purple-100 text-purple-800', label: 'Madin' }
    case 'kokurikuler': return { border: 'border-l-sky-500', pill: 'bg-sky-100 text-sky-800', label: 'Kokurikuler' }
    case 'pembiasaan': return { border: 'border-l-amber-400', pill: 'bg-amber-100 text-amber-800', label: 'Pembiasaan' }
    case 'tugas_lain': return { border: 'border-l-slate-400', pill: 'bg-slate-200 text-slate-700', label: 'Tugas Lain' }
    default: return { border: 'border-l-blue-500', pill: 'bg-blue-100 text-blue-800', label: 'KBM' }
  }
}

const initFormState = (card: any) => {
  const e = card.entry
  const existingPhoto = e?.photo_path
    ? (e.photo_path.startsWith('http') ? e.photo_path : `/storage/${e.photo_path}`)
    : ''

  formStates[card.entry_key] = {
    status: e?.status || (card.jenis_entri === 'tugas_lain' ? 'tugas_lain' : 'selesai'),
    sub_tipe_tugas: e?.sub_tipe_tugas || 'pengembangan_diri',
    judul_atau_materi: e?.judul_atau_materi || card.base_title || '',
    catatan: e?.catatan || '',
    publish_to_activities: Boolean(e?.publish_to_activities),
    photo_file: null,
    photo_preview: existingPhoto,
    students: (e?.students || []).map((st: any) => ({
      student_id: st.student_id,
      kelompok: st.kelompok || '',
      progres: st.progres || '',
      nilai: st.nilai || '',
      catatan: st.catatan || '',
    })),
  }

  if ((e?.students || []).length > 0 && isKbmUhEligible(card)) {
    hasUhByKey[card.entry_key] = true
  } else {
    hasUhByKey[card.entry_key] = false
  }

  if (card.muatan_pelajaran?.length) {
    const existingTitle = (e?.judul_atau_materi || card.base_title || '')
    const bracketMatch = existingTitle.match(/^\[([^\]]+)\]/)
    if (bracketMatch) {
      selectedMuatanByKey[card.entry_key] = bracketMatch[1]
    } else {
      const matched = card.muatan_pelajaran.find((m: string) =>
        existingTitle.toLowerCase().includes(m.toLowerCase())
      )
      selectedMuatanByKey[card.entry_key] = matched || ''
    }
  }

  if (isMorningCard(card)) {
    if (e?.status === 'tugas_lain') {
      const sub = e?.sub_tipe_tugas
      morningChoiceByKey[card.entry_key] = ['pengembangan_diri', 'tupoksi', 'tugas_tambahan', 'spiritual_amaliah'].includes(sub)
        ? sub
        : 'pengembangan_diri'
    } else {
      const titleLower = (e?.judul_atau_materi || card.base_title || '').toLowerCase()
      if (titleLower.includes('taudi')) morningChoiceByKey[card.entry_key] = 'taudi'
      else if (titleLower.includes('akselerasi')) morningChoiceByKey[card.entry_key] = 'calistung_akselerasi'
      else if (titleLower.includes('matrikulasi')) morningChoiceByKey[card.entry_key] = 'calistung_matrikulasi'
      else morningChoiceByKey[card.entry_key] = 'calistung_matrikulasi'
    }
  }
}

const ensureStudentsLoaded = async (classId: number | null) => {
  if (!classId) {
    if (allStudents.value.length === 0) {
      const res = await api.get('/students', { params: { per_page: 200 } })
      allStudents.value = res.data?.data?.data || res.data?.data || []
    }
    return
  }
  if (studentsByClass[classId]) return
  try {
    const res = await api.get('/students', { params: { class_id: classId, per_page: 100 } })
    studentsByClass[classId] = res.data?.data?.data || res.data?.data || []
  } catch (err) {
    console.error('Gagal memuat daftar siswa kelas', err)
  }
}

const loadToday = async () => {
  loading.value = true
  try {
    const res = await api.get('/daily-journals/today', { params: { tanggal: activeDate.value } })
    if (res.data?.success) {
      journalData.value = res.data.data
      for (const card of journalData.value.timeline || []) {
        initFormState(card)
      }
      if (!expandedKey.value && journalData.value.timeline?.length > 0) {
        const firstUnfilled = journalData.value.timeline.find((c: any) => !c.is_filled)
        expandedKey.value = (firstUnfilled || journalData.value.timeline[0]).entry_key
        if (firstUnfilled?.class_id) ensureStudentsLoaded(firstUnfilled.class_id)
      }
    }
  } catch (err: any) {
    journalData.value = null
    showNotify(err.response?.data?.message || 'Gagal memuat jurnal harian guru.', 'error')
  } finally {
    loading.value = false
  }
}

const loadMonitoring = async () => {
  loadingMonitoring.value = true
  try {
    const res = await api.get('/daily-journals/monitoring', { params: { tanggal: activeDate.value } })
    monitoringRows.value = res.data?.data?.teachers || []
  } catch (err: any) {
    showNotify(err.response?.data?.message || 'Gagal memuat rekap monitoring.', 'error')
  } finally {
    loadingMonitoring.value = false
  }
}

const selectedMuatanByKey = reactive<Record<string, string>>({})
const hasUhByKey = reactive<Record<string, boolean>>({})

const isKbmUhEligible = (card: any): boolean => {
  return ['kbm', 'madin', 'kokurikuler'].includes(card?.jenis_entri) && Boolean(card?.class_id)
}

const onToggleUh = async (card: any) => {
  if (hasUhByKey[card.entry_key] && card.class_id) {
    await ensureStudentsLoaded(card.class_id)
    if (formStates[card.entry_key]?.students.length === 0) {
      const classStudents = studentsByClass[card.class_id] || []
      const muatan = selectedMuatanByKey[card.entry_key]
      formStates[card.entry_key].students = classStudents.map(st => ({
        student_id: st.id,
        kelompok: muatan ? `${muatan} (UH)` : (card.class_name || 'UH'),
        progres: 'Ulangan Harian',
        nilai: '',
        catatan: '',
      }))
    }
  }
}

const onMuatanChange = (card: any) => {
  const muatan = selectedMuatanByKey[card.entry_key]
  const state = formStates[card.entry_key]
  if (!state || !muatan) return
  const current = (state.judul_atau_materi || '').trim()
  // Jika masih judul default/tema atau diawali "[...]", perbarui prefix mapel secara otomatis
  const cleaned = current.replace(/^\[[^\]]+\]\s*/, '')
  if (!cleaned || cleaned.toLowerCase() === (card.base_title || '').toLowerCase()) {
    state.judul_atau_materi = `[${muatan}] `
  } else {
    state.judul_atau_materi = `[${muatan}] ${cleaned}`
  }
}

const isMorningCard = (card: any): boolean => {
  const lbl = (card?.label_sesi || '').toLowerCase()
  return card?.jenis_entri === 'program_pagi'
    || card?.default_jenis === 'program_pagi'
    || lbl.includes('calistung')
    || lbl.includes('matrikulasi')
    || lbl.includes('program pagi')
}

const morningChoiceByKey = reactive<Record<string, string>>({})

const isCalistungGroupSelected = (entryKey: string): boolean => {
  const c = morningChoiceByKey[entryKey]
  return c === 'calistung_matrikulasi' || c === 'calistung_akselerasi'
}

const onMorningChoiceChange = (card: any) => {
  const choice = morningChoiceByKey[card.entry_key]
  const state = formStates[card.entry_key]
  if (!state) return

  if (choice === 'calistung_matrikulasi') {
    state.status = 'selesai'
    state.judul_atau_materi = 'Calistung - Kelompok Matrikulasi'
    ensureStudentsLoaded(card.class_id)
  } else if (choice === 'calistung_akselerasi') {
    state.status = 'selesai'
    state.judul_atau_materi = 'Calistung - Kelompok Akselerasi'
    ensureStudentsLoaded(card.class_id)
  } else if (choice === 'taudi') {
    state.status = 'selesai'
    state.judul_atau_materi = 'Taudi'
  } else {
    state.status = 'tugas_lain'
    state.sub_tipe_tugas = choice
    const labelMap: Record<string, string> = {
      pengembangan_diri: 'Pengembangan Diri',
      tupoksi: 'Tugas Pokok Lain (Tupoksi)',
      tugas_tambahan: 'Tugas Tambahan / Kedinasan',
      spiritual_amaliah: 'Aspek Spiritual / Amaliah',
    }
    state.judul_atau_materi = labelMap[choice] || card.base_title || 'Tugas Lain'
  }
}

const isDhuhaCard = (card: any): boolean => {
  return (card?.label_sesi || '').toLowerCase().includes('dhuha')
}

const loadClassStudentsIntoCard = async (card: any) => {
  if (!card?.class_id || !formStates[card.entry_key]) return
  await ensureStudentsLoaded(card.class_id)
  const classStudents = studentsByClass[card.class_id] || []
  const existingRowIds = new Set(formStates[card.entry_key].students.map(r => String(r.student_id)))
  const added = classStudents
    .filter(st => !existingRowIds.has(String(st.id)))
    .map(st => ({
      student_id: st.id,
      kelompok: card.class_name || 'Kelas',
      progres: 'Sholat Dhuha',
      nilai: '',
      catatan: '',
    }))
  formStates[card.entry_key].students = [...formStates[card.entry_key].students, ...added]
  if (added.length > 0) {
    showNotify(`${added.length} siswa kelas "${card.class_name || ''}" dimuat.`)
  }
}

const toggleCard = async (card: any) => {
  if (expandedKey.value === card.entry_key) {
    expandedKey.value = null
    return
  }
  expandedKey.value = card.entry_key
  if (['tahfidz', 'program_pagi'].includes(card.jenis_entri) || card.default_jenis === 'tahfidz' || isDhuhaCard(card)) {
    await ensureStudentsLoaded(card.class_id)
    if (isDhuhaCard(card) && card.class_id && formStates[card.entry_key]?.students.length === 0) {
      await loadClassStudentsIntoCard(card)
    }
  }
}

const handlePhotoChange = (entryKey: string, event: Event) => {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file || !formStates[entryKey]) return
  formStates[entryKey].photo_file = file
  formStates[entryKey].photo_preview = URL.createObjectURL(file)
}

const saveCard = async (card: any) => {
  const state = formStates[card.entry_key]
  if (!state) return

  if (card.requires_photo && state.status === 'selesai' && !state.photo_file && !state.photo_preview) {
    showNotify('Foto bukti wajib dilampirkan untuk sesi KBM, Madin, atau Kokurikuler.', 'error')
    return
  }

  savingKey.value = card.entry_key
  try {
    const fd = new FormData()
    fd.append('tanggal', activeDate.value)
    fd.append('entry_key', card.entry_key)
    fd.append('schedule_ids', JSON.stringify(card.schedule_ids || []))
    fd.append('jam_mulai', card.jam_mulai)
    fd.append('jam_selesai', card.jam_selesai)
    fd.append('label_sesi', card.label_sesi)
    if (card.class_id) fd.append('class_id', String(card.class_id))
    if (card.subject_id) fd.append('subject_id', String(card.subject_id))
    fd.append('jenis_entri', card.jenis_entri)
    if (state.status === 'tugas_lain' || card.jenis_entri === 'tugas_lain') {
      fd.append('sub_tipe_tugas', state.sub_tipe_tugas || 'tupoksi')
    }
    fd.append('judul_atau_materi', state.judul_atau_materi || '')
    fd.append('catatan', state.catatan || '')
    fd.append('status', state.status)
    fd.append('publish_to_activities', state.publish_to_activities ? '1' : '0')
    if (state.photo_file) fd.append('photo', state.photo_file)
    if ((card.jenis_entri === 'tahfidz' || card.default_jenis === 'tahfidz') && state.status === 'selesai') {
      fd.set('jenis_entri', 'tahfidz')
    }
    if (isMorningCard(card) && isCalistungGroupSelected(card.entry_key)) {
      fd.set('jenis_entri', 'program_pagi')
    }
    if (
      ['tahfidz', 'program_pagi'].includes(card.jenis_entri)
      || card.default_jenis === 'tahfidz'
      || isDhuhaCard(card)
      || (isMorningCard(card) && isCalistungGroupSelected(card.entry_key))
      || (isKbmUhEligible(card) && hasUhByKey[card.entry_key])
    ) {
      const isNonStudentMorning = isMorningCard(card) && !isCalistungGroupSelected(card.entry_key)
      if (!isNonStudentMorning) {
        const isDefaultTextMode = isDhuhaCard(card) || (isKbmUhEligible(card) && hasUhByKey[card.entry_key])
        const filteredRows = state.students.filter(s => {
          if (!s.student_id) return false
          // Pada Sholat Dhuha & UH (progres terisi default), hanya simpan siswa yang benar-benar diberi nilai atau catatan
          if (isDefaultTextMode) {
            return Boolean((s.nilai || '').trim() || (s.catatan || '').trim())
          }
          return Boolean((s.progres || '').trim() || (s.nilai || '').trim())
        })
        fd.append('students', JSON.stringify(filteredRows))
      }
    }

    await api.post('/daily-journals/entries', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })

    showNotify(`"${card.label_sesi}" berhasil disimpan & tersinkron.`)
    await loadToday()
  } catch (err: any) {
    showNotify(err.response?.data?.message || 'Gagal menyimpan entri jurnal.', 'error')
  } finally {
    savingKey.value = null
  }
}

const deleteExtraEntry = async (card: any) => {
  if (!card.entry?.id) return
  try {
    await api.delete(`/daily-journals/entries/${card.entry.id}`)
    showNotify('Entri tugas lain dihapus.')
    await loadToday()
  } catch (err: any) {
    showNotify(err.response?.data?.message || 'Gagal menghapus entri.', 'error')
  }
}

const submitJournal = async () => {
  const jId = journalData.value?.journal?.id
  if (!jId) {
    showNotify('Simpan minimal 1 sesi sebelum mengajukan jurnal.', 'error')
    return
  }
  submittingJournal.value = true
  try {
    await api.post(`/daily-journals/${jId}/submit`)
    showNotify('Jurnal harian berhasil dikirim ke Kepala Sekolah.')
    await loadToday()
  } catch (err: any) {
    showNotify(err.response?.data?.message || 'Gagal mengajukan jurnal.', 'error')
  } finally {
    submittingJournal.value = false
  }
}

const selectedCalistungGroupByKey = reactive<Record<string, string>>({})

const matchingCalistungGroups = (entryKey: string) => {
  const list = journalData.value?.calistung_groups || []
  const choice = morningChoiceByKey[entryKey]
  if (choice === 'calistung_matrikulasi' || choice === 'calistung_akselerasi') {
    return list.filter((g: any) => g.jenis === choice)
  }
  return list
}

const loadCalistungGroupIntoCard = (entryKey: string) => {
  const gid = selectedCalistungGroupByKey[entryKey]
  if (!gid || !journalData.value?.calistung_groups) return
  const group = journalData.value.calistung_groups.find((g: any) => String(g.id) === String(gid))
  if (!group || !formStates[entryKey]) return

  const existingIds = new Set(allStudents.value.map(s => s.id))
  for (const st of group.students || []) {
    if (!existingIds.has(st.id)) {
      allStudents.value.push({ id: st.id, nama_lengkap: st.nama_lengkap })
    }
  }

  const labelKel = group.school_class?.nama ? `${group.school_class.nama} - ${group.nama}` : group.nama
  formStates[entryKey].students = (group.students || []).map((st: any) => ({
    student_id: st.id,
    kelompok: labelKel,
    progres: '',
    nilai: '',
    catatan: '',
  }))
  formStates[entryKey].judul_atau_materi = group.jenis === 'calistung_akselerasi'
    ? `Calistung - Akselerasi (${group.school_class?.nama || group.nama})`
    : `Calistung - Matrikulasi (${group.school_class?.nama || group.nama})`
  showNotify(`${(group.students || []).length} siswa dari "${labelKel}" dimuat.`)
}

const selectedGroupByKey = reactive<Record<string, string>>({})

const loadGroupStudentsIntoCard = (entryKey: string) => {
  const gid = selectedGroupByKey[entryKey]
  if (!gid || !journalData.value?.tahfidz_groups) return
  const group = journalData.value.tahfidz_groups.find((g: any) => String(g.id) === String(gid))
  if (!group || !formStates[entryKey]) return

  // Pastikan opsi siswa berisi seluruh anggota kelompok
  const existingIds = new Set(allStudents.value.map(s => s.id))
  for (const st of group.students || []) {
    if (!existingIds.has(st.id)) {
      allStudents.value.push({ id: st.id, nama_lengkap: st.nama_lengkap })
    }
  }

  const existingRowIds = new Set(formStates[entryKey].students.map(r => String(r.student_id)))
  const added = (group.students || [])
    .filter((st: any) => !existingRowIds.has(String(st.id)))
    .map((st: any) => ({
      student_id: st.id,
      kelompok: group.nama,
      progres: '',
      nilai: '',
      catatan: '',
    }))

  formStates[entryKey].students = [...formStates[entryKey].students, ...added]
  showNotify(`${added.length} siswa dari "${group.nama}" dimuat ke jurnal.`)
}

const openObservation = async (card: any) => {
  await ensureStudentsLoaded(card.class_id)
  obsModal.value = {
    open: true,
    waktuLabel: `${card.jam_mulai} - ${card.jam_selesai} (${card.label_sesi})`,
    className: card.class_name || null,
    classId: card.class_id || null,
    journalEntryId: card.entry?.id || null,
  }
}

const onDateChange = () => {
  expandedKey.value = null
  if (activeTab.value === 'monitoring') loadMonitoring()
  else loadToday()
}

const hasTeacherProfile = computed(() => Boolean(auth.user?.teacher || (auth.user as any)?.profile_detail?.nip !== undefined || (auth.user as any)?.profile_detail?.jenis_ptk !== undefined))

const switchTab = (tab: 'my-journal' | 'monitoring') => {
  if (tab === 'my-journal' && !hasTeacherProfile.value) {
    activeTab.value = 'monitoring'
    loadMonitoring()
    return
  }
  activeTab.value = tab
  if (tab === 'monitoring') loadMonitoring()
  else loadToday()
}

onMounted(() => {
  if ((auth.isAdmin || auth.isPengawas) && !hasTeacherProfile.value) {
    activeTab.value = 'monitoring'
    loadMonitoring()
    return
  }
  loadToday()
})
</script>

<template>
  <div class="space-y-5 max-w-5xl mx-auto pb-14">
    <!-- Header Card -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 space-y-4">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h1 class="text-xl font-bold text-slate-900">Jurnal Harian Guru</h1>
          <p class="text-xs text-slate-500 mt-0.5">
            Otomatis terhubung dengan <strong>Jadwal Mingguan KBM</strong>, Tahfidz & Kegiatan, dan Catatan Observasi.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <input
            v-model="activeDate"
            type="date"
            @change="onDateChange"
            class="px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-emerald-400"
          />
          <button
            v-if="activeTab === 'my-journal' && journalData"
            @click="showExtraModal = true"
            :disabled="isSemesterLocked"
            class="px-3 py-2 rounded-xl text-xs font-semibold bg-slate-800 hover:bg-slate-900 text-white disabled:opacity-50 cursor-pointer"
          >
            + Tugas Lain
          </button>
          <button
            v-if="activeTab === 'my-journal' && auth.isWaliKelas"
            @click="router.push('/my-schedule?mode=homeroom')"
            class="px-3 py-2 rounded-xl text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200 hover:bg-amber-100 cursor-pointer"
          >
            Absensi Wali Kelas
          </button>
        </div>
      </div>

      <!-- Tab Switcher for Admin / Kepsek / Pengawas -->
      <div v-if="auth.isAdmin || auth.isPengawas" class="flex items-center gap-2 border-t border-slate-100 pt-3">
        <button
          v-if="hasTeacherProfile"
          @click="switchTab('my-journal')"
          :class="activeTab === 'my-journal' ? 'bg-emerald-600 text-white font-bold' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 font-semibold'"
          class="px-3.5 py-1.5 rounded-xl text-xs cursor-pointer transition"
        >
          Jurnal Saya
        </button>
        <button
          @click="switchTab('monitoring')"
          :class="activeTab === 'monitoring' ? 'bg-emerald-600 text-white font-bold' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 font-semibold'"
          class="px-3.5 py-1.5 rounded-xl text-xs cursor-pointer transition"
        >
          Monitoring Guru
        </button>
      </div>

      <!-- Progress Bar -->
      <div v-if="activeTab === 'my-journal' && journalData" class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2 border-t border-slate-100">
        <div class="flex-1 space-y-1">
          <div class="flex items-center justify-between text-xs">
            <span class="font-semibold text-slate-700 capitalize">
              {{ journalData.hari }}, {{ journalData.tanggal }}
              <span v-if="journalData.semester" class="text-slate-400 font-normal">• {{ journalData.semester.nama_lengkap }}</span>
            </span>
            <span class="font-mono font-bold text-emerald-700">
              {{ journalData.progress.filled }} / {{ journalData.progress.total }} sesi ({{ progressPct }}%)
            </span>
          </div>
          <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
            <div class="h-full bg-emerald-500 rounded-full transition-all duration-300" :style="{ width: `${progressPct}%` }" />
          </div>
        </div>

        <div class="flex items-center gap-2">
          <span
            v-if="journalData.journal?.status === 'submitted'"
            class="px-3 py-1.5 rounded-xl text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200"
          >
            Terkirim
          </span>
          <button
            v-else-if="!isSemesterLocked && journalData.progress.filled > 0"
            @click="submitJournal"
            :disabled="submittingJournal"
            class="px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white disabled:opacity-50 cursor-pointer"
          >
            {{ submittingJournal ? 'Mengirim...' : 'Kirim' }}
          </button>
        </div>
      </div>
    </div>

    <!-- TAB: MONITORING KEPSEK / ADMIN -->
    <div v-if="activeTab === 'monitoring'" class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
      <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
        <h2 class="text-sm font-bold text-slate-800">Rekap Keterisian Jurnal Guru — {{ activeDate }}</h2>
        <span class="text-xs text-slate-500">{{ monitoringRows.length }} guru</span>
      </div>
      <div v-if="loadingMonitoring" class="p-8 text-center text-xs text-slate-400">Memuat monitoring...</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-xs">
          <thead class="bg-slate-50 text-slate-600">
            <tr>
              <th class="px-4 py-2.5 text-left font-semibold">Nama Guru</th>
              <th class="px-4 py-2.5 text-center font-semibold">Jadwal Hari Ini</th>
              <th class="px-4 py-2.5 text-center font-semibold">Terisi</th>
              <th class="px-4 py-2.5 text-center font-semibold">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="row in monitoringRows"
              :key="row.teacher_id"
              @click="router.push({ path: '/rekap-jurnal-guru', query: row.journal_id ? { teacher_id: String(row.teacher_id), journal_id: String(row.journal_id) } : { teacher_id: String(row.teacher_id) } })"
              class="hover:bg-emerald-50/60 cursor-pointer transition"
            >
              <td class="px-4 py-2.5 font-semibold text-slate-800 hover:text-emerald-700">{{ row.nama_lengkap }}</td>
              <td class="px-4 py-2.5 text-center font-mono">{{ row.expected_slots }}</td>
              <td class="px-4 py-2.5 text-center font-mono font-bold text-emerald-700">{{ row.filled_entries }}</td>
              <td class="px-4 py-2.5 text-center">
                <span
                  :class="row.status === 'submitted' ? 'bg-blue-100 text-blue-800' : row.status === 'draft' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-500'"
                  class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase"
                >
                  {{ row.status.replace('_', ' ') }}
                </span>
              </td>
            </tr>
            <tr v-if="monitoringRows.length === 0">
              <td colspan="4" class="px-4 py-10 text-center text-slate-400">
                Belum ada jadwal aktif atau jurnal guru pada tanggal ini.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- TAB: JURNAL SAYA (TIMELINE) -->
    <div v-else class="space-y-3">
      <!-- Banner Hari Libur -->
      <div
        v-if="journalData?.holiday_info?.is_holiday"
        class="p-5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-900 text-center space-y-1.5"
      >
        <div class="text-xs font-black uppercase tracking-wider text-rose-600">Hari Libur</div>
        <div class="text-base font-bold">{{ journalData.holiday_info.name || 'Hari Libur' }}</div>
        <p class="text-xs text-rose-700/85">
          Guru & tendik <strong>tidak perlu mengisi jurnal harian</strong> pada hari libur.
        </p>
      </div>

      <!-- Banner Agenda Khusus (PSTS/PSAS, Pramuka Siaga, dll.) -->
      <div
        v-if="!journalData?.holiday_info?.is_holiday && (journalData?.calendar_events?.length || 0) > 0"
        class="p-4 rounded-2xl bg-indigo-50 border border-indigo-200 text-indigo-900 space-y-1"
      >
        <div class="text-[10.5px] font-black uppercase tracking-wider text-indigo-600">Agenda Khusus Kalender Akademik</div>
        <div v-for="ev in journalData.calendar_events" :key="ev.id" class="text-xs">
          <strong class="text-indigo-950">{{ ev.judul }}</strong>
          <span v-if="ev.mode_jurnal === 'ganti_semua'" class="ml-1.5 px-2 py-0.5 rounded-full bg-indigo-600 text-white text-[9.5px] font-bold">
            1 Kartu Seharian
          </span>
          <span v-else-if="ev.mode_jurnal === 'sebagian'" class="ml-1.5 px-2 py-0.5 rounded-full bg-indigo-200 text-indigo-900 text-[9.5px] font-bold">
            Kartu Tambahan
          </span>
          <p v-if="ev.deskripsi" class="text-[11px] text-indigo-700/85 mt-0.5">{{ ev.deskripsi }}</p>
        </div>
      </div>

      <div v-if="loading" class="bg-white rounded-2xl border border-slate-100 p-10 text-center text-xs text-slate-400">
        Memuat jadwal & jurnal harian...
      </div>

      <div
        v-else-if="journalData?.holiday_info?.is_holiday"
        class="hidden"
      />

      <div
        v-else-if="!journalData || (journalData.timeline || []).length === 0"
        class="bg-white rounded-2xl border border-dashed border-slate-200 p-10 text-center space-y-2"
      >
        <p class="text-sm font-bold text-slate-700">Belum ada jadwal mengajar pada tanggal ini.</p>
        <p class="text-xs text-slate-500">
          Pastikan guru pengajar sudah ditetapkan di menu <strong>Kelas & Jadwal → Jadwal Pelajaran</strong>, atau tambahkan aktivitas manual via tombol <strong>+ Tugas Lain</strong>.
        </p>
      </div>

      <div v-else class="space-y-3">
        <div
          v-for="card in journalData.timeline"
          :key="card.entry_key"
          class="bg-white rounded-2xl border border-slate-200/80 border-l-4 shadow-2xs overflow-hidden"
          :class="badgeStyle(card.jenis_entri).border"
        >
          <!-- Card Header (Click to expand) -->
          <div
            @click="toggleCard(card)"
            class="px-4 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 cursor-pointer hover:bg-slate-50/70 transition"
          >
            <div class="flex flex-wrap items-center gap-2.5">
              <span class="font-mono text-xs font-bold text-slate-700 bg-slate-100 px-2.5 py-1 rounded-lg whitespace-nowrap">
                {{ card.jam_mulai }} – {{ card.jam_selesai }}
              </span>
              <span :class="card.is_special_event ? 'bg-indigo-600 text-white' : badgeStyle(card.jenis_entri).pill" class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase">
                {{ card.is_special_event ? 'Kegiatan Khusus' : badgeStyle(card.jenis_entri).label }}
              </span>
              <span class="text-sm font-bold text-slate-900">{{ card.label_sesi }}</span>
              <span v-if="card.class_name" class="text-xs text-slate-500">• {{ card.class_name }}</span>
              <span v-if="card.is_homeroom_auto" class="text-[10px] bg-amber-50 text-amber-700 border border-amber-200 px-1.5 py-0.5 rounded">
                Wali Kelas
              </span>
              <span v-if="card.is_scheduled === false" class="text-[10px] bg-slate-100 text-slate-600 border border-slate-200 px-1.5 py-0.5 rounded">
                Tidak Terjadwal
              </span>
            </div>

            <div class="flex items-center gap-2">
              <span
                :class="card.is_filled ? (card.entry?.status === 'tugas_lain' ? 'bg-slate-200 text-slate-700' : 'bg-emerald-100 text-emerald-800') : 'bg-amber-50 text-amber-700 border border-amber-200'"
                class="px-2.5 py-0.5 rounded-full text-[10px] font-bold"
              >
                {{ card.is_filled ? (card.entry?.status === 'tugas_lain' ? 'Tugas Lain' : 'Tersimpan') : 'Belum Diisi' }}
              </span>
              <span class="text-slate-400 text-xs">{{ expandedKey === card.entry_key ? '▲' : '▼' }}</span>
            </div>
          </div>

          <!-- Expanded Accordion Body -->
          <div v-if="expandedKey === card.entry_key && formStates[card.entry_key]" class="px-4 pb-4 pt-2 border-t border-slate-100 space-y-3.5 text-xs">
            <!-- Dropdown Tunggal Pilihan Program Pagi -->
            <div v-if="isMorningCard(card)" class="max-w-md">
              <label class="block font-semibold text-slate-700 mb-1">Pilihan Kegiatan Program Pagi</label>
              <select
                v-model="morningChoiceByKey[card.entry_key]"
                :disabled="isSemesterLocked"
                @change="onMorningChoiceChange(card)"
                class="w-full px-3 py-2 border border-teal-300 rounded-xl bg-white font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-400"
              >
                <optgroup label="Calistung">
                  <option value="calistung_matrikulasi">Calistung — Kelompok Matrikulasi</option>
                  <option value="calistung_akselerasi">Calistung — Kelompok Akselerasi</option>
                </optgroup>
                <optgroup label="Tidak Terjadwal Calistung">
                  <option value="taudi">Taudi</option>
                  <option value="tupoksi">Melakukan Tugas Pokok Lain (Tupoksi)</option>
                  <option value="tugas_tambahan">Tugas Tambahan / Kedinasan</option>
                  <option value="pengembangan_diri">Pengembangan Diri</option>
                  <option value="spiritual_amaliah">Aspek Spiritual / Amaliah</option>
                </optgroup>
              </select>
            </div>

            <!-- Shortcut Muat Kelompok Calistung (per Kelas) -->
            <div
              v-if="isMorningCard(card) && isCalistungGroupSelected(card.entry_key) && matchingCalistungGroups(card.entry_key).length > 0"
              class="flex flex-wrap items-center gap-2 p-2.5 rounded-xl bg-blue-50/80 border border-blue-200/80"
            >
              <span class="font-bold text-blue-900">Kelompok Kelas:</span>
              <select
                v-model="selectedCalistungGroupByKey[card.entry_key]"
                class="px-2.5 py-1 rounded-lg border border-blue-300 bg-white text-xs focus:outline-none focus:ring-2 focus:ring-blue-400"
              >
                <option value="">-- Pilih Kelompok Kelas --</option>
                <option v-for="g in matchingCalistungGroups(card.entry_key)" :key="g.id" :value="String(g.id)">
                  {{ g.school_class?.nama ? `${g.school_class.nama} — ` : '' }}{{ g.nama }} ({{ g.students?.length || 0 }} siswa)
                </option>
              </select>
              <button
                type="button"
                @click="loadCalistungGroupIntoCard(card.entry_key)"
                :disabled="!selectedCalistungGroupByKey[card.entry_key] || isSemesterLocked"
                class="px-3 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold disabled:opacity-50 cursor-pointer"
              >
                Isi Siswa Kelompok
              </button>
            </div>

            <!-- Morning Program Guide from Sheet2 (khusus Matrikulasi / Akselerasi) -->
            <div
              v-if="card.morning_guide && isMorningCard(card) && isCalistungGroupSelected(card.entry_key)"
              class="p-3 rounded-xl bg-teal-50/80 border border-teal-200/80 text-teal-900 space-y-1"
            >
              <div class="font-bold">Panduan Harian ({{ journalData.hari }})</div>
              <div v-if="morningChoiceByKey[card.entry_key] === 'calistung_matrikulasi'">
                <strong>Kelompok Matrikulasi:</strong> {{ card.morning_guide.matrikulasi }}
              </div>
              <div v-else>
                <strong>Kelompok Akselerasi:</strong> {{ card.morning_guide.akselerasi }}
              </div>
              <div class="text-[11px] opacity-85"><strong>Indikator diamati:</strong> {{ card.morning_guide.indikator }}</div>
            </div>

            <!-- Dropdown Status / Mode Selector (disembunyikan pada Program Pagi & Kegiatan Khusus) -->
            <div v-if="!isMorningCard(card) && !card.is_special_event && (card.jenis_entri !== 'tugas_lain' || card.default_jenis === 'tahfidz')" class="flex flex-wrap items-center gap-2">
              <span class="font-semibold text-slate-600 mr-1">Pelaksanaan:</span>
              <button
                type="button"
                @click="formStates[card.entry_key].status = 'selesai'"
                :class="formStates[card.entry_key].status === 'selesai' ? 'bg-emerald-600 text-white font-bold' : 'bg-slate-100 text-slate-600'"
                class="px-3 py-1 rounded-lg cursor-pointer"
              >
                {{ card.default_jenis === 'tahfidz' || card.jenis_entri === 'tahfidz' ? 'Kelompok Tahfidz / Iqro' : 'Sesuai Jadwal' }}
              </button>
              <button
                type="button"
                @click="formStates[card.entry_key].status = 'tugas_lain'"
                :class="formStates[card.entry_key].status === 'tugas_lain' ? 'bg-slate-800 text-white font-bold' : 'bg-slate-100 text-slate-600'"
                class="px-3 py-1 rounded-lg cursor-pointer"
              >
                Tugas Lain / Kedinasan
              </button>
            </div>

            <div v-if="!isMorningCard(card) && (formStates[card.entry_key].status === 'tugas_lain' || card.jenis_entri === 'tugas_lain')" class="max-w-sm">
              <label class="block font-semibold text-slate-700 mb-1">
                {{ card.is_scheduled === false ? 'Melaksanakan Tugas Lain (Tidak Terjadwal di Jadwal)' : 'Jenis Tugas Lain' }}
              </label>
              <select v-model="formStates[card.entry_key].sub_tipe_tugas" class="w-full px-3 py-1.5 border border-slate-200 rounded-xl bg-white">
                <option value="pengembangan_diri">Pengembangan Diri</option>
                <option value="tupoksi">Tugas Pokok Fungsi</option>
                <option value="tugas_tambahan">Tugas Tambahan / Kedinasan</option>
                <option value="spiritual_amaliah">Aspek Spiritual / Amaliah</option>
              </select>
            </div>

            <!-- Pilihan Muatan / Mata Pelajaran untuk KBM Tematik -->
            <div
              v-if="card.muatan_pelajaran?.length && formStates[card.entry_key].status === 'selesai' && ['kbm', 'kokurikuler'].includes(card.jenis_entri)"
              class="p-3 rounded-xl bg-blue-50/70 border border-blue-200/80 space-y-1.5"
            >
              <label class="block font-bold text-blue-900 text-[11px]">
                Pilih Mata Pelajaran ({{ card.subject_kode }}) yang Diajarkan:
              </label>
              <div class="flex flex-wrap gap-1.5">
                <button
                  v-for="m in card.muatan_pelajaran"
                  :key="m"
                  type="button"
                  :disabled="isSemesterLocked"
                  @click="selectedMuatanByKey[card.entry_key] = m; onMuatanChange(card)"
                  :class="selectedMuatanByKey[card.entry_key] === m
                    ? 'bg-blue-600 text-white font-bold shadow-2xs'
                    : 'bg-white text-blue-800 border border-blue-200 hover:bg-blue-100 font-medium'"
                  class="px-2.5 py-1 rounded-lg text-[11px] transition cursor-pointer disabled:opacity-50"
                >
                  {{ m }}
                </button>
              </div>
              <p class="text-[10.5px] text-blue-700/80">
                Jadwal tetap terhubung ke <strong>{{ card.subject_kode }}</strong>, namun mapel spesifik tercatat otomatis di <strong>Jurnal KBM</strong>.
              </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
              <div>
                <label class="block font-semibold text-slate-700 mb-1">
                  {{ formStates[card.entry_key].status === 'tugas_lain' ? 'Keterangan Tugas' : 'Materi / Fokus Kegiatan' }}
                </label>
                <input
                  v-model="formStates[card.entry_key].judul_atau_materi"
                  type="text"
                  :disabled="isSemesterLocked"
                  placeholder="Isi materi ajar / ringkasan kegiatan..."
                  class="w-full px-3 py-2 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-400"
                />
              </div>

              <div>
                <label class="block font-semibold text-slate-700 mb-1">
                  Foto Bukti
                  <span v-if="card.requires_photo && formStates[card.entry_key].status === 'selesai'" class="text-rose-600">* (wajib)</span>
                  <span v-else class="text-slate-400 font-normal">(opsional)</span>
                </label>
                <div class="flex items-center gap-2">
                  <input
                    type="file"
                    accept="image/*"
                    :disabled="isSemesterLocked"
                    @change="handlePhotoChange(card.entry_key, $event)"
                    class="text-[11px] file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200"
                  />
                  <img
                    v-if="formStates[card.entry_key].photo_preview"
                    :src="formStates[card.entry_key].photo_preview"
                    class="w-10 h-10 rounded-lg object-cover border border-slate-200 shrink-0"
                  />
                </div>
              </div>
            </div>

            <div>
              <label class="block font-semibold text-slate-700 mb-1">Catatan Pelaksanaan</label>
              <textarea
                v-model="formStates[card.entry_key].catatan"
                rows="2"
                :disabled="isSemesterLocked"
                placeholder="Catatan perkembangan kelas, kendala, atau tindak lanjut..."
                class="w-full px-3 py-2 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-400"
              />
            </div>

            <!-- Shortcut Muat Kelompok Iqro / Al-Qur'an & Tahfidz -->
            <div
              v-if="(card.jenis_entri === 'tahfidz' || card.default_jenis === 'tahfidz') && (journalData?.tahfidz_groups?.length || 0) > 0 && formStates[card.entry_key].status === 'selesai'"
              class="flex flex-wrap items-center gap-2 p-2.5 rounded-xl bg-emerald-50/80 border border-emerald-200/80"
            >
              <span class="font-bold text-emerald-900">Kelompok Tahfidz:</span>
              <select
                v-model="selectedGroupByKey[card.entry_key]"
                class="px-2.5 py-1 rounded-lg border border-emerald-300 bg-white text-xs focus:outline-none focus:ring-2 focus:ring-emerald-400"
              >
                <option value="">-- Pilih Kelompok --</option>
                <option v-for="g in journalData.tahfidz_groups" :key="g.id" :value="String(g.id)">
                  {{ g.nama }} ({{ g.jenis === 'iqro_tahfidz' ? 'Iqro & Tahfidz' : "Al-Qur'an & Tahfidz" }} • {{ g.students?.length || 0 }} siswa)
                </option>
              </select>
              <button
                type="button"
                @click="loadGroupStudentsIntoCard(card.entry_key)"
                :disabled="!selectedGroupByKey[card.entry_key] || isSemesterLocked"
                class="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold disabled:opacity-50 cursor-pointer"
              >
                Isi Siswa Kelompok
              </button>
            </div>

            <!-- Shortcut Muat Siswa Kelas untuk Sholat Dhuha -->
            <div
              v-if="isDhuhaCard(card) && card.class_id && formStates[card.entry_key].status === 'selesai'"
              class="flex flex-wrap items-center justify-between gap-2 p-2.5 rounded-xl bg-amber-50/80 border border-amber-200/80"
            >
              <span class="font-bold text-amber-900">Penilaian Sholat Dhuha per Kelas ({{ card.class_name }})</span>
              <button
                type="button"
                @click="loadClassStudentsIntoCard(card)"
                :disabled="isSemesterLocked"
                class="px-3 py-1 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold disabled:opacity-50 cursor-pointer"
              >
                Muat Siswa Kelas
              </button>
            </div>

            <!-- Toggle Ulangan Harian (UH) untuk KBM / Madin / Kokurikuler -->
            <div
              v-if="isKbmUhEligible(card) && formStates[card.entry_key].status === 'selesai'"
              class="flex flex-wrap items-center justify-between gap-2 p-2.5 rounded-xl bg-violet-50/70 border border-violet-200/80"
            >
              <label class="inline-flex items-center gap-2 font-bold text-violet-900 cursor-pointer">
                <input
                  type="checkbox"
                  v-model="hasUhByKey[card.entry_key]"
                  :disabled="isSemesterLocked"
                  @change="onToggleUh(card)"
                  class="rounded border-violet-300 text-violet-600"
                />
                <span>Ada Ulangan Harian (UH) / Asesmen di sesi ini</span>
              </label>
              <span v-if="hasUhByKey[card.entry_key]" class="text-[10.5px] text-violet-700">
                Isi nilai UH per siswa di bawah
              </span>
            </div>

            <!-- Multi-Student Progress Editor for Tahfidz, Program Pagi (Calistung), Sholat Dhuha & UH KBM -->
            <JournalStudentRowsEditor
              v-if="(isMorningCard(card) && isCalistungGroupSelected(card.entry_key)) || (!isMorningCard(card) && (['tahfidz', 'program_pagi'].includes(card.jenis_entri) || card.default_jenis === 'tahfidz' || isDhuhaCard(card) || (isKbmUhEligible(card) && hasUhByKey[card.entry_key])) && formStates[card.entry_key].status === 'selesai')"
              v-model="formStates[card.entry_key].students"
              :students-options="card.class_id ? (studentsByClass[card.class_id] || []) : allStudents"
              :placeholder-progres="hasUhByKey[card.entry_key] && isKbmUhEligible(card) ? 'Topik UH (mis. Pecahan)' : (isDhuhaCard(card) ? 'Mis. Sholat Dhuha / Hadir / Udzur' : ((card.jenis_entri === 'tahfidz' || card.default_jenis === 'tahfidz') ? 'Mis. An-Naba 1-15 / Iqro 3 hal 12' : 'Mis. Lancar membaca paragraf 1'))"
              :readonly-group="card.jenis_entri === 'tahfidz' || card.default_jenis === 'tahfidz' || isDhuhaCard(card) || (isKbmUhEligible(card) && hasUhByKey[card.entry_key]) || (isMorningCard(card) && isCalistungGroupSelected(card.entry_key) && matchingCalistungGroups(card.entry_key).length > 0)"
              :disabled="isSemesterLocked"
            />

            <!-- Actions Bar -->
            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
              <div class="flex flex-wrap items-center gap-3">
                <label v-if="card.class_id" class="inline-flex items-center gap-1.5 text-slate-600 cursor-pointer">
                  <input type="checkbox" v-model="formStates[card.entry_key].publish_to_activities" :disabled="isSemesterLocked" class="rounded border-slate-300 text-emerald-600" />
                  <span>Tampilkan di Kegiatan Kelas</span>
                </label>

                <button
                  type="button"
                  @click="openObservation(card)"
                  class="px-2.5 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 font-semibold cursor-pointer"
                >
                  + Observasi ABC
                  <span v-if="card.entry?.observations_count" class="ml-1 font-mono">({{ card.entry.observations_count }})</span>
                </button>
              </div>

              <div class="flex items-center gap-2">
                <button
                  v-if="card.source === 'extra' && !isSemesterLocked"
                  type="button"
                  @click="deleteExtraEntry(card)"
                  class="px-3 py-1.5 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 font-semibold cursor-pointer"
                >
                  Hapus
                </button>
                <button
                  type="button"
                  :disabled="isSemesterLocked || savingKey === card.entry_key"
                  @click="saveCard(card)"
                  class="px-4 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold disabled:opacity-50 cursor-pointer"
                >
                  {{ savingKey === card.entry_key ? 'Menyimpan...' : 'Simpan Sesi' }}
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Modals -->
    <JournalQuickObservationModal
      :open="obsModal.open"
      :tanggal="activeDate"
      :waktu-label="obsModal.waktuLabel"
      :class-name="obsModal.className"
      :journal-entry-id="obsModal.journalEntryId"
      :students-options="obsModal.classId ? (studentsByClass[obsModal.classId] || []) : allStudents"
      @close="obsModal.open = false"
      @saved="loadToday"
      @notify="p => showNotify(p.text, p.type)"
    />

    <JournalExtraTaskModal
      :open="showExtraModal"
      :tanggal="activeDate"
      @close="showExtraModal = false"
      @saved="loadToday"
      @notify="p => showNotify(p.text, p.type)"
    />
  </div>
</template>
