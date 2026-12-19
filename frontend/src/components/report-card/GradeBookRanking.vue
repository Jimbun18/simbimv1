<script setup lang="ts">
import { ref, computed } from 'vue';

const props = defineProps<{
  students: any[];
  subjects: any[];
  selectedSubjectName: string;
  className: string;
  academicYearName: string;
  semester: 'Gasal' | 'Genap';
}>();

const emit = defineEmits<{
  (e: 'back'): void;
}>();

const rankingMode = ref<'all' | 'subject'>('all');
const activeSubject = ref<string>(props.selectedSubjectName || props.subjects[0]?.nama || 'Matematika');
const searchQuery = ref<string>('');

const getPredikat = (score: number | null): string => {
  if (score === null || isNaN(score)) return '-';
  if (score >= 92) return 'A';
  if (score >= 83) return 'B';
  if (score >= 75) return 'C';
  return 'D';
};

const rankedList = computed(() => {
  const totalSubjects = props.subjects.length || 1;

  const computedRows = (props.students || []).map((st: any) => {
    const gradesMap = st.grades || {};

    if (rankingMode.value === 'subject') {
      const g = gradesMap[activeSubject.value] || {};
      const nr = g.nilai_akhir !== null && g.nilai_akhir !== undefined && g.nilai_akhir !== ''
        ? Number(g.nilai_akhir)
        : (g.rata_uh !== null && g.rata_uh !== undefined && g.rata_uh !== '' ? Number(g.rata_uh) : null);

      return {
        student_id: st.student_id,
        nis: st.nis || '-',
        nisn: st.nisn || '-',
        nama_lengkap: st.nama_lengkap || '-',
        mapel_terisi: nr !== null ? 1 : 0,
        total_mapel: 1,
        total_nilai: nr !== null ? Math.round(nr * 100) / 100 : null,
        rata_rata: nr !== null ? Math.round(nr * 100) / 100 : null,
        predikat: getPredikat(nr),
      };
    }

    let sum = 0;
    let count = 0;
    props.subjects.forEach((subj: any) => {
      const g = gradesMap[subj.nama];
      if (!g) return;
      const val = g.nilai_akhir !== null && g.nilai_akhir !== undefined && g.nilai_akhir !== ''
        ? Number(g.nilai_akhir)
        : null;
      if (val !== null && !isNaN(val)) {
        sum += val;
        count++;
      }
    });

    const avg = count > 0 ? Math.round((sum / count) * 100) / 100 : null;
    const total = count > 0 ? Math.round(sum * 100) / 100 : null;

    return {
      student_id: st.student_id,
      nis: st.nis || '-',
      nisn: st.nisn || '-',
      nama_lengkap: st.nama_lengkap || '-',
      mapel_terisi: count,
      total_mapel: totalSubjects,
      total_nilai: total,
      rata_rata: avg,
      predikat: getPredikat(avg),
    };
  });

  // Sort: siswa bernilai dulu -> rata-rata DESC -> total nilai DESC -> nama ASC
  computedRows.sort((a, b) => {
    if (a.rata_rata === null && b.rata_rata === null) return a.nama_lengkap.localeCompare(b.nama_lengkap);
    if (a.rata_rata === null) return 1;
    if (b.rata_rata === null) return -1;
    if (b.rata_rata !== a.rata_rata) return b.rata_rata - a.rata_rata;
    if ((b.total_nilai ?? 0) !== (a.total_nilai ?? 0)) return (b.total_nilai ?? 0) - (a.total_nilai ?? 0);
    return a.nama_lengkap.localeCompare(b.nama_lengkap);
  });

  // Standard competition ranking (1, 2, 2, 4)
  let currentRank = 0;
  let prevAvg: number | null = null;
  let prevTotal: number | null = null;

  return computedRows.map((row, idx) => {
    if (row.rata_rata === null) {
      return { ...row, rank: null as number | null };
    }
    if (prevAvg === null || row.rata_rata !== prevAvg || row.total_nilai !== prevTotal) {
      currentRank = idx + 1;
      prevAvg = row.rata_rata;
      prevTotal = row.total_nilai;
    }
    return { ...row, rank: currentRank };
  });
});

const topThree = computed(() =>
  rankedList.value.filter((r) => r.rank !== null).slice(0, 3)
);

const filteredRows = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return rankedList.value;
  return rankedList.value.filter(
    (r) =>
      r.nama_lengkap.toLowerCase().includes(q) ||
      String(r.nisn).toLowerCase().includes(q) ||
      String(r.nis).toLowerCase().includes(q)
  );
});

const handlePrint = () => {
  window.print();
};

const handleExportCsv = () => {
  const headers = ['Peringkat', 'NISN', 'Nama Siswa', 'Mapel Terisi', 'Total Nilai', 'Rata-Rata', 'Predikat'];
  const csvRows = [headers.join(',')];

  rankedList.value.forEach((r) => {
    const safeName = `"${String(r.nama_lengkap).replace(/"/g, '""')}"`;
    const safeNisn = `"${String(r.nisn || r.nis || '-')}"`;
    csvRows.push([
      r.rank ?? '-',
      safeNisn,
      safeName,
      `${r.mapel_terisi}/${r.total_mapel}`,
      r.total_nilai ?? '-',
      r.rata_rata ?? '-',
      r.predikat,
    ].join(','));
  });

  const blob = new Blob(['\uFEFF' + csvRows.join('\n')], { type: 'text/csv;charset=utf-8;' });
  const url = window.URL.createObjectURL(blob);
  const a = document.createElement('a');
  const safeClass = (props.className || 'Kelas').replace(/[^A-Za-z0-9_-]/g, '_');
  const modeLabel = rankingMode.value === 'all' ? 'Semua_Mapel' : activeSubject.value.replace(/[^A-Za-z0-9_-]/g, '_');
  a.href = url;
  a.download = `Peringkat_${safeClass}_${modeLabel}.csv`;
  document.body.appendChild(a);
  a.click();
  a.remove();
  window.URL.revokeObjectURL(url);
};
</script>

<template>
  <div class="space-y-5">
    <!-- HEADER NAVIGASI -->
    <div class="print:hidden bg-white rounded-3xl p-5 sm:p-6 border border-slate-200/80 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
      <div class="flex items-center gap-3.5">
        <button
          type="button"
          @click="emit('back')"
          class="px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition flex items-center gap-1.5 cursor-pointer shrink-0"
        >
          <span>&larr;</span>
          <span>Kembali ke Buku Nilai</span>
        </button>
        <div>
          <h2 class="text-lg sm:text-xl font-black text-slate-900 tracking-tight flex items-center gap-2">
            <span>🏆 Peringkat Siswa Per Kelas</span>
          </h2>
          <p class="text-xs text-slate-500 mt-0.5">
            {{ className }} &bull; Tahun Ajaran {{ academicYearName }} &bull; Semester {{ semester === 'Gasal' ? '1 (Ganjil)' : '2 (Genap)' }}
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          @click="handleExportCsv"
          :disabled="rankedList.length === 0"
          class="px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-bold transition cursor-pointer disabled:opacity-50"
        >
          📥 Export Excel / CSV
        </button>
        <button
          type="button"
          @click="handlePrint"
          :disabled="rankedList.length === 0"
          class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition shadow-xs cursor-pointer disabled:opacity-50"
        >
          🖨️ Cetak Peringkat
        </button>
      </div>
    </div>

    <!-- PRINT HEADER -->
    <div class="hidden print:block text-center mb-4">
      <h1 class="text-base font-bold uppercase">DAFTAR PERINGKAT SISWA PER KELAS</h1>
      <p class="text-xs">
        {{ className }} &bull; Tahun Ajaran {{ academicYearName }} &bull; Semester {{ semester === 'Gasal' ? 'Ganjil' : 'Genap' }}
        &bull; {{ rankingMode === 'all' ? 'Semua Mata Pelajaran (Nilai Rapor)' : `Mata Pelajaran: ${activeSubject}` }}
      </p>
    </div>

    <!-- FILTER MODE & CARI -->
    <div class="print:hidden bg-white rounded-2xl p-4 border border-slate-200/80 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
      <div class="flex flex-wrap items-center gap-2.5">
        <span class="font-bold text-slate-600">Dasar Peringkat:</span>
        <div class="inline-flex bg-slate-100 p-1 rounded-xl border border-slate-200">
          <button
            type="button"
            @click="rankingMode = 'all'"
            class="px-3 py-1.5 rounded-lg font-bold transition cursor-pointer"
            :class="rankingMode === 'all' ? 'bg-indigo-600 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
          >
            Semua Mata Pelajaran (NR)
          </button>
          <button
            type="button"
            @click="rankingMode = 'subject'"
            class="px-3 py-1.5 rounded-lg font-bold transition cursor-pointer"
            :class="rankingMode === 'subject' ? 'bg-indigo-600 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
          >
            Per Mata Pelajaran
          </button>
        </div>

        <select
          v-if="rankingMode === 'subject'"
          v-model="activeSubject"
          class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
        >
          <option v-for="s in subjects" :key="s.nama" :value="s.nama">{{ s.nama }}</option>
        </select>
      </div>

      <input
        v-model="searchQuery"
        type="text"
        placeholder="Cari nama / NISN siswa..."
        class="w-full md:w-64 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
      />
    </div>

    <!-- PODIUM TOP 3 -->
    <div v-if="topThree.length > 0" class="grid grid-cols-1 md:grid-cols-3 gap-4 print:hidden">
      <div
        v-for="(item, idx) in topThree"
        :key="`top-${item.student_id}`"
        class="rounded-3xl p-4 border shadow-2xs flex items-center justify-between gap-3"
        :class="idx === 0
          ? 'bg-gradient-to-br from-amber-50 to-yellow-50 border-amber-300'
          : idx === 1
            ? 'bg-gradient-to-br from-slate-50 to-slate-100 border-slate-300'
            : 'bg-gradient-to-br from-orange-50 to-amber-50/50 border-orange-200'"
      >
        <div class="flex items-center gap-3 min-w-0">
          <div class="w-11 h-11 rounded-2xl bg-white border border-slate-200 flex items-center justify-center text-xl shadow-2xs shrink-0">
            {{ idx === 0 ? '🥇' : idx === 1 ? '🥈' : '🥉' }}
          </div>
          <div class="min-w-0">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-500">
              Peringkat {{ item.rank }}
            </div>
            <div class="font-black text-sm text-slate-900 truncate">{{ item.nama_lengkap }}</div>
            <div class="text-[11px] text-slate-500">Total: {{ item.total_nilai ?? '-' }} ({{ item.mapel_terisi }}/{{ item.total_mapel }} mapel)</div>
          </div>
        </div>
        <div class="text-right shrink-0">
          <div class="text-lg font-black text-indigo-700 font-mono">{{ item.rata_rata ?? '-' }}</div>
          <span class="px-2 py-0.5 rounded-md text-[10px] font-black bg-white border border-slate-200 text-slate-800">
            Predikat {{ item.predikat }}
          </span>
        </div>
      </div>
    </div>

    <!-- TABEL PERINGKAT LENGKAP -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden print:rounded-none print:border-black">
      <div v-if="filteredRows.length === 0" class="py-16 text-center text-slate-400 text-xs">
        Tidak ada data siswa yang sesuai.
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
          <thead>
            <tr class="bg-slate-100 border-b border-slate-200 text-slate-700 font-bold print:bg-slate-200">
              <th class="py-3 px-3 w-20 text-center">Peringkat</th>
              <th class="py-3 px-3 w-32">NISN</th>
              <th class="py-3 px-3">Nama Siswa</th>
              <th class="py-3 px-3 text-center w-28">Mapel Terisi</th>
              <th class="py-3 px-3 text-center w-28">Total Nilai</th>
              <th class="py-3 px-3 text-center w-28">Rata-Rata</th>
              <th class="py-3 px-3 text-center w-24">Predikat</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="row in filteredRows"
              :key="`rank-${row.student_id}`"
              class="hover:bg-slate-50/80"
              :class="row.rank === 1 ? 'bg-amber-50/40' : ''"
            >
              <td class="py-2.5 px-3 text-center font-black">
                <span
                  v-if="row.rank !== null"
                  class="inline-flex items-center justify-center min-w-[28px] px-2 py-0.5 rounded-full text-xs"
                  :class="row.rank === 1
                    ? 'bg-amber-100 text-amber-900 border border-amber-300'
                    : row.rank === 2
                      ? 'bg-slate-200 text-slate-800'
                      : row.rank === 3
                        ? 'bg-orange-100 text-orange-800'
                        : 'text-slate-700'"
                >
                  {{ row.rank }}
                </span>
                <span v-else class="text-slate-300">-</span>
              </td>
              <td class="py-2.5 px-3 font-mono text-slate-600">{{ row.nisn }}</td>
              <td class="py-2.5 px-3 font-bold text-slate-900">{{ row.nama_lengkap }}</td>
              <td class="py-2.5 px-3 text-center text-slate-600 font-semibold">
                {{ row.mapel_terisi }} / {{ row.total_mapel }}
              </td>
              <td class="py-2.5 px-3 text-center font-mono font-bold text-slate-800">
                {{ row.total_nilai ?? '-' }}
              </td>
              <td class="py-2.5 px-3 text-center font-mono font-black text-indigo-700">
                {{ row.rata_rata ?? '-' }}
              </td>
              <td class="py-2.5 px-3 text-center">
                <span
                  v-if="row.predikat !== '-'"
                  class="text-[10px] font-black px-2 py-0.5 rounded-md uppercase"
                  :class="{
                    'bg-emerald-100 text-emerald-800 border border-emerald-200': row.predikat === 'A',
                    'bg-blue-100 text-blue-800 border border-blue-200': row.predikat === 'B',
                    'bg-amber-100 text-amber-800 border border-amber-200': row.predikat === 'C',
                    'bg-rose-100 text-rose-800 border border-rose-200': row.predikat === 'D',
                  }"
                >
                  {{ row.predikat }}
                </span>
                <span v-else class="text-slate-300">-</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
