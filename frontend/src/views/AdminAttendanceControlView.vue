<script setup lang="ts">
import { ref, onMounted, watch } from 'vue';
import api from '../services/api';
import { showSuccess, showError } from '../services/swal';

const activeTab = ref<'backup' | 'audit'>('backup');

// Tab 1: Daily List & Backup
const selectedDate = ref(new Date().toISOString().split('T')[0]);
const filterCategory = ref('');
const filterStatus = ref('');
const searchQuery = ref('');
const loadingList = ref(false);
const ptkList = ref<any[]>([]);

// Modal Backup State
const showModal = ref(false);
const savingBackup = ref(false);
const form = ref({
  ptk_type: 'guru' as 'guru' | 'tendik',
  ptk_id: 0,
  ptk_nama: '',
  start_date: '',
  end_date: '',
  status: 'hadir' as 'hadir' | 'terlambat' | 'dinas' | 'izin' | 'sakit' | 'alpa',
  jam_masuk: '07:00',
  jam_keluar: '',
  kategori_alasan: 'trouble_perangkat' as 'trouble_perangkat' | 'kedinasan' | 'lupa_izin' | 'koreksi_admin',
  alasan_koreksi: '',
  keterangan: '',
});

// Default Jam Masuk (dibaca dari pengaturan Geofence)
const defaultJamMasuk = ref('07:00');

// Tab 3: Audit Logs
const loadingAudit = ref(false);
const auditLogs = ref<any[]>([]);

const statusBadge = (status: string) => {
  switch (status) {
    case 'hadir': return 'bg-emerald-100 text-emerald-800';
    case 'terlambat': return 'bg-amber-100 text-amber-800';
    case 'dinas': return 'bg-purple-100 text-purple-800';
    case 'izin': return 'bg-sky-100 text-sky-800';
    case 'sakit': return 'bg-indigo-100 text-indigo-800';
    case 'alpa': return 'bg-rose-100 text-rose-800';
    default: return 'bg-slate-100 text-slate-600';
  }
};

const fetchPtkList = async () => {
  loadingList.value = true;
  try {
    const params: any = {
      tanggal: selectedDate.value,
      with_all_ptk: true,
    };
    if (filterCategory.value) params.kategori = filterCategory.value;
    if (filterStatus.value) params.status = filterStatus.value;
    if (searchQuery.value.trim()) params.search = searchQuery.value.trim();

    const res = await api.get('/attendance/teachers', { params });
    ptkList.value = res.data.data?.data || res.data.data || [];
  } catch (err: any) {
    showError('Gagal Memuat Data Presensi', err);
  } finally {
    loadingList.value = false;
  }
};

const openBackupModal = (item?: any) => {
  if (item) {
    const isGuru = item.ptk_type === 'guru' || !!item.teacher_id || !item.staff_id;
    const ptkId = item.ptk_id || item.teacher_id || item.staff_id;
    const nama = item.nama_lengkap || item.teacher?.nama_lengkap || item.staff?.nama_lengkap || 'PTK';
    form.value = {
      ptk_type: isGuru ? 'guru' : 'tendik',
      ptk_id: Number(ptkId),
      ptk_nama: nama,
      start_date: selectedDate.value,
      end_date: selectedDate.value,
      status: item.status === 'belum_absen' ? 'hadir' : (item.status || 'hadir'),
      jam_masuk: item.jam_masuk ? String(item.jam_masuk).slice(0, 5) : defaultJamMasuk.value || '07:00',
      jam_keluar: item.jam_keluar ? String(item.jam_keluar).slice(0, 5) : '',
      kategori_alasan: 'trouble_perangkat',
      alasan_koreksi: '',
      keterangan: '',
    };
  } else if (ptkList.value.length > 0) {
    openBackupModal(ptkList.value[0]);
    return;
  }
  showModal.value = true;
};

const onSelectPtkInModal = (val: string) => {
  const [type, idStr] = val.split(':');
  const id = Number(idStr);
  const found = ptkList.value.find((p) => (p.ptk_type || (p.teacher_id ? 'guru' : 'tendik')) === type && Number(p.ptk_id || p.teacher_id || p.staff_id) === id);
  form.value.ptk_type = type as 'guru' | 'tendik';
  form.value.ptk_id = id;
  form.value.ptk_nama = found?.nama_lengkap || found?.teacher?.nama_lengkap || found?.staff?.nama_lengkap || '';
};

const submitBackup = async () => {
  if (!form.value.ptk_id) return;
  if (form.value.alasan_koreksi.trim().length < 10) {
    showError('Alasan Wajib Diisi', 'Mohon isi alasan backup minimal 10 karakter demi ketertiban audit.');
    return;
  }

  savingBackup.value = true;
  try {
    const payload: any = {
      ptk_type: form.value.ptk_type,
      ptk_id: form.value.ptk_id,
      start_date: form.value.start_date,
      end_date: form.value.end_date || form.value.start_date,
      status: form.value.status,
      kategori_alasan: form.value.kategori_alasan,
      alasan_koreksi: form.value.alasan_koreksi.trim(),
      keterangan: form.value.keterangan.trim() || null,
    };
    if (form.value.status === 'hadir' || form.value.status === 'terlambat') {
      payload.jam_masuk = form.value.jam_masuk || null;
      payload.jam_keluar = form.value.jam_keluar || null;
    }

    const res = await api.post('/attendance/teachers/admin-backup', payload);
    if (res.data?.success) {
      showSuccess('Backup Berhasil', res.data.message);
      showModal.value = false;
      await fetchPtkList();
      if (auditLogs.value.length > 0) await fetchAuditLogs();
    }
  } catch (err: any) {
    showError('Gagal Menyimpan Backup', err);
  } finally {
    savingBackup.value = false;
  }
};

const fetchScheduleSettings = async () => {
  try {
    const res = await api.get('/attendance/teachers/schedule-settings');
    if (res.data?.success && res.data.data?.jam_masuk_default) {
      defaultJamMasuk.value = res.data.data.jam_masuk_default;
    }
  } catch {
    // ignore and use 07:00 fallback
  }
};

const fetchAuditLogs = async () => {
  loadingAudit.value = true;
  try {
    const res = await api.get('/attendance/teachers/audit-logs');
    auditLogs.value = res.data?.data || [];
  } catch (err: any) {
    showError('Gagal Memuat Log Audit', err);
  } finally {
    loadingAudit.value = false;
  }
};

watch(selectedDate, () => {
  fetchPtkList();
});

onMounted(() => {
  fetchPtkList();
  fetchScheduleSettings();
});
</script>

<template>
  <div class="space-y-5">
    <!-- HEADER -->
    <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
      <div class="flex items-center gap-3">
        <div class="w-11 h-11 rounded-2xl bg-amber-500/10 text-amber-700 flex items-center justify-center text-2xl shrink-0">
          🛡️
        </div>
        <div>
          <div class="flex items-center gap-2">
            <span class="px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 text-[10px] font-black uppercase">Khusus Admin</span>
            <h1 class="text-lg font-black text-slate-900 tracking-tight">Kontrol & Backup Absensi PTK</h1>
          </div>
          <p class="text-xs text-slate-500 mt-0.5">
            Panel backup untuk kendala perangkat, dinas luar, lupa izin/sakit, serta pengaturan jam absensi dengan audit trail permanen.
          </p>
        </div>
      </div>

      <div class="flex items-center gap-1.5 p-1 bg-slate-100 rounded-2xl w-fit">
        <button
          type="button"
          @click="activeTab = 'backup'"
          class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
          :class="activeTab === 'backup' ? 'bg-white text-emerald-800 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
        >
          📋 Backup & Kontrol Absen
        </button>
        <button
          type="button"
          @click="activeTab = 'audit'; fetchAuditLogs()"
          class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
          :class="activeTab === 'audit' ? 'bg-white text-emerald-800 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
        >
          📜 Riwayat Audit Backup
        </button>
      </div>
    </div>

    <!-- BANNER ANTI-PENYALAHGUNAAN -->
    <div class="bg-amber-50 border border-amber-200 rounded-2xl px-4 py-3 text-xs text-amber-900 flex items-start gap-2.5">
      <span class="text-base leading-none mt-0.5">⚠️</span>
      <div>
        <strong>Prinsip Akuntabilitas:</strong> Menu ini hanya untuk keperluan backup operasional (trouble HP/perangkat, dinas luar, atau lupa pengajuan izin). Setiap perubahan <strong>wajib menyertakan alasan</strong> dan otomatis dicatat beserta nama admin pelaku pada <strong>Riwayat Audit Backup</strong>.
      </div>
    </div>

    <!-- TAB 1: BACKUP & KONTROL -->
    <template v-if="activeTab === 'backup'">
      <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-2xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end text-xs">
        <div>
          <label class="block font-bold text-slate-600 mb-1">Tanggal</label>
          <input type="date" v-model="selectedDate" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold bg-slate-50" />
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Kategori</label>
          <select v-model="filterCategory" @change="fetchPtkList" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold bg-slate-50">
            <option value="">Semua Guru & Tendik</option>
            <option value="guru">Guru</option>
            <option value="tendik">Tendik</option>
          </select>
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Status</label>
          <select v-model="filterStatus" @change="fetchPtkList" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold bg-slate-50">
            <option value="">Semua Status</option>
            <option value="belum_absen">Belum Absen</option>
            <option value="alpa">Alpa</option>
            <option value="hadir">Hadir</option>
            <option value="terlambat">Terlambat</option>
            <option value="dinas">Dinas</option>
            <option value="izin">Izin</option>
            <option value="sakit">Sakit</option>
          </select>
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Cari Nama / NIP</label>
          <input v-model="searchQuery" @keyup.enter="fetchPtkList" type="text" placeholder="Ketik nama lalu Enter..." class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-slate-50" />
        </div>
        <div>
          <button
            type="button"
            @click="openBackupModal()"
            :disabled="ptkList.length === 0"
            class="w-full px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold transition cursor-pointer disabled:opacity-50"
          >
            + Backup / Input Dinas
          </button>
        </div>
      </div>

      <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div v-if="loadingList" class="py-16 text-center text-slate-500 text-xs font-bold">Memuat daftar presensi PTK...</div>
        <div v-else-if="ptkList.length === 0" class="py-16 text-center text-slate-400 text-xs">Tidak ada data PTK pada filter ini.</div>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200 text-slate-700 font-bold">
                <th class="py-3 px-4">Guru / Tendik</th>
                <th class="py-3 px-3 text-center">Status</th>
                <th class="py-3 px-3 text-center">Jam Masuk</th>
                <th class="py-3 px-3 text-center">Jam Keluar</th>
                <th class="py-3 px-3">Keterangan / Alasan Backup</th>
                <th class="py-3 px-4 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="(item, idx) in ptkList" :key="idx" class="hover:bg-slate-50/80">
                <td class="py-3 px-4">
                  <div class="font-bold text-slate-900">{{ item.nama_lengkap || item.teacher?.nama_lengkap || item.staff?.nama_lengkap }}</div>
                  <div class="text-[11px] text-slate-400 uppercase">{{ item.ptk_type || (item.teacher_id ? 'Guru' : 'Tendik') }}</div>
                </td>
                <td class="py-3 px-3 text-center">
                  <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase" :class="statusBadge(item.status)">
                    {{ (item.status || 'belum_absen').replace('_', ' ') }}
                  </span>
                </td>
                <td class="py-3 px-3 text-center font-semibold text-slate-700">{{ item.jam_masuk ? String(item.jam_masuk).slice(0, 5) : '-' }}</td>
                <td class="py-3 px-3 text-center font-semibold text-slate-700">{{ item.jam_keluar ? String(item.jam_keluar).slice(0, 5) : '-' }}</td>
                <td class="py-3 px-3 text-slate-600 max-w-xs truncate" :title="item.alasan_koreksi || item.keterangan || ''">
                  {{ item.alasan_koreksi || item.keterangan || '-' }}
                </td>
                <td class="py-3 px-4 text-right">
                  <button
                    type="button"
                    @click="openBackupModal(item)"
                    class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white font-bold text-[11px] cursor-pointer"
                  >
                    Backup / Atur
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    <!-- TAB 2: RIWAYAT AUDIT BACKUP -->
    <div v-else class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
        <div>
          <h2 class="text-sm font-black text-slate-900">Riwayat Audit Kontrol & Backup Absensi</h2>
          <p class="text-xs text-slate-500">Catatan permanen seluruh backup absensi, koreksi jam, persetujuan izin, dan perubahan jadwal.</p>
        </div>
        <button type="button" @click="fetchAuditLogs" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold cursor-pointer">🔄 Muat Ulang</button>
      </div>
      <div v-if="loadingAudit" class="py-16 text-center text-slate-400 text-xs">Memuat log audit...</div>
      <div v-else-if="auditLogs.length === 0" class="py-16 text-center text-slate-400 text-xs">Belum ada riwayat aktivitas backup absensi.</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold">
              <th class="py-3 px-4">Waktu</th>
              <th class="py-3 px-3">Admin Pelaku</th>
              <th class="py-3 px-3">Aksi</th>
              <th class="py-3 px-4">Detail & Alasan</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="log in auditLogs" :key="log.id" class="hover:bg-slate-50/70">
              <td class="py-3 px-4 whitespace-nowrap text-slate-500">{{ new Date(log.created_at).toLocaleString('id-ID') }}</td>
              <td class="py-3 px-3 font-bold text-slate-800">{{ log.user?.nama || 'System' }}</td>
              <td class="py-3 px-3">
                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-bold text-[10px] uppercase">{{ log.aksi }}</span>
              </td>
              <td class="py-3 px-4 text-slate-700">{{ log.keterangan }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- MODAL BACKUP ABSENSI -->
    <div v-if="showModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4 backdrop-blur-xs" @click="showModal = false">
      <div class="bg-white rounded-3xl max-w-lg w-full overflow-hidden shadow-2xl" @click.stop>
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
          <div>
            <h3 class="font-black text-base">Backup / Atur Absensi PTK</h3>
            <p class="text-xs text-slate-300">{{ form.ptk_nama }}</p>
          </div>
          <button type="button" @click="showModal = false" class="text-white/80 hover:text-white text-xl font-bold cursor-pointer">&times;</button>
        </div>

        <div class="p-6 space-y-3.5 text-xs max-h-[75vh] overflow-y-auto">
          <div>
            <label class="block font-bold text-slate-600 mb-1">Pilih Guru / Tendik</label>
            <select
              :value="`${form.ptk_type}:${form.ptk_id}`"
              @change="onSelectPtkInModal(($event.target as HTMLSelectElement).value)"
              class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold bg-slate-50"
            >
              <option
                v-for="(p, i) in ptkList"
                :key="i"
                :value="`${p.ptk_type || (p.teacher_id ? 'guru' : 'tendik')}:${p.ptk_id || p.teacher_id || p.staff_id}`"
              >
                {{ p.nama_lengkap || p.teacher?.nama_lengkap || p.staff?.nama_lengkap }}
              </option>
            </select>
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block font-bold text-slate-600 mb-1">Dari Tanggal</label>
              <input type="date" v-model="form.start_date" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold" />
            </div>
            <div>
              <label class="block font-bold text-slate-600 mb-1">Sampai Tanggal</label>
              <input type="date" v-model="form.end_date" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold" />
            </div>
          </div>

          <div>
            <label class="block font-bold text-slate-600 mb-1">Status Kehadiran</label>
            <select v-model="form.status" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold">
              <option value="hadir">Hadir (Tepat Waktu)</option>
              <option value="terlambat">Terlambat</option>
              <option value="dinas">Dinas Luar</option>
              <option value="izin">Izin</option>
              <option value="sakit">Sakit</option>
              <option value="alpa">Alpa</option>
            </select>
          </div>

          <div v-if="form.status === 'hadir' || form.status === 'terlambat'" class="grid grid-cols-2 gap-3">
            <div>
              <label class="block font-bold text-slate-600 mb-1">Jam Masuk</label>
              <input type="time" v-model="form.jam_masuk" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold" />
            </div>
            <div>
              <label class="block font-bold text-slate-600 mb-1">Jam Keluar (Opsional)</label>
              <input type="time" v-model="form.jam_keluar" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold" />
            </div>
          </div>

          <div>
            <label class="block font-bold text-slate-600 mb-1">Kategori Backup</label>
            <select v-model="form.kategori_alasan" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-semibold">
              <option value="trouble_perangkat">Trouble Perangkat / HP User</option>
              <option value="kedinasan">Kedinasan Luar (Tidak ke Sekolah Dulu)</option>
              <option value="lupa_izin">Lupa Mengajukan Izin / Sakit di Sistem</option>
              <option value="koreksi_admin">Koreksi Administratif</option>
            </select>
          </div>

          <div>
            <label class="block font-bold text-slate-600 mb-1">Alasan Detail (Wajib min. 10 karakter)</label>
            <textarea
              v-model="form.alasan_koreksi"
              rows="2"
              placeholder="Contoh: HP guru error GPS saat hadir pukul 06:55, dikonfirmasi piket"
              class="w-full border border-slate-200 rounded-xl px-3 py-2"
            ></textarea>
          </div>
        </div>

        <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex justify-end gap-2">
          <button type="button" @click="showModal = false" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 text-xs font-bold cursor-pointer">Batal</button>
          <button type="button" @click="submitBackup" :disabled="savingBackup" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50">
            {{ savingBackup ? 'Menyimpan...' : 'Simpan Backup' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
