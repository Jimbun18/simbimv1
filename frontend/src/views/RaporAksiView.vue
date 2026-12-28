<script setup lang="ts">
import { ref, computed, onMounted, watch, nextTick } from 'vue';
import api from '../services/api';
import { useAuthStore } from '../stores/auth';
import { showSuccess, showError } from '../services/swal';
import kopResmiImg from '../assets/kop-resmi.png';
import AksiRanking from '../components/report-card/AksiRanking.vue';

interface AksiItem {
  key: string;
  label: string;
}

interface AksiCategory {
  no: string;
  kategori: string;
  items: AksiItem[];
}

interface AksiStudentRow {
  student_id: number;
  nis: string;
  nisn: string;
  nama_lengkap: string;
  nama_panggilan?: string | null;
  assessment_id?: number | null;
  no_surat: string;
  scores: Record<string, { angka: number | null; huruf: string | null }>;
  jumlah: number | null;
  indeks_prestasi: number | null;
  predikat: string | null;
  keterangan: string;
  tanggal_rapor: string;
}

const auth = useAuthStore();

const classes = ref<any[]>([]);
const academicYears = ref<any[]>([]);
const semesters = ref<any[]>([]);
const selectedClassId = ref<string | number>('');
const selectedAcademicYearId = ref<string | number>('');
const selectedSemester = ref<'Gasal' | 'Genap'>('Gasal');

const isSemesterLocked = computed(() => {
  const semKey = selectedSemester.value.toLowerCase();
  const sem = semesters.value.find(
    (s: any) =>
      String(s.academic_year_id) === String(selectedAcademicYearId.value) &&
      String(s.semester).toLowerCase() === semKey
  );
  if (!sem) return false;
  return Boolean(sem.is_locked) || sem.status === 'terkunci';
});

const isReadOnlyOrLocked = computed(() => auth.isReadOnly || isSemesterLocked.value);

const template = ref<AksiCategory[]>([]);
const students = ref<AksiStudentRow[]>([]);
const currentClass = ref<any>(null);
const kepalaSekolahNama = ref<string>('Yuniatul Inayah, A.Md., S.Pd.');
const kepalaSekolahNip = ref<string | null>(null);
const loading = ref(false);
const saving = ref(false);
const importing = ref(false);
const exporting = ref(false);

const importInputRef = ref<HTMLInputElement | null>(null);
const editingStudent = ref<AksiStudentRow | null>(null);
const printStudent = ref<AksiStudentRow | null>(null);
const showRankingPage = ref(false);
const globalTanggalRapor = ref<string>('Purwokerto, 20 Desember 2026');

const selectedAcademicYearName = computed(() => {
  return academicYears.value.find((y) => String(y.id) === String(selectedAcademicYearId.value))?.nama || '-';
});

const allItems = computed(() => template.value.flatMap((c) => c.items));

const scoreToLetter = (score: number | null | undefined): string | null => {
  if (score === null || score === undefined || isNaN(Number(score))) return null;
  const n = Number(score);
  if (n >= 3.9) return 'A';
  if (n >= 3.65) return 'A-';
  if (n >= 3.3) return 'B+';
  if (n >= 2.8) return 'B';
  return 'C';
};

const ipToPredikat = (ip: number | null | undefined): string | null => {
  if (ip === null || ip === undefined || isNaN(Number(ip))) return null;
  const n = Number(ip);
  if (n >= 3.65) return 'Mumtaz';
  if (n >= 3.3) return 'Jayyid Jiddan';
  if (n >= 2.8) return 'Jayyid';
  return 'Maqbul';
};

const recalculateStudent = (st: AksiStudentRow) => {
  const nums: number[] = [];
  allItems.value.forEach((item) => {
    const entry = st.scores[item.key];
    if (!entry) return;
    if (entry.angka !== null && entry.angka !== undefined && !isNaN(Number(entry.angka))) {
      const val = Number(entry.angka);
      entry.angka = val;
      entry.huruf = scoreToLetter(val);
      nums.push(val);
    } else {
      entry.angka = null;
      entry.huruf = null;
    }
  });

  if (nums.length > 0) {
    const sum = Math.round(nums.reduce((a, b) => a + b, 0) * 100) / 100;
    const ip = Math.round((sum / nums.length) * 1000) / 1000;
    st.jumlah = sum;
    st.indeks_prestasi = ip;
    st.predikat = ipToPredikat(ip);
  } else {
    st.jumlah = null;
    st.indeks_prestasi = null;
    st.predikat = null;
  }
};

const fetchMasterData = async () => {
  try {
    const [clsRes, ayRes, semRes] = await Promise.all([
      api.get('/classes?all=true'),
      api.get('/academic-years'),
      api.get('/semesters'),
    ]);
    let allClasses = clsRes.data.data || [];
    if (!auth.canMonitor && auth.isWaliKelas) {
      const homerooms = auth.user?.profile_detail?.homeroom_classes || [];
      const homeroomIds = homerooms.map((h: any) => Number(h.id));
      const teacherId = auth.user?.teacher?.id ?? auth.user?.profile_detail?.id;
      allClasses = allClasses.filter(
        (cl: any) => homeroomIds.includes(Number(cl.id)) || (teacherId && Number(cl.wali_kelas_id) === Number(teacherId))
      );
    }
    classes.value = allClasses;
    academicYears.value = ayRes.data.data || [];
    semesters.value = semRes.data.data || [];

    if (classes.value.length > 0) {
      selectedClassId.value = classes.value[0].id;
    }
    const activeSem = semesters.value.find((s: any) => s.status === 'aktif');
    if (activeSem) {
      selectedAcademicYearId.value = activeSem.academic_year_id;
      selectedSemester.value = String(activeSem.semester).toLowerCase() === 'genap' ? 'Genap' : 'Gasal';
    } else {
      const activeAy = academicYears.value.find((ay: any) => ay.status === 'aktif');
      if (activeAy) {
        selectedAcademicYearId.value = activeAy.id;
      } else if (academicYears.value.length > 0) {
        selectedAcademicYearId.value = academicYears.value[0].id;
      }
    }

    await loadAksi();
  } catch (err: any) {
    showError('Gagal Memuat Master Data', err);
  }
};

const loadAksi = async () => {
  if (!selectedClassId.value) return;
  loading.value = true;
  try {
    const res = await api.get('/aksi-assessments', {
      params: {
        class_id: selectedClassId.value,
        academic_year_id: selectedAcademicYearId.value || undefined,
        semester: selectedSemester.value,
      },
    });
    if (res.data?.success) {
      currentClass.value = res.data.data.class;
      kepalaSekolahNama.value = res.data.data.kepala_sekolah_nama || 'Yuniatul Inayah, A.Md., S.Pd.';
      kepalaSekolahNip.value = res.data.data.kepala_sekolah_nip || null;
      template.value = res.data.data.template || [];
      const rawStudents = res.data.data.students || [];
      students.value = rawStudents.map((st: any) => {
        const scores: Record<string, { angka: number | null; huruf: string | null }> = {};
        allItems.value.forEach((item) => {
          const existing = st.scores?.[item.key];
          scores[item.key] = {
            angka: existing?.angka !== undefined && existing?.angka !== null ? Number(existing.angka) : null,
            huruf: existing?.huruf ?? null,
          };
        });
        const row: AksiStudentRow = {
          student_id: st.student_id,
          nis: st.nis,
          nisn: st.nisn,
          nama_lengkap: st.nama_lengkap,
          nama_panggilan: st.nama_panggilan,
          assessment_id: st.assessment_id,
          no_surat: st.no_surat || '',
          scores,
          jumlah: st.jumlah ?? null,
          indeks_prestasi: st.indeks_prestasi ?? null,
          predikat: st.predikat ?? null,
          keterangan: st.keterangan || '',
          tanggal_rapor: st.tanggal_rapor || '',
        };
        recalculateStudent(row);
        return row;
      });
      const firstSavedDate = students.value.find((s) => s.tanggal_rapor && s.tanggal_rapor.trim() !== '')?.tanggal_rapor;
      globalTanggalRapor.value = firstSavedDate || (selectedSemester.value === 'Gasal' ? 'Purwokerto, 20 Desember 2026' : 'Purwokerto, 20 Juni 2026');
    }
  } catch (err: any) {
    showError('Gagal Memuat Rapor AKSI', err);
  } finally {
    loading.value = false;
  }
};

const saveAll = async () => {
  if (!selectedClassId.value || isReadOnlyOrLocked.value) return;
  saving.value = true;
  try {
    const res = await api.post('/aksi-assessments/batch', {
      class_id: selectedClassId.value,
      academic_year_id: selectedAcademicYearId.value || undefined,
      semester: selectedSemester.value,
      records: students.value.map((st) => ({
        student_id: st.student_id,
        no_surat: st.no_surat || null,
        scores: st.scores,
        keterangan: st.keterangan || null,
        tanggal_rapor: globalTanggalRapor.value.trim() || st.tanggal_rapor || null,
      })),
    });
    if (res.data?.success) {
      showSuccess('Berhasil Disimpan', res.data.message);
      await loadAksi();
    }
  } catch (err: any) {
    showError('Gagal Menyimpan', err);
  } finally {
    saving.value = false;
  }
};

const handleExport = async () => {
  if (!selectedClassId.value) return;
  exporting.value = true;
  try {
    const res = await api.get('/aksi-assessments/export', {
      params: {
        class_id: selectedClassId.value,
        academic_year_id: selectedAcademicYearId.value || undefined,
        semester: selectedSemester.value,
      },
      responseType: 'blob',
    });
    const url = window.URL.createObjectURL(new Blob([res.data]));
    const link = document.createElement('a');
    link.href = url;
    const clsName = (currentClass.value?.nama || 'Kelas').replace(/\s+/g, '_');
    link.setAttribute('download', `Rapor_AKSI_${clsName}_${selectedSemester.value}.xlsx`);
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.URL.revokeObjectURL(url);
  } catch (err: any) {
    showError('Gagal Export Excel', err);
  } finally {
    exporting.value = false;
  }
};

const triggerImport = () => {
  importInputRef.value?.click();
};

const handleImportFile = async (event: Event) => {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  if (!file || !selectedClassId.value) return;

  importing.value = true;
  try {
    const fd = new FormData();
    fd.append('class_id', String(selectedClassId.value));
    if (selectedAcademicYearId.value) fd.append('academic_year_id', String(selectedAcademicYearId.value));
    fd.append('semester', selectedSemester.value);
    fd.append('file', file);

    const res = await api.post('/aksi-assessments/import', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    if (res.data?.success) {
      showSuccess('Import Berhasil', res.data.message);
      await loadAksi();
    }
  } catch (err: any) {
    showError('Gagal Import Excel', err);
  } finally {
    importing.value = false;
    input.value = '';
  }
};

const openEditModal = (st: AksiStudentRow) => {
  editingStudent.value = st;
};

const saveSingleFromModal = async () => {
  if (editingStudent.value) {
    recalculateStudent(editingStudent.value);
  }
  editingStudent.value = null;
  await saveAll();
};

const openPrint = async (st: AksiStudentRow) => {
  printStudent.value = st;
  await nextTick();
  const img = new Image();
  img.src = kopResmiImg;
  try {
    await img.decode();
  } catch {
    // ignore decode error and proceed to print
  }
  setTimeout(() => {
    window.print();
  }, 200);
};

watch(globalTanggalRapor, (newDate) => {
  students.value.forEach((st) => {
    st.tanggal_rapor = newDate;
  });
});

watch([selectedClassId, selectedAcademicYearId, selectedSemester], () => {
  loadAksi();
});

onMounted(() => {
  const preload = new Image();
  preload.src = kopResmiImg;
  fetchMasterData();
});
</script>

<template>
  <div class="space-y-6">
    <AksiRanking
      v-if="showRankingPage"
      :students="students"
      :template="template"
      :class-name="currentClass?.nama || '-'"
      :academic-year-name="selectedAcademicYearName"
      :semester="selectedSemester"
      @back="showRankingPage = false"
    />

    <template v-else>
    <!-- HEADER -->
    <div class="print:hidden bg-white rounded-3xl p-5 sm:p-6 border border-slate-200/80 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
      <div>
        <div class="flex items-center gap-2">
          <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-black uppercase tracking-wider">AKSI</span>
          <h1 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">Rapor AKSI (Assessment Kompetensi Siswa)</h1>
        </div>
        <p class="text-xs sm:text-sm text-slate-500 mt-1">
          Penilaian kompetensi keislaman (Iqro/Al-Qur'an, Surat, Wudlu, & Sholat) beserta import/export Excel per kelas.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <input
          ref="importInputRef"
          type="file"
          accept=".xlsx,.xls"
          class="hidden"
          @change="handleImportFile"
        />
        <button
          type="button"
          @click="showRankingPage = true"
          :disabled="loading || students.length === 0"
          class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold transition-colors shadow-sm cursor-pointer disabled:opacity-50"
        >
          🏆 Peringkat
        </button>
        <button
          type="button"
          @click="handleExport"
          :disabled="exporting || loading || !selectedClassId"
          class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
        >
          {{ exporting ? 'Mengunduh...' : 'Export Excel / Template' }}
        </button>
        <button
          v-if="!isReadOnlyOrLocked"
          type="button"
          @click="triggerImport"
          :disabled="importing || loading || !selectedClassId"
          class="px-3.5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
        >
          {{ importing ? 'Mengimpor...' : 'Import Excel Kelas' }}
        </button>
        <button
          v-if="!isReadOnlyOrLocked"
          type="button"
          @click="saveAll"
          :disabled="saving || loading || students.length === 0"
          class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors shadow-sm cursor-pointer disabled:opacity-50"
        >
          {{ saving ? 'Menyimpan...' : 'Simpan Semua' }}
        </button>
      </div>
    </div>

    <!-- FILTER BAR -->
    <div class="print:hidden bg-white rounded-2xl p-4 border border-slate-200/80 shadow-2xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
      <div>
        <label class="block font-bold text-slate-600 mb-1">Kelas</label>
        <select v-model="selectedClassId" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold text-slate-800 bg-slate-50/70 focus:outline-none focus:ring-2 focus:ring-emerald-500">
          <option v-for="cl in classes" :key="cl.id" :value="cl.id">{{ cl.nama_kelas || cl.nama }}</option>
        </select>
      </div>
      <div>
        <label class="block font-bold text-slate-600 mb-1">Tahun Ajaran</label>
        <select v-model="selectedAcademicYearId" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold text-slate-800 bg-slate-50/70 focus:outline-none focus:ring-2 focus:ring-emerald-500">
          <option v-for="ay in academicYears" :key="ay.id" :value="ay.id">{{ ay.nama }} {{ ay.status === 'aktif' ? '(Aktif)' : '' }}</option>
        </select>
      </div>
      <div>
        <label class="block font-bold text-slate-600 mb-1">Semester</label>
        <select v-model="selectedSemester" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold text-slate-800 bg-slate-50/70 focus:outline-none focus:ring-2 focus:ring-emerald-500">
          <option value="Gasal">Semester 1 (Ganjil)</option>
          <option value="Genap">Semester 2 (Genap)</option>
        </select>
      </div>
      <div>
        <label class="block font-bold text-slate-600 mb-1">Tanggal Rapor (Otomatis Semua Siswa)</label>
        <input
          v-model="globalTanggalRapor"
          :disabled="isReadOnlyOrLocked"
          placeholder="Contoh: Purwokerto, 20 Desember 2026"
          class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold text-slate-800 bg-slate-50/70 focus:outline-none focus:ring-2 focus:ring-emerald-500"
        />
      </div>
    </div>

    <!-- KRITERIA PENILAIAN BADGE -->
    <div class="print:hidden bg-emerald-50/70 border border-emerald-200 rounded-2xl px-4 py-2.5 text-[11px] text-emerald-900 flex flex-wrap items-center gap-x-4 gap-y-1">
      <span class="font-black uppercase">Kriteria Nilai AKSI:</span>
      <span><strong>4.0</strong> = A (Mumtaz)</span>
      <span><strong>3.7</strong> = A- (Mumtaz)</span>
      <span><strong>3.5</strong> = B+ (Jayyid Jiddan)</span>
      <span><strong>3.0</strong> = B (Jayyid)</span>
      <span><strong>2.0</strong> = C (Maqbul)</span>
    </div>

    <!-- TABLE -->
    <div class="print:hidden bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
      <div v-if="loading" class="py-16 text-center text-slate-500 text-xs font-bold">
        Memuat data Rapor AKSI...
      </div>
      <div v-else-if="students.length === 0" class="py-16 text-center text-slate-400 text-xs">
        Tidak ada siswa aktif di kelas ini.
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
          <thead>
            <tr class="bg-slate-100 border-b border-slate-200 text-slate-700 font-bold">
              <th class="py-3 px-3 w-10 text-center">No</th>
              <th class="py-3 px-3">Nama Siswa</th>
              <th class="py-3 px-3 text-center">Kompetensi Terisi</th>
              <th class="py-3 px-3 text-center">Jumlah</th>
              <th class="py-3 px-3 text-center">Indeks Prestasi</th>
              <th class="py-3 px-3 text-center">Predikat</th>
              <th class="py-3 px-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200">
            <tr v-for="(st, idx) in students" :key="st.student_id" class="hover:bg-slate-50/70">
              <td class="py-2.5 px-3 text-center font-bold text-slate-500">{{ idx + 1 }}</td>
              <td class="py-2.5 px-3">
                <div class="font-extrabold text-slate-900">{{ st.nama_lengkap }}</div>
                <div class="text-[10px] text-slate-400 font-mono">{{ st.nisn || st.nis || '-' }}</div>
              </td>
              <td class="py-2.5 px-3 text-center font-semibold text-slate-600">
                {{ Object.values(st.scores).filter((v) => v?.angka !== null).length }} / {{ allItems.length }}
              </td>
              <td class="py-2.5 px-3 text-center font-mono font-bold text-slate-800">
                {{ st.jumlah !== null ? st.jumlah : '-' }}
              </td>
              <td class="py-2.5 px-3 text-center font-mono font-black text-emerald-700">
                {{ st.indeks_prestasi !== null ? st.indeks_prestasi : '-' }}
              </td>
              <td class="py-2.5 px-3 text-center">
                <span
                  v-if="st.predikat"
                  class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800"
                >
                  {{ st.predikat }}
                </span>
                <span v-else class="text-slate-300">-</span>
              </td>
              <td class="py-2.5 px-3 text-right space-x-1.5">
                <button
                  type="button"
                  @click="openEditModal(st)"
                  class="px-3 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold transition-colors cursor-pointer"
                >
                  {{ isReadOnlyOrLocked ? 'Lihat Nilai' : 'Input Nilai' }}
                </button>
                <button
                  type="button"
                  @click="openPrint(st)"
                  class="px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-bold transition-colors cursor-pointer"
                >
                  Cetak
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- MODAL INPUT NILAI PER SISWA -->
    <div v-if="editingStudent" class="print:hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
      <div class="bg-white rounded-3xl max-w-3xl w-full max-h-[90vh] flex flex-col overflow-hidden shadow-2xl">
        <div class="px-6 py-4 bg-emerald-900 text-white flex items-center justify-between">
          <div>
            <h3 class="font-black text-base">{{ editingStudent.nama_lengkap }}</h3>
            <p class="text-xs text-emerald-200">{{ currentClass?.nama || 'Kelas' }} • Semester {{ selectedSemester === 'Gasal' ? 'Ganjil' : 'Genap' }}</p>
          </div>
          <button type="button" @click="editingStudent = null" class="text-white/80 hover:text-white text-xl font-bold cursor-pointer">&times;</button>
        </div>

        <div class="p-6 overflow-y-auto space-y-4 text-xs">
          <div>
            <label class="block font-bold text-slate-600 mb-1">Nomor Surat</label>
            <input v-model="editingStudent.no_surat" :disabled="auth.isReadOnly" placeholder="Contoh: 001/BIM/XII/2026" class="w-full border border-slate-200 rounded-xl px-3 py-2" />
          </div>

          <div v-for="cat in template" :key="cat.no" class="border border-slate-200 rounded-2xl overflow-hidden">
            <div class="bg-slate-100 px-4 py-2 font-black text-slate-800">{{ cat.no }}. {{ cat.kategori }}</div>
            <div class="divide-y divide-slate-100">
              <div v-for="item in cat.items" :key="item.key" class="px-4 py-2.5 flex items-center justify-between gap-3">
                <span class="font-semibold text-slate-700">{{ item.label }}</span>
                <div class="flex items-center gap-2">
                  <select
                    v-model.number="editingStudent.scores[item.key].angka"
                    @change="recalculateStudent(editingStudent)"
                    :disabled="isReadOnlyOrLocked"
                    class="border border-slate-200 rounded-lg px-2 py-1 font-bold text-slate-800 bg-white"
                  >
                    <option :value="null">-</option>
                    <option :value="4.0">4.0 (A)</option>
                    <option :value="3.7">3.7 (A-)</option>
                    <option :value="3.5">3.5 (B+)</option>
                    <option :value="3.0">3.0 (B)</option>
                    <option :value="2.0">2.0 (C)</option>
                  </select>
                  <span class="w-10 text-center font-black text-emerald-700">
                    {{ editingStudent.scores[item.key]?.huruf || '-' }}
                  </span>
                </div>
              </div>
            </div>
          </div>

          <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
            <div>
              <span class="text-slate-500">Jumlah:</span>
              <strong class="ml-1 text-slate-900">{{ editingStudent.jumlah ?? '-' }}</strong>
            </div>
            <div>
              <span class="text-slate-500">Indeks Prestasi:</span>
              <strong class="ml-1 text-emerald-800">{{ editingStudent.indeks_prestasi ?? '-' }}</strong>
            </div>
            <div>
              <span class="text-slate-500">Predikat:</span>
              <strong class="ml-1 text-emerald-900">{{ editingStudent.predikat ?? '-' }}</strong>
            </div>
          </div>

          <div>
            <label class="block font-bold text-slate-600 mb-1">Keterangan</label>
            <textarea v-model="editingStudent.keterangan" :disabled="auth.isReadOnly" rows="2" class="w-full border border-slate-200 rounded-xl p-2.5" placeholder="Catatan penguji..."></textarea>
          </div>
        </div>

        <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
          <button type="button" @click="editingStudent = null" class="px-4 py-2 rounded-xl bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer">Tutup</button>
          <button v-if="!auth.isReadOnly" type="button" @click="saveSingleFromModal" class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold cursor-pointer">Simpan</button>
        </div>
      </div>
    </div>

    <!-- PRINT VIEW (SESUAI FORMAT DOCX + KOP SURAT RESMI) -->
    <div v-if="printStudent" class="hidden print:block px-[14mm] py-[10mm] text-black text-[12pt] leading-tight" style="font-family: 'Times New Roman', Times, serif;">
      <!-- KOP SURAT RESMI LEMBAGA -->
      <div class="mb-2.5">
        <img :src="kopResmiImg" alt="Kop Surat Resmi SDI Bina Insan Mandiri Purwokerto" class="w-full h-auto object-contain" />
      </div>

      <div class="text-center font-bold mb-2.5">
        <div class="text-[16pt] uppercase leading-tight">HASIL ASSESSMENT KOMPETENSI SISWA</div>
        <div class="text-[12pt] font-normal mt-0.5">NO : {{ printStudent.no_surat || '         /BIM/XII/2026' }}</div>
      </div>

      <div class="mb-2 text-[12pt] space-y-0.5">
        <div><strong>Nama</strong> : {{ printStudent.nama_lengkap }}</div>
        <div><strong>Kelas</strong> : {{ currentClass?.nama || '-' }}</div>
      </div>

      <table class="w-full border-collapse border border-black text-[12pt] mb-3">
        <thead>
          <tr>
            <th class="border border-black py-1 px-2 w-12" rowspan="2">No</th>
            <th class="border border-black py-1 px-2 text-left" rowspan="2">Materi Tes</th>
            <th class="border border-black py-0.5 px-2 text-center" colspan="2">Nilai</th>
          </tr>
          <tr>
            <th class="border border-black py-0.5 px-2 w-24 text-center">Angka</th>
            <th class="border border-black py-0.5 px-2 w-24 text-center">Huruf</th>
          </tr>
        </thead>
        <tbody>
          <template v-for="cat in template" :key="cat.no">
            <tr class="bg-gray-100 font-bold">
              <td class="border border-black py-0.5 px-2 text-center">{{ cat.no }}.</td>
              <td class="border border-black py-0.5 px-2" colspan="3">{{ cat.kategori }}</td>
            </tr>
            <tr v-for="(item, itemIdx) in cat.items" :key="item.key">
              <td class="border border-black py-0.5 px-2"></td>
              <td class="border border-black py-0.5 px-2 pl-4">{{ String.fromCharCode(97 + itemIdx) }}. {{ item.label }}</td>
              <td class="border border-black py-0.5 px-2 text-center">{{ printStudent.scores[item.key]?.angka ?? '-' }}</td>
              <td class="border border-black py-0.5 px-2 text-center">{{ printStudent.scores[item.key]?.huruf ?? '-' }}</td>
            </tr>
          </template>
          <tr class="font-bold">
            <td class="border border-black py-1 px-2" colspan="2">Jumlah</td>
            <td class="border border-black py-1 px-2 text-center">{{ printStudent.jumlah ?? '-' }}</td>
            <td class="border border-black py-1 px-2 text-center"></td>
          </tr>
        </tbody>
      </table>

      <div class="text-[12pt] space-y-0.5 mb-4">
        <div><strong>Keterangan:</strong> {{ printStudent.keterangan || '-' }}</div>
        <div class="flex items-center gap-1.5">
          <span><strong>Indeks prestasi</strong> =</span>
          <span class="inline-flex flex-col items-center leading-none align-middle text-[11pt]">
            <span class="px-1 border-b border-black pb-0.5">{{ printStudent.jumlah ?? 0 }}</span>
            <span class="px-1 pt-0.5">{{ allItems.length }}</span>
          </span>
          <span>= <strong>{{ printStudent.indeks_prestasi ?? '-' }}</strong></span>
        </div>
        <div><strong>Predikat</strong> = <strong>{{ printStudent.predikat ?? '-' }}</strong></div>
      </div>

      <div class="flex justify-end text-[12pt] mt-4">
        <div class="text-center min-w-[240px]">
          <div>{{ printStudent.tanggal_rapor || globalTanggalRapor || 'Purwokerto, Desember 2026' }}</div>
          <div class="font-medium mt-0.5">Kepala Sekolah</div>
          <div class="mt-12 font-bold underline">{{ kepalaSekolahNama }}</div>
          <div v-if="kepalaSekolahNip" class="text-[11pt]">NIY/NIP. {{ kepalaSekolahNip }}</div>
        </div>
      </div>
    </div>
    </template>
  </div>
</template>

<style>
@media print {
  @page {
    size: A4 portrait;
    margin: 0;
  }
}
</style>
