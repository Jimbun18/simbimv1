<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount, watch, nextTick } from 'vue';
import api from '../services/api';
import { useAuthStore } from '../stores/auth';
import { showSuccess, showError } from '../services/swal';
import logoAlQudsyImg from '../assets/logo-alqudsy.jpg';
import DiniyahRanking from '../components/report-card/DiniyahRanking.vue';

const auth = useAuthStore();

interface DiniyahSubject {
  key: string;
  label: string;
  arabic: string;
}

interface DiniyahStudentRow {
  student_id: number;
  nis: string;
  nisn: string;
  nama_lengkap: string;
  assessment_id?: number | null;
  scores: Record<string, { s1: number | null; s2: number | null }>;
  attendance: {
    sakit: { s1: number | null; s2: number | null };
    izin: { s1: number | null; s2: number | null };
    alpa: { s1: number | null; s2: number | null };
  };
  personality: {
    kelakuan: { s1: string; s2: string };
    kebersihan: { s1: string; s2: string };
    kerajinan: { s1: string; s2: string };
  };
  keputusan: string;
  keputusan_kelas: string;
  kepala_madrasah_nama: string;
  tanggal_rapor: string;
}

const classes = ref<any[]>([]);
const academicYears = ref<any[]>([]);
const semesters = ref<any[]>([]);
const selectedClassId = ref<number | string>('');
const selectedAcademicYearId = ref<number | string>('');

const isS1Locked = computed(() => {
  const sem = semesters.value.find(
    (s: any) =>
      String(s.academic_year_id) === String(selectedAcademicYearId.value) &&
      String(s.semester).toLowerCase() === 'gasal'
  );
  return Boolean(sem?.is_locked) || sem?.status === 'terkunci';
});

const isS2Locked = computed(() => {
  const sem = semesters.value.find(
    (s: any) =>
      String(s.academic_year_id) === String(selectedAcademicYearId.value) &&
      String(s.semester).toLowerCase() === 'genap'
  );
  return Boolean(sem?.is_locked) || sem?.status === 'terkunci';
});

const isBothSemestersLocked = computed(() => isS1Locked.value && isS2Locked.value);
const isReadOnlyOrLocked = computed(() => auth.isReadOnly || isBothSemestersLocked.value);
const subjects = ref<DiniyahSubject[]>([]);
const students = ref<DiniyahStudentRow[]>([]);
const currentClass = ref<any>(null);
const currentAcademicYearName = ref('');
const madrasahNama = ref('Madrasah Diniyah Al-Qudsy');

const globalTanggalRapor = ref('Purwokerto, 20 Juni 2026');
const globalKepalaMadrasah = ref('');

const loading = ref(false);
const saving = ref(false);
const autoSaveStatus = ref<'idle' | 'saving' | 'saved' | 'error'>('idle');
const isHydrating = ref(false);
let autoSaveTimer: ReturnType<typeof setTimeout> | null = null;
const exporting = ref(false);
const importing = ref(false);
const activeInputSemester = ref<'s1' | 's2'>('s1');
const importInputRef = ref<HTMLInputElement | null>(null);
const editingStudent = ref<DiniyahStudentRow | null>(null);
const printStudents = ref<DiniyahStudentRow[]>([]);
const showRankingPage = ref(false);

const terbilangSatuan = (n: number): string => {
  const kata = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
  if (n === 0) return 'Nol';
  if (n < 12) return kata[n];
  if (n < 20) return `${kata[n - 10]} Belas`;
  if (n < 100) {
    const puluh = Math.floor(n / 10);
    const sisa = n % 10;
    return `${kata[puluh]} Puluh${sisa > 0 ? ' ' + kata[sisa] : ''}`;
  }
  if (n === 100) return 'Seratus';
  return String(n);
};

const scoreToHuruf = (val: number | null | undefined): string => {
  if (val === null || val === undefined || isNaN(Number(val))) return '-';
  const rounded = Math.round(Number(val));
  if (rounded < 0 || rounded > 100) return String(rounded);
  return terbilangSatuan(rounded);
};

const scoreToPredikat = (val: number | null | undefined): string => {
  if (val === null || val === undefined || isNaN(Number(val))) return '-';
  const num = Number(val);
  if (num >= 90) return 'ممتاز';
  if (num >= 80) return 'جيد جداً';
  if (num >= 71) return 'جيد';
  return 'مقبول';
};

const getRowStats = (st: DiniyahStudentRow) => {
  const s1Vals: number[] = [];
  const s2Vals: number[] = [];
  for (const subj of subjects.value) {
    const sc = st.scores[subj.key];
    if (sc?.s1 !== null && sc?.s1 !== undefined && !isNaN(Number(sc.s1))) s1Vals.push(Number(sc.s1));
    if (sc?.s2 !== null && sc?.s2 !== undefined && !isNaN(Number(sc.s2))) s2Vals.push(Number(sc.s2));
  }
  const sum1 = s1Vals.length ? Math.round(s1Vals.reduce((a, b) => a + b, 0) * 10) / 10 : null;
  const avg1 = s1Vals.length ? Math.round((sum1! / s1Vals.length) * 10) / 10 : null;
  const sum2 = s2Vals.length ? Math.round(s2Vals.reduce((a, b) => a + b, 0) * 10) / 10 : null;
  const avg2 = s2Vals.length ? Math.round((sum2! / s2Vals.length) * 10) / 10 : null;
  const both = [...s1Vals, ...s2Vals];
  const avgAll = both.length ? Math.round((both.reduce((a, b) => a + b, 0) / both.length) * 10) / 10 : null;
  return { sum1, avg1, sum2, avg2, avgAll };
};

const subjectAvg = (st: DiniyahStudentRow, key: string): string => {
  const sc = st.scores[key];
  const vals: number[] = [];
  if (sc?.s1 !== null && sc?.s1 !== undefined && !isNaN(Number(sc.s1))) vals.push(Number(sc.s1));
  if (sc?.s2 !== null && sc?.s2 !== undefined && !isNaN(Number(sc.s2))) vals.push(Number(sc.s2));
  if (vals.length === 0) return '-';
  const avg = vals.reduce((a, b) => a + b, 0) / vals.length;
  return String(Math.round(avg * 10) / 10);
};

const defaultNextClass = computed(() => {
  const t = Number(currentClass.value?.tingkat || 4);
  if (t >= 6) return 'Lulus / Tamat';
  return `Kelas ${t + 1}`;
});

const fetchMasterData = async () => {
  try {
    const [clsRes, ayRes, semRes] = await Promise.all([
      api.get('/classes?all=true'),
      api.get('/academic-years'),
      api.get('/semesters'),
    ]);
    let allClasses = (clsRes.data.data || []).filter((cl: any) => Number(cl.tingkat) >= 4);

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
    } else {
      const activeAy = academicYears.value.find((ay: any) => ay.status === 'aktif');
      if (activeAy) {
        selectedAcademicYearId.value = activeAy.id;
      } else if (academicYears.value.length > 0) {
        selectedAcademicYearId.value = academicYears.value[0].id;
      }
    }

    await loadDiniyah();
  } catch (err: any) {
    showError('Gagal Memuat Master Data', err);
  }
};

const loadDiniyah = async () => {
  if (!selectedClassId.value) return;
  loading.value = true;
  try {
    const res = await api.get('/diniyah-assessments', {
      params: {
        class_id: selectedClassId.value,
        academic_year_id: selectedAcademicYearId.value || undefined,
      },
    });
    if (res.data?.success) {
      isHydrating.value = true;
      const d = res.data.data;
      currentClass.value = d.class;
      currentAcademicYearName.value = d.academic_year?.nama || '';
      madrasahNama.value = d.madrasah_nama || madrasahNama.value;
      subjects.value = d.subjects || [];

      students.value = (d.students || []).map((st: any) => {
        const scores: Record<string, { s1: number | null; s2: number | null }> = {};
        for (const subj of subjects.value) {
          const existing = st.scores?.[subj.key] || {};
          scores[subj.key] = {
            s1: existing.s1 !== undefined && existing.s1 !== null && existing.s1 !== '' ? Number(existing.s1) : null,
            s2: existing.s2 !== undefined && existing.s2 !== null && existing.s2 !== '' ? Number(existing.s2) : null,
          };
        }
        return {
          student_id: st.student_id,
          nis: st.nis,
          nisn: st.nisn,
          nama_lengkap: st.nama_lengkap,
          assessment_id: st.assessment_id,
          scores,
          attendance: {
            sakit: { s1: st.attendance?.sakit?.s1 ?? null, s2: st.attendance?.sakit?.s2 ?? null },
            izin: { s1: st.attendance?.izin?.s1 ?? null, s2: st.attendance?.izin?.s2 ?? null },
            alpa: { s1: st.attendance?.alpa?.s1 ?? null, s2: st.attendance?.alpa?.s2 ?? null },
          },
          personality: {
            kelakuan: { s1: st.personality?.kelakuan?.s1 || 'Baik', s2: st.personality?.kelakuan?.s2 || '' },
            kebersihan: { s1: st.personality?.kebersihan?.s1 || 'Baik', s2: st.personality?.kebersihan?.s2 || '' },
            kerajinan: { s1: st.personality?.kerajinan?.s1 || 'Baik', s2: st.personality?.kerajinan?.s2 || '' },
          },
          keputusan: st.keputusan || '',
          keputusan_kelas: st.keputusan_kelas || '',
          kepala_madrasah_nama: st.kepala_madrasah_nama || '',
          tanggal_rapor: st.tanggal_rapor || '',
        };
      });

      const firstDate = students.value.find((s) => s.tanggal_rapor?.trim())?.tanggal_rapor;
      if (firstDate) globalTanggalRapor.value = firstDate;
      const firstKep = students.value.find((s) => s.kepala_madrasah_nama?.trim())?.kepala_madrasah_nama;
      if (firstKep) globalKepalaMadrasah.value = firstKep;
      autoSaveStatus.value = 'idle';
      await nextTick();
      isHydrating.value = false;
    }
  } catch (err: any) {
    isHydrating.value = false;
    showError('Gagal Memuat Rapor Diniyah', err);
  } finally {
    loading.value = false;
  }
};

const saveAll = async (silent = false) => {
  if (!selectedClassId.value || isReadOnlyOrLocked.value || students.value.length === 0) return;
  if (autoSaveTimer) {
    clearTimeout(autoSaveTimer);
    autoSaveTimer = null;
  }
  if (silent) {
    autoSaveStatus.value = 'saving';
  } else {
    saving.value = true;
  }
  try {
    const res = await api.post('/diniyah-assessments/batch', {
      class_id: selectedClassId.value,
      academic_year_id: selectedAcademicYearId.value || undefined,
      records: students.value.map((st) => ({
        student_id: st.student_id,
        scores: st.scores,
        attendance: st.attendance,
        personality: st.personality,
        keputusan: st.keputusan || null,
        keputusan_kelas: st.keputusan ? (st.keputusan_kelas || (st.keputusan === 'naik' ? defaultNextClass.value : null)) : (st.keputusan_kelas || null),
        kepala_madrasah_nama: globalKepalaMadrasah.value.trim() || null,
        tanggal_rapor: globalTanggalRapor.value.trim() || null,
      })),
    });
    if (res.data?.success) {
      autoSaveStatus.value = 'saved';
      if (!silent) {
        showSuccess('Berhasil Disimpan', res.data.message);
        await loadDiniyah();
      }
    }
  } catch (err: any) {
    if (silent) {
      autoSaveStatus.value = 'error';
    } else {
      showError('Gagal Menyimpan Rapor Diniyah', err);
    }
  } finally {
    if (!silent) {
      saving.value = false;
    }
  }
};

watch(
  [students, globalTanggalRapor, globalKepalaMadrasah],
  () => {
    if (isHydrating.value || loading.value || saving.value || auth.isReadOnly || students.value.length === 0) {
      return;
    }
    if (autoSaveTimer) clearTimeout(autoSaveTimer);
    autoSaveTimer = setTimeout(() => {
      saveAll(true);
    }, 1200);
  },
  { deep: true }
);

onBeforeUnmount(() => {
  if (autoSaveTimer) clearTimeout(autoSaveTimer);
});

const saveFromModal = async () => {
  editingStudent.value = null;
  await saveAll();
};

const handleExport = async () => {
  if (!selectedClassId.value) return;
  exporting.value = true;
  try {
    const res = await api.get('/diniyah-assessments/export', {
      params: {
        class_id: selectedClassId.value,
        academic_year_id: selectedAcademicYearId.value || undefined,
      },
      responseType: 'blob',
    });
    const url = window.URL.createObjectURL(new Blob([res.data]));
    const link = document.createElement('a');
    const safeClass = (currentClass.value?.nama || 'Kelas').replace(/[^A-Za-z0-9_-]/g, '_');
    link.href = url;
    link.setAttribute('download', `Rapor_Diniyah_${safeClass}.xlsx`);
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

const handleImportFile = async (e: Event) => {
  const input = e.target as HTMLInputElement;
  const file = input.files?.[0];
  if (!file || !selectedClassId.value) return;
  importing.value = true;
  try {
    const formData = new FormData();
    formData.append('file', file);
    formData.append('class_id', String(selectedClassId.value));
    if (selectedAcademicYearId.value) {
      formData.append('academic_year_id', String(selectedAcademicYearId.value));
    }
    const res = await api.post('/diniyah-assessments/import', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    if (res.data?.success) {
      showSuccess('Import Berhasil', res.data.message);
      await loadDiniyah();
    }
  } catch (err: any) {
    showError('Gagal Import Excel', err);
  } finally {
    importing.value = false;
    input.value = '';
  }
};

const triggerPrint = async (list: DiniyahStudentRow[]) => {
  printStudents.value = list;
  await nextTick();
  const img = new Image();
  img.src = logoAlQudsyImg;
  try {
    await img.decode();
  } catch {
    // ignore decode error and proceed to print
  }
  setTimeout(() => {
    window.print();
  }, 150);
};

watch([selectedClassId, selectedAcademicYearId], () => {
  loadDiniyah();
});

onMounted(() => {
  const preload = new Image();
  preload.src = logoAlQudsyImg;
  fetchMasterData();
});
</script>

<template>
  <div class="space-y-4">
    <DiniyahRanking
      v-if="showRankingPage"
      :students="students"
      :subjects="subjects"
      :class-name="currentClass?.nama || '-'"
      :academic-year-name="currentAcademicYearName || '-'"
      @back="showRankingPage = false"
    />

    <template v-else>
    <!-- HEADER -->
    <div class="print:hidden bg-white rounded-2xl p-4 sm:p-5 border border-slate-200/80 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
      <div class="flex items-center gap-3">
        <div class="w-11 h-11 rounded-2xl bg-emerald-500/10 text-emerald-700 flex items-center justify-center text-2xl shrink-0">
          🕌
        </div>
        <div>
          <div class="flex items-center gap-2">
            <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-black uppercase">Diniyah Takmiliyah</span>
            <h1 class="text-lg font-black text-slate-900 tracking-tight">Rapor Diniyah (Kelas 4 – 6)</h1>
          </div>
          <p class="text-xs text-slate-500 mt-0.5">Laporan Hasil Belajar Santri Madrasah Diniyah Takmiliyah khusus kelas 4 ke atas.</p>
        </div>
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
          class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold transition shadow-sm cursor-pointer disabled:opacity-50"
        >
          🏆 Peringkat
        </button>
        <button
          type="button"
          @click="handleExport"
          :disabled="exporting || loading || !selectedClassId"
          class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition cursor-pointer disabled:opacity-50"
        >
          {{ exporting ? 'Mengunduh...' : '📥 Export Excel / Template' }}
        </button>
        <button
          v-if="!isReadOnlyOrLocked"
          type="button"
          @click="triggerImport"
          :disabled="importing || loading || !selectedClassId"
          class="px-3.5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold transition cursor-pointer disabled:opacity-50"
        >
          {{ importing ? 'Mengimpor...' : '📤 Import Excel Kelas' }}
        </button>
        <button
          type="button"
          @click="triggerPrint(students)"
          :disabled="loading || students.length === 0"
          class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition cursor-pointer disabled:opacity-50"
        >
          🖨️ Cetak Semua ({{ students.length }})
        </button>
        <span
          v-if="!auth.isReadOnly && autoSaveStatus !== 'idle'"
          class="text-[11px] font-semibold px-2.5 py-1 rounded-full"
          :class="{
            'bg-amber-50 text-amber-700 border border-amber-200': autoSaveStatus === 'saving',
            'bg-emerald-50 text-emerald-700 border border-emerald-200': autoSaveStatus === 'saved',
            'bg-rose-50 text-rose-700 border border-rose-200': autoSaveStatus === 'error',
          }"
        >
          {{ autoSaveStatus === 'saving' ? 'Menyimpan otomatis...' : autoSaveStatus === 'saved' ? 'Tersimpan otomatis ✓' : 'Gagal auto-save' }}
        </span>
        <button
          v-if="!isReadOnlyOrLocked"
          type="button"
          @click="saveAll(false)"
          :disabled="saving || loading || students.length === 0"
          class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition shadow-sm cursor-pointer disabled:opacity-50"
        >
          {{ saving ? 'Menyimpan...' : 'Simpan Semua' }}
        </button>
      </div>
    </div>

    <!-- JIKA TIDAK ADA KELAS 4-6 -->
    <div v-if="classes.length === 0 && !loading" class="print:hidden bg-amber-50 border border-amber-200 rounded-2xl p-6 text-center text-xs text-amber-900">
      <div class="font-black text-sm mb-1">Khusus Kelas 4 ke Atas</div>
      <p>Menu Rapor Diniyah hanya tersedia untuk kelas tingkat 4, 5, dan 6.</p>
    </div>

    <template v-else>
      <!-- FILTER BAR -->
      <div class="print:hidden bg-white rounded-2xl p-4 border border-slate-200/80 shadow-2xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <div>
          <label class="block font-bold text-slate-600 mb-1">Kelas (4–6)</label>
          <select v-model="selectedClassId" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold text-slate-800 bg-slate-50/70">
            <option v-for="cl in classes" :key="cl.id" :value="cl.id">{{ cl.nama_kelas || cl.nama }}</option>
          </select>
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Tahun Pelajaran</label>
          <select v-model="selectedAcademicYearId" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold text-slate-800 bg-slate-50/70">
            <option v-for="ay in academicYears" :key="ay.id" :value="ay.id">{{ ay.nama }} {{ ay.status === 'aktif' ? '(Aktif)' : '' }}</option>
          </select>
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Tanggal Rapor (Semua Santri)</label>
          <input v-model="globalTanggalRapor" :disabled="auth.isReadOnly" placeholder="Contoh: Purwokerto, 20 Juni 2026" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold text-slate-800 bg-slate-50/70" />
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Kepala Madrasah Diniyah</label>
          <input v-model="globalKepalaMadrasah" :disabled="auth.isReadOnly" placeholder="Nama Kepala Madrasah Diniyah" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold text-slate-800 bg-slate-50/70" />
        </div>
      </div>

      <!-- TABLE INLINE 6 MAPEL LANGSUNG -->
      <div class="print:hidden bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 text-xs">
          <div class="flex items-center gap-2">
            <span class="font-bold text-slate-700">Input Nilai Semester:</span>
            <div class="inline-flex bg-slate-200/70 p-0.5 rounded-xl">
              <button
                type="button"
                @click="activeInputSemester = 's1'"
                class="px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                :class="activeInputSemester === 's1' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
              >
                Semester I
              </button>
              <button
                type="button"
                @click="activeInputSemester = 's2'"
                class="px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                :class="activeInputSemester === 's2' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
              >
                Semester II
              </button>
            </div>
          </div>
          <span class="text-[11px] text-slate-500">Ketik nilai langsung di tabel lalu klik <strong>Simpan Semua</strong>. Klik <strong>Detail</strong> untuk absen, kepribadian, & keputusan kenaikan.</span>
        </div>

        <div v-if="loading" class="py-16 text-center text-slate-500 text-xs font-bold">Memuat data Rapor Diniyah...</div>
        <div v-else-if="students.length === 0" class="py-16 text-center text-slate-400 text-xs">Tidak ada santri aktif di kelas ini.</div>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200 text-slate-700 font-bold">
                <th class="py-3 px-2.5 w-10 text-center">No</th>
                <th class="py-3 px-3 min-w-[190px]">Nama Santri</th>
                <th v-for="subj in subjects" :key="`th-${subj.key}`" class="py-2.5 px-1.5 text-center min-w-[82px]">
                  <div class="leading-tight">{{ subj.label }}</div>
                  <div class="text-[10px] font-normal text-slate-400">{{ activeInputSemester === 's1' ? 'Sem I' : 'Sem II' }}</div>
                </th>
                <th class="py-3 px-2 text-center w-20">Rata-rata</th>
                <th class="py-3 px-2 text-center">Keputusan</th>
                <th class="py-3 px-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="(st, idx) in students" :key="st.student_id" class="hover:bg-slate-50/80">
                <td class="py-2 px-2.5 text-center text-slate-500 font-semibold">{{ idx + 1 }}</td>
                <td class="py-2 px-3">
                  <div class="font-bold text-slate-900">{{ st.nama_lengkap }}</div>
                  <div class="text-[11px] text-slate-400">NISN: {{ st.nisn || '-' }}</div>
                </td>
                <td v-for="subj in subjects" :key="`td-${st.student_id}-${subj.key}`" class="py-1.5 px-1.5 text-center">
                  <input
                    v-if="st.scores[subj.key]"
                    type="number"
                    min="0"
                    max="100"
                    placeholder="-"
                    v-model.number="st.scores[subj.key][activeInputSemester]"
                    :disabled="auth.isReadOnly"
                    class="w-16 border border-slate-200 rounded-lg px-1.5 py-1 text-center font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-500/30 disabled:bg-slate-100"
                  />
                </td>
                <td class="py-2 px-2 text-center font-black text-emerald-700">
                  {{ activeInputSemester === 's1' ? (getRowStats(st).avg1 ?? '-') : (getRowStats(st).avg2 ?? '-') }}
                </td>
                <td class="py-2 px-2 text-center">
                  <span
                    class="px-2 py-0.5 rounded-full text-[10px] font-bold whitespace-nowrap"
                    :class="st.keputusan === 'tinggal'
                      ? 'bg-rose-100 text-rose-800'
                      : st.keputusan === 'naik'
                        ? 'bg-emerald-100 text-emerald-800'
                        : 'bg-slate-100 text-slate-600'"
                  >
                    {{ st.keputusan === 'tinggal' ? 'Tinggal Kelas' : st.keputusan === 'naik' ? `Naik (${st.keputusan_kelas || defaultNextClass})` : 'Belum Ditentukan' }}
                  </span>
                </td>
                <td class="py-2 px-3 text-right whitespace-nowrap">
                  <div class="inline-flex items-center gap-1.5">
                    <button type="button" @click="editingStudent = st" class="px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold text-[11px] cursor-pointer">
                      {{ auth.isReadOnly ? 'Lihat' : 'Detail' }}
                    </button>
                    <button type="button" @click="triggerPrint([st])" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px] cursor-pointer">
                      Cetak
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
    </template>

    <!-- MODAL INPUT NILAI -->
    <div v-if="editingStudent" class="print:hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4 backdrop-blur-xs" @click="editingStudent = null">
      <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden shadow-2xl" @click.stop>
        <div class="px-6 py-4 bg-emerald-900 text-white flex items-center justify-between">
          <div>
            <h3 class="font-black text-base">{{ editingStudent.nama_lengkap }}</h3>
            <p class="text-xs text-emerald-200">{{ currentClass?.nama }} • Tahun Pelajaran {{ currentAcademicYearName }}</p>
          </div>
          <button type="button" @click="editingStudent = null" class="text-white/80 hover:text-white text-xl font-bold cursor-pointer">&times;</button>
        </div>

        <div class="p-6 overflow-y-auto space-y-5 text-xs">
          <!-- Nilai 6 Mapel -->
          <div>
            <h4 class="font-black text-slate-800 mb-2">Nilai Mata Pelajaran Diniyah</h4>
            <table class="w-full border-collapse border border-slate-200 rounded-xl overflow-hidden">
              <thead class="bg-slate-100 text-slate-700">
                <tr>
                  <th class="py-2 px-3 text-left">Mata Pelajaran</th>
                  <th class="py-2 px-2 text-center w-24">Sem I</th>
                  <th class="py-2 px-2 text-center w-24">Sem II</th>
                  <th class="py-2 px-2 text-center w-20">Rata-Rata</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="(subj, i) in subjects" :key="subj.key">
                  <td class="py-2 px-3 font-semibold text-slate-800">{{ i + 1 }}. {{ subj.label }} <span class="text-slate-400">({{ subj.arabic }})</span></td>
                  <td class="py-1.5 px-2">
                    <input type="number" min="0" max="100" v-model.number="editingStudent.scores[subj.key].s1" :disabled="auth.isReadOnly" class="w-full border border-slate-200 rounded-lg px-2 py-1 text-center font-bold" />
                  </td>
                  <td class="py-1.5 px-2">
                    <input type="number" min="0" max="100" v-model.number="editingStudent.scores[subj.key].s2" :disabled="auth.isReadOnly" class="w-full border border-slate-200 rounded-lg px-2 py-1 text-center font-bold" />
                  </td>
                  <td class="py-2 px-2 text-center font-black text-emerald-700">{{ subjectAvg(editingStudent, subj.key) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Ketidakhadiran & Kepribadian -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="border border-slate-200 rounded-2xl p-3 space-y-2">
              <h4 class="font-black text-slate-800">Ketidakhadiran (Hari)</h4>
              <div class="grid grid-cols-3 gap-2 items-center" v-for="(label, key) in { sakit: 'Sakit', izin: 'Izin', alpa: 'Tanpa Ket.' }" :key="key">
                <span class="font-semibold text-slate-700">{{ label }}</span>
                <input type="number" min="0" placeholder="Sem 1" v-model.number="(editingStudent.attendance as any)[key].s1" :disabled="auth.isReadOnly" class="border border-slate-200 rounded-lg px-2 py-1 text-center" />
                <input type="number" min="0" placeholder="Sem 2" v-model.number="(editingStudent.attendance as any)[key].s2" :disabled="auth.isReadOnly" class="border border-slate-200 rounded-lg px-2 py-1 text-center" />
              </div>
            </div>

            <div class="border border-slate-200 rounded-2xl p-3 space-y-2">
              <h4 class="font-black text-slate-800">Kepribadian</h4>
              <div class="grid grid-cols-3 gap-2 items-center" v-for="(label, key) in { kelakuan: 'Kelakuan', kebersihan: 'Kebersihan', kerajinan: 'Kerajinan' }" :key="key">
                <span class="font-semibold text-slate-700">{{ label }}</span>
                <input type="text" placeholder="Sem 1" v-model="(editingStudent.personality as any)[key].s1" :disabled="auth.isReadOnly" class="border border-slate-200 rounded-lg px-2 py-1 text-center" />
                <input type="text" placeholder="Sem 2" v-model="(editingStudent.personality as any)[key].s2" :disabled="auth.isReadOnly" class="border border-slate-200 rounded-lg px-2 py-1 text-center" />
              </div>
            </div>
          </div>

          <!-- Keputusan -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 border border-slate-200 rounded-2xl p-3">
            <div>
              <label class="block font-bold text-slate-600 mb-1">Keputusan Kenaikan</label>
              <select v-model="editingStudent.keputusan" :disabled="auth.isReadOnly" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold">
                <option value="">-- Kosong / Belum Ditentukan (Semester 1) --</option>
                <option value="naik">Naik Kelas / Lulus</option>
                <option value="tinggal">Tinggal di Kelas</option>
              </select>
            </div>
            <div>
              <label class="block font-bold text-slate-600 mb-1">Keterangan Kelas Tujuan</label>
              <input v-model="editingStudent.keputusan_kelas" :disabled="auth.isReadOnly" :placeholder="defaultNextClass" class="w-full border border-slate-200 rounded-xl px-3 py-2" />
            </div>
          </div>
        </div>

        <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
          <button type="button" @click="editingStudent = null" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 text-xs font-bold cursor-pointer">Tutup</button>
          <button v-if="!auth.isReadOnly" type="button" @click="saveFromModal" :disabled="saving" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50">
            {{ saving ? 'Menyimpan...' : 'Simpan' }}
          </button>
        </div>
      </div>
    </div>

    <!-- PRINT LAYOUT (1 HALAMAN A4 RAPI PER SANTRI, TANPA TERPOTONG) -->
    <div v-if="printStudents.length > 0" class="hidden print:block text-black" style="font-family: 'Times New Roman', Times, serif;">
      <div
        v-for="(st, pIdx) in printStudents"
        :key="`print-${st.student_id}`"
        class="relative min-h-[297mm] px-[14mm] py-[10mm]"
        :class="pIdx < printStudents.length - 1 ? 'break-after-page' : ''"
      >
        <!-- Watermark Logo Al Qudsy -->
        <div class="pointer-events-none select-none absolute inset-0 flex items-center justify-center pb-[36mm] z-0">
          <img
            :src="logoAlQudsyImg"
            alt=""
            class="w-[155mm] h-[155mm] object-contain opacity-[0.10] mix-blend-multiply"
          />
        </div>

        <div class="relative z-10">
        <div class="text-center mb-4">
          <div class="text-[15pt] font-bold text-emerald-900" dir="rtl">لَفُوْرَانْ هَسِيْلْ بَلَاجَرْ سَنْتْرِي</div>
          <div class="text-[13pt] font-bold tracking-wide text-emerald-900">LAPORAN HASIL BELAJAR SANTRI</div>
          <div class="text-[13pt] font-bold tracking-wide text-emerald-900">MADRASAH DINIYAH AL-QUDSY</div>
        </div>

        <table class="w-full border-collapse text-[10pt] mb-2">
          <tbody>
            <tr>
              <td class="w-44 py-[1px] align-top font-semibold whitespace-nowrap pr-2">Nama Santri / <span dir="rtl">نَامَا سَنْتْرِي</span></td>
              <td class="w-3 py-[1px] align-top text-center">:</td>
              <td class="py-[1px] align-top pr-8">{{ st.nama_lengkap }}</td>
              <td class="w-40 py-[1px] align-top font-semibold whitespace-nowrap pl-6 pr-2">Kelas / <span dir="rtl">كَلَاسْ</span></td>
              <td class="w-3 py-[1px] align-top text-center">:</td>
              <td class="w-24 py-[1px] align-top whitespace-nowrap">{{ (currentClass?.nama || '').replace(/^kelas\s+/i, '') }}</td>
            </tr>
            <tr>
              <td class="py-[1px] align-top font-semibold whitespace-nowrap pr-2">Nomor Induk / <span dir="rtl">نُوْمُوْرْ إِنْدُوْكْ</span></td>
              <td class="py-[1px] align-top text-center">:</td>
              <td class="py-[1px] align-top pr-8">{{ st.nisn || '-' }}</td>
              <td class="py-[1px] align-top font-semibold whitespace-nowrap pl-6 pr-2">Tahun Pelajaran / <span dir="rtl">تَاهُوْنْ فَلَاجَارَانْ</span></td>
              <td class="py-[1px] align-top text-center">:</td>
              <td class="py-[1px] align-top whitespace-nowrap">{{ currentAcademicYearName }}</td>
            </tr>
            <tr>
              <td class="py-[1px] align-top font-semibold whitespace-nowrap pr-2">Madrasah Diniyah Takmiliyah</td>
              <td class="py-[1px] align-top text-center">:</td>
              <td colspan="4" class="py-[1px] align-top leading-snug">{{ madrasahNama }}</td>
            </tr>
          </tbody>
        </table>

        <!-- Tabel Nilai Utuh -->
        <table class="w-full border-collapse border border-black text-[10pt] mb-2.5">
          <thead>
            <tr class="text-white text-center font-bold" style="background-color: #14532d; color: #ffffff;">
              <th class="border border-black py-1 px-2 w-14" rowspan="2">No (<span dir="rtl">رقم</span>)</th>
              <th class="border border-black py-1 px-2" rowspan="2">Mata Pelajaran (<span dir="rtl">مَتَا فَلَاجَارَانْ</span>)</th>
              <th class="border border-black py-1 px-2" colspan="2">Semester I</th>
              <th class="border border-black py-1 px-2" colspan="2">Semester II</th>
              <th class="border border-black py-1 px-2 w-20" rowspan="2">Rata-Rata</th>
            </tr>
            <tr class="text-white text-center font-bold text-[10pt]" style="background-color: #166534; color: #ffffff;">
              <th class="border border-black py-0.5 px-1.5 w-14">(Angka)</th>
              <th class="border border-black py-0.5 px-1.5">(Predikat)</th>
              <th class="border border-black py-0.5 px-1.5 w-14">(Angka)</th>
              <th class="border border-black py-0.5 px-1.5">(Predikat)</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(subj, i) in subjects" :key="subj.key">
              <td class="border border-black py-0.5 px-2 text-center">{{ i + 1 }}</td>
              <td class="border border-black py-0.5 px-2">
                {{ subj.label }} (<span dir="rtl">{{ subj.arabic }}</span>)
              </td>
              <td class="border border-black py-0.5 px-1.5 text-center">{{ st.scores[subj.key]?.s1 ?? '-' }}</td>
              <td class="border border-black py-0.5 px-1.5 text-center text-[10pt]" dir="rtl">{{ scoreToPredikat(st.scores[subj.key]?.s1) }}</td>
              <td class="border border-black py-0.5 px-1.5 text-center">{{ st.scores[subj.key]?.s2 ?? '-' }}</td>
              <td class="border border-black py-0.5 px-1.5 text-center text-[10pt]" dir="rtl">{{ scoreToPredikat(st.scores[subj.key]?.s2) }}</td>
              <td class="border border-black py-0.5 px-1.5 text-center font-bold">{{ subjectAvg(st, subj.key) }}</td>
            </tr>
            <tr class="font-bold" style="background-color: #dcfce7;">
              <td class="border border-black py-1 px-2" colspan="2">JUMLAH / TOTAL (<span dir="rtl">جملة</span>)</td>
              <td class="border border-black py-1 px-1.5 text-center">{{ getRowStats(st).sum1 ?? '-' }}</td>
              <td class="border border-black py-1 px-1.5"></td>
              <td class="border border-black py-1 px-1.5 text-center">{{ getRowStats(st).sum2 ?? '-' }}</td>
              <td class="border border-black py-1 px-1.5"></td>
              <td class="border border-black py-1 px-1.5 text-center"></td>
            </tr>
            <tr class="font-bold" style="background-color: #dcfce7;">
              <td class="border border-black py-1 px-2" colspan="2">NILAI RATA-RATA (<span dir="rtl">نيلي راتا - راتا</span>)</td>
              <td class="border border-black py-1 px-1.5 text-center">{{ getRowStats(st).avg1 ?? '-' }}</td>
              <td class="border border-black py-1 px-1.5"></td>
              <td class="border border-black py-1 px-1.5 text-center">{{ getRowStats(st).avg2 ?? '-' }}</td>
              <td class="border border-black py-1 px-1.5"></td>
              <td class="border border-black py-1 px-1.5 text-center">{{ getRowStats(st).avgAll ?? '-' }}</td>
            </tr>
          </tbody>
        </table>

        <!-- Tabel Materi Pembelajaran (Sesuai raport diniah.docx) -->
        <table class="w-full border-collapse border border-black text-[10pt] mb-3">
          <thead>
            <tr class="text-white font-bold" style="background-color: #14532d; color: #ffffff;">
              <th class="border border-black py-1 px-2 text-left w-56">
                Mata Pelajaran / <span dir="rtl">مَتَا فَلَاجَارَانْ</span>
              </th>
              <th class="border border-black py-1 px-2 text-center">
                Materi Pembelajaran / <span dir="rtl">مَاتِيْرِيْ فَمْبَلَاجَارَانْ</span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td class="border border-black py-1 px-2 align-top font-semibold">Tajwid (<span dir="rtl">تجويد</span>)</td>
              <td class="border border-black py-1 px-2 text-right leading-snug" dir="rtl">
                موقديمة كتاب شفاء الجنان، باب أحكامي تنويني والنوني (ماچم-ماچمڽ)، ڤنجلسن حكم باچاءن اظهار، باب حكم باچاءن ادغام بڬنة، باب حكم باچاءن ادغام بلاڬنة، باب حكم باچاءن اقلاب، باب حكم باچاءن اخفاء.
              </td>
            </tr>
            <tr>
              <td class="border border-black py-1 px-2 align-top font-semibold">Fiqih dan Tauhid (<span dir="rtl">فقه وَتَوْحِيْدٌ</span>)</td>
              <td class="border border-black py-1 px-2 text-right leading-snug" dir="rtl">
                اڤا ايتو اسلام؟، براڤا روکون اسلام؟، اڤا مَعْنَى أَشْهَدُ أَنْ لَا إِلَهَ إِلَّا اللهُ؟، اڤا مَعْنَى أَشْهَدُ أَنَّ مُحَمَّدًا رَسُوْلُ اللهِ؟، اڤا مَعْنَى إِقَامُ الصَّلَاةِ؟، اڤا ساجا صلاة ليما وقتو؟، اڤا ياڠ واجب ديلاكوكن سبلوم صلاة؟، ادا براڤا فرضوڽ وضوء؟، باڬايمانا نية وضوء؟
              </td>
            </tr>
            <tr>
              <td class="border border-black py-1 px-2 align-top font-semibold">Bahasa Arab (<span dir="rtl">لغة العربية</span>)</td>
              <td class="border border-black py-1 px-2 text-right leading-snug" dir="rtl">
                درس الأول (أسماء للحفظ)، للقراءة، تقديم أسماء للحفظ، دوڠ في الجملة المفيدة في أسماء للحفظ، محادثة ڠن للقراءة، تمرين في درس الأول (ما هذا)، تمرين في درس الأول (هل ولا ڠم)، الدرس الأول (رأس السيرة)، درس الثاني، الدرس الأول (رأس السيرة)، أسماء للحفظ، الدرس الأول (رأس السيرة)، للقراءة، تقديم أسماء للحفظ، دوڠ في الجملة المفيدة في أسماء للحفظ.
              </td>
            </tr>
            <tr>
              <td class="border border-black py-1 px-2 align-top font-semibold">Nahwu (<span dir="rtl">نحو</span>)</td>
              <td class="border border-black py-1 px-2 text-right leading-snug" dir="rtl">
                جملة مفيدة، أقسام الكلمة، تقسيم الفعل بحسب الزمان (فعل ماضي، فعل مضارع، وفعل أمر)، فاعل، مفعول به (أوبجيك)، ڤربنديڠن انتارا فاعل دان مفعول به، مبتدأ دان خبر، جملة فعلية، جملة اسمية.
              </td>
            </tr>
            <tr>
              <td class="border border-black py-1 px-2 align-top font-semibold">Khot (<span dir="rtl">خط</span>)</td>
              <td class="border border-black py-1 px-2 text-right leading-snug" dir="rtl">
                منوليس: أَ، أَأَأَ، بَ، أَبَ، أَأَأَبَ، بب، ببب، لَبَ، بببا، با، د بد، ر تر، ن بن، بنر بين، ل لل، قـ ــقــ ــق، مــ ــمــ ــم، بم لمر، ك ا، كا، ص ض، ظ، ظر، عــ، ــعــ، خخخب، ْ، ُ، به ه، هـ، ــهــ، خ ع، لا ــلا، ٌ، ي، ّ.
              </td>
            </tr>
          </tbody>
        </table>

        <!-- Tanda Tangan 3 Kolom (Kiri: Kepala Madrasah, Tengah: Wali Kelas, Kanan: Orang Tua) -->
        <div class="grid grid-cols-3 gap-4 text-center text-[10pt] mt-4">
          <div>
            <div class="mt-4">Mengetahui,</div>
            <div>Kepala Madrasah Diniyah Takmiliyah</div>
            <div class="h-12"></div>
            <div>{{ globalKepalaMadrasah || '( ........................................ )' }}</div>
          </div>
          <div>
            <div>{{ globalTanggalRapor }}</div>
            <div>Wali Kelas</div>
            <div class="h-12"></div>
            <div>{{ currentClass?.wali_kelas_nama || '( ........................................ )' }}</div>
          </div>
          <div>
            <div class="mt-4">Mengetahui,</div>
            <div>Orang Tua / Wali</div>
            <div class="h-12"></div>
            <div>( ........................................ )</div>
          </div>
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
  * {
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
  }
}
</style>
