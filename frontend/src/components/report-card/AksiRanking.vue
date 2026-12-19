<script setup lang="ts">
import { ref, computed } from 'vue';

interface AksiItem {
  key: string;
  label: string;
}

interface AksiCategory {
  no: string;
  kategori: string;
  items: AksiItem[];
}

const props = defineProps<{
  students: any[];
  template: AksiCategory[];
  className: string;
  academicYearName: string;
  semester: 'Gasal' | 'Genap';
}>();

const emit = defineEmits<{
  (e: 'back'): void;
}>();

const allItems = computed(() => (props.template || []).flatMap((c) => c.items));
const rankingMode = ref<'all' | 'item'>('all');
const activeItemKey = ref<string>(allItems.value[0]?.key || 'iqro_alquran');
const searchQuery = ref<string>('');

const scoreToLetter = (score: number | null | undefined): string => {
  if (score === null || score === undefined || isNaN(Number(score))) return '-';
  const n = Number(score);
  if (n >= 3.9) return 'A';
  if (n >= 3.65) return 'A-';
  if (n >= 3.3) return 'B+';
  if (n >= 2.8) return 'B';
  return 'C';
};

const ipToPredikat = (ip: number | null | undefined): string => {
  if (ip === null || ip === undefined || isNaN(Number(ip))) return '-';
  const n = Number(ip);
  if (n >= 3.65) return 'Mumtaz';
  if (n >= 3.3) return 'Jayyid Jiddan';
  if (n >= 2.8) return 'Jayyid';
  return 'Maqbul';
};

const activeItemLabel = computed(() => {
  return allItems.value.find((i) => i.key === activeItemKey.value)?.label || activeItemKey.value;
});

const rankedList = computed(() => {
  const totalItems = allItems.value.length || 1;

  const computedRows = (props.students || []).map((st: any) => {
    const scores = st.scores || {};

    if (rankingMode.value === 'item') {
      const entry = scores[activeItemKey.value];
      const val =
        entry?.angka !== null && entry?.angka !== undefined && entry?.angka !== '' && !isNaN(Number(entry.angka))
          ? Math.round(Number(entry.angka) * 100) / 100
          : null;

      return {
        student_id: st.student_id,
        nis: st.nis || '-',
        nisn: st.nisn || '-',
        nama_lengkap: st.nama_lengkap || '-',
        terisi: val !== null ? 1 : 0,
        total_item: 1,
        jumlah: val,
        utama: val,
        predikat: val !== null ? (entry?.huruf || scoreToLetter(val)) : '-',
      };
    }

    let sum = 0;
    let count = 0;
    allItems.value.forEach((item) => {
      const entry = scores[item.key];
      if (!entry) return;
      if (entry.angka !== null && entry.angka !== undefined && entry.angka !== '' && !isNaN(Number(entry.angka))) {
        sum += Number(entry.angka);
        count++;
      }
    });

    const total = count > 0 ? Math.round(sum * 100) / 100 : null;
    const ip = count > 0 ? Math.round((sum / count) * 1000) / 1000 : null;

    return {
      student_id: st.student_id,
      nis: st.nis || '-',
      nisn: st.nisn || '-',
      nama_lengkap: st.nama_lengkap || '-',
      terisi: count,
      total_item: totalItems,
      jumlah: total,
      utama: ip,
      predikat: ipToPredikat(ip),
    };
  });

  computedRows.sort((a, b) => {
    if (a.utama === null && b.utama === null) return a.nama_lengkap.localeCompare(b.nama_lengkap);
    if (a.utama === null) return 1;
    if (b.utama === null) return -1;
    if (b.utama !== a.utama) return b.utama - a.utama;
    if ((b.jumlah ?? 0) !== (a.jumlah ?? 0)) return (b.jumlah ?? 0) - (a.jumlah ?? 0);
    return a.nama_lengkap.localeCompare(b.nama_lengkap);
  });

  let currentRank = 0;
  let prevUtama: number | null = null;
  let prevJumlah: number | null = null;

  return computedRows.map((row, idx) => {
    if (row.utama === null) {
      return { ...row, rank: null as number | null };
    }
    if (prevUtama === null || row.utama !== prevUtama || row.jumlah !== prevJumlah) {
      currentRank = idx + 1;
      prevUtama = row.utama;
      prevJumlah = row.jumlah;
    }
    return { ...row, rank: currentRank };
  });
});

const topThree = computed(() => rankedList.value.filter((r) => r.rank !== null).slice(0, 3));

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
  const metricHeader = rankingMode.value === 'all' ? 'Indeks Prestasi (IP)' : `Nilai (${activeItemLabel.value})`;
  const headers = ['Peringkat', 'NISN', 'Nama Siswa', 'Kompetensi Terisi', 'Jumlah Skor', metricHeader, 'Predikat'];
  const csvRows = [headers.join(',')];

  rankedList.value.forEach((r) => {
    const safeName = `"${String(r.nama_lengkap).replace(/"/g, '""')}"`;
    const safeNisn = `"${String(r.nisn || r.nis || '-')}"`;
    csvRows.push([
      r.rank ?? '-',
      safeNisn,
      safeName,
      `${r.terisi}/${r.total_item}`,
      r.jumlah ?? '-',
      r.utama ?? '-',
      r.predikat,
    ].join(','));
  });

  const blob = new Blob(['\uFEFF' + csvRows.join('\n')], { type: 'text/csv;charset=utf-8;' });
  const url = window.URL.createObjectURL(blob);
  const a = document.createElement('a');
  const safeClass = (props.className || 'Kelas').replace(/[^A-Za-z0-9_-]/g, '_');
  const modeLabel = rankingMode.value === 'all' ? 'Indeks_Prestasi' : activeItemLabel.value.replace(/[^A-Za-z0-9_-]/g, '_');
  a.href = url;
  a.download = `Peringkat_AKSI_${safeClass}_${modeLabel}.csv`;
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
          <span>Kembali ke Rapor AKSI</span>
        </button>
        <div>
          <h2 class="text-lg sm:text-xl font-black text-slate-900 tracking-tight flex items-center gap-2">
            <span>🏆 Peringkat Rapor AKSI Per Kelas</span>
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
      <h1 class="text-base font-bold uppercase">DAFTAR PERINGKAT RAPOR AKSI PER KELAS</h1>
      <p class="text-xs">
        {{ className }} &bull; Tahun Ajaran {{ academicYearName }} &bull; Semester {{ semester === 'Gasal' ? 'Ganjil' : 'Genap' }}
        &bull; {{ rankingMode === 'all' ? 'Semua Kompetensi (Indeks Prestasi)' : `Kompetensi: ${activeItemLabel}` }}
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
            Semua Kompetensi (IP)
          </button>
          <button
            type="button"
            @click="rankingMode = 'item'"
            class="px-3 py-1.5 rounded-lg font-bold transition cursor-pointer"
            :class="rankingMode === 'item' ? 'bg-indigo-600 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
          >
            Per Kompetensi
          </button>
        </div>

        <select
          v-if="rankingMode === 'item'"
          v-model="activeItemKey"
          class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
        >
          <optgroup v-for="cat in template" :key="cat.no" :label="cat.kategori">
            <option v-for="item in cat.items" :key="item.key" :value="item.key">{{ item.label }}</option>
          </optgroup>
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
            <div class="text-[11px] text-slate-500">Jumlah: {{ item.jumlah ?? '-' }} ({{ item.terisi }}/{{ item.total_item }} aspek)</div>
          </div>
        </div>
        <div class="text-right shrink-0">
          <div class="text-lg font-black text-indigo-700 font-mono">{{ item.utama ?? '-' }}</div>
          <span class="px-2 py-0.5 rounded-md text-[10px] font-black bg-white border border-slate-200 text-slate-800">
            {{ item.predikat }}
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
              <th class="py-3 px-3 text-center w-28">Aspek Terisi</th>
              <th class="py-3 px-3 text-center w-28">Jumlah Skor</th>
              <th class="py-3 px-3 text-center w-32">{{ rankingMode === 'all' ? 'Indeks Prestasi' : 'Nilai' }}</th>
              <th class="py-3 px-3 text-center w-32">Predikat</th>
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
                {{ row.terisi }} / {{ row.total_item }}
              </td>
              <td class="py-2.5 px-3 text-center font-mono font-bold text-slate-800">
                {{ row.jumlah ?? '-' }}
              </td>
              <td class="py-2.5 px-3 text-center font-mono font-black text-indigo-700">
                {{ row.utama ?? '-' }}
              </td>
              <td class="py-2.5 px-3 text-center">
                <span
                  v-if="row.predikat !== '-'"
                  class="text-[10px] font-black px-2 py-0.5 rounded-md"
                  :class="{
                    'bg-emerald-100 text-emerald-800 border border-emerald-200': row.predikat === 'Mumtaz' || row.predikat === 'A' || row.predikat === 'A-',
                    'bg-blue-100 text-blue-800 border border-blue-200': row.predikat === 'Jayyid Jiddan' || row.predikat === 'B+',
                    'bg-amber-100 text-amber-800 border border-amber-200': row.predikat === 'Jayyid' || row.predikat === 'B',
                    'bg-rose-100 text-rose-800 border border-rose-200': row.predikat === 'Maqbul' || row.predikat === 'C',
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
