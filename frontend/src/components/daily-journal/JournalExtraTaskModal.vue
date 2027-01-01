<script setup lang="ts">
import { ref, watch } from 'vue'
import api from '../../services/api'

const props = defineProps<{
  open: boolean
  tanggal: string
  teacherId?: number | null
}>()

const emit = defineEmits<{
  (e: 'close'): void
  (e: 'saved'): void
  (e: 'notify', payload: { text: string; type: 'success' | 'error' }): void
}>()

const saving = ref(false)
const form = ref({
  jam_mulai: '07:00',
  jam_selesai: '08:00',
  sub_tipe_tugas: 'pengembangan_diri',
  judul_atau_materi: '',
  catatan: '',
})

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      form.value = {
        jam_mulai: '07:00',
        jam_selesai: '08:00',
        sub_tipe_tugas: 'pengembangan_diri',
        judul_atau_materi: '',
        catatan: '',
      }
    }
  }
)

const submit = async () => {
  if (!form.value.judul_atau_materi.trim()) {
    emit('notify', { text: 'Judul / keterangan tugas wajib diisi.', type: 'error' })
    return
  }

  saving.value = true
  try {
    await api.post('/daily-journals/entries', {
      tanggal: props.tanggal,
      jam_mulai: form.value.jam_mulai,
      jam_selesai: form.value.jam_selesai,
      label_sesi: form.value.judul_atau_materi,
      jenis_entri: 'tugas_lain',
      sub_tipe_tugas: form.value.sub_tipe_tugas,
      judul_atau_materi: form.value.judul_atau_materi,
      catatan: form.value.catatan || null,
      status: 'tugas_lain',
    })
    emit('notify', { text: 'Tugas lain berhasil ditambahkan ke jurnal harian.', type: 'success' })
    emit('saved')
    emit('close')
  } catch (err: any) {
    emit('notify', { text: err.response?.data?.message || 'Gagal menambah tugas lain.', type: 'error' })
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div
    v-if="open"
    class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    @click.self="emit('close')"
  >
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-100 w-full max-w-md overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
        <h3 class="text-sm font-bold text-slate-900">Tambah Tugas Lain (Di Luar Jadwal)</h3>
        <button @click="emit('close')" class="text-slate-400 hover:text-slate-700 text-xl font-bold cursor-pointer">&times;</button>
      </div>

      <form @submit.prevent="submit" class="p-5 space-y-3 text-xs">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Jam Mulai</label>
            <input v-model="form.jam_mulai" type="time" required class="w-full px-3 py-2 border border-slate-200 rounded-xl" />
          </div>
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Jam Selesai</label>
            <input v-model="form.jam_selesai" type="time" required class="w-full px-3 py-2 border border-slate-200 rounded-xl" />
          </div>
        </div>

        <div>
          <label class="block font-semibold text-slate-700 mb-1">Kategori Tugas</label>
          <select v-model="form.sub_tipe_tugas" class="w-full px-3 py-2 border border-slate-200 rounded-xl bg-white">
            <option value="pengembangan_diri">Pengembangan Diri</option>
            <option value="tupoksi">Tugas Pokok Fungsi</option>
            <option value="tugas_tambahan">Tugas Tambahan / Kedinasan</option>
            <option value="spiritual_amaliah">Aspek Spiritual / Amaliah</option>
          </select>
        </div>

        <div>
          <label class="block font-semibold text-slate-700 mb-1">Judul / Kegiatan *</label>
          <input
            v-model="form.judul_atau_materi"
            type="text"
            required
            placeholder="Mis. Rapat Koordinasi / Piket Gerbang"
            class="w-full px-3 py-2 border border-slate-200 rounded-xl"
          />
        </div>

        <div>
          <label class="block font-semibold text-slate-700 mb-1">Catatan</label>
          <textarea
            v-model="form.catatan"
            rows="2"
            placeholder="Keterangan singkat pelaksanaan..."
            class="w-full px-3 py-2 border border-slate-200 rounded-xl"
          />
        </div>

        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
          <button type="button" @click="emit('close')" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50 cursor-pointer">
            Batal
          </button>
          <button type="submit" :disabled="saving" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-semibold disabled:opacity-50 cursor-pointer">
            {{ saving ? 'Menyimpan...' : 'Simpan Tugas' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
