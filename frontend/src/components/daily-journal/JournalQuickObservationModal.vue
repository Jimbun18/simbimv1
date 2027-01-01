<script setup lang="ts">
import { ref, watch } from 'vue'
import api from '../../services/api'

const props = defineProps<{
  open: boolean
  tanggal: string
  waktuLabel: string
  className?: string | null
  journalEntryId?: number | null
  studentsOptions: Array<{ id: number; nama_lengkap: string }>
}>()

const emit = defineEmits<{
  (e: 'close'): void
  (e: 'saved'): void
  (e: 'notify', payload: { text: string; type: 'success' | 'error' }): void
}>()

const saving = ref(false)
const form = ref({
  student_id: '',
  tempat: '',
  situasi_sebelum: '',
  perilaku_diamati: '',
  respons_lingkungan: '',
  catatan_wali_kelas: '',
})

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      form.value = {
        student_id: '',
        tempat: props.className || 'Ruang Kelas',
        situasi_sebelum: '',
        perilaku_diamati: '',
        respons_lingkungan: '',
        catatan_wali_kelas: '',
      }
    }
  }
)

const submit = async () => {
  if (!form.value.student_id || !form.value.perilaku_diamati.trim()) {
    emit('notify', { text: 'Siswa dan perilaku yang diamati wajib diisi.', type: 'error' })
    return
  }

  saving.value = true
  try {
    await api.post('/observations', {
      student_id: Number(form.value.student_id),
      journal_entry_id: props.journalEntryId || null,
      tanggal: props.tanggal,
      waktu: props.waktuLabel,
      tempat: form.value.tempat || 'Ruang Kelas',
      situasi_sebelum: form.value.situasi_sebelum || null,
      perilaku_diamati: form.value.perilaku_diamati,
      respons_lingkungan: form.value.respons_lingkungan || null,
      catatan_wali_kelas: form.value.catatan_wali_kelas || null,
      status_pemantauan: 'Baru',
    })
    emit('notify', { text: 'Catatan observasi ABC berhasil disimpan & terhubung ke jurnal.', type: 'success' })
    emit('saved')
    emit('close')
  } catch (err: any) {
    emit('notify', {
      text: err.response?.data?.message || 'Gagal menyimpan catatan observasi.',
      type: 'error',
    })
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
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-100 w-full max-w-lg overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-indigo-50/70">
        <div>
          <h3 class="text-sm font-bold text-slate-900">Catatan Observasi Cepat (ABC)</h3>
          <p class="text-[11px] text-slate-500 mt-0.5">{{ tanggal }} • {{ waktuLabel }} <span v-if="className">• {{ className }}</span></p>
        </div>
        <button @click="emit('close')" class="text-slate-400 hover:text-slate-700 text-xl font-bold cursor-pointer">&times;</button>
      </div>

      <form @submit.prevent="submit" class="p-5 space-y-3 text-xs">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Siswa *</label>
            <select
              v-model="form.student_id"
              required
              class="w-full px-3 py-2 border border-slate-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-indigo-400"
            >
              <option value="">-- Pilih Siswa --</option>
              <option v-for="s in studentsOptions" :key="s.id" :value="String(s.id)">
                {{ s.nama_lengkap }}
              </option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Tempat</label>
            <input
              v-model="form.tempat"
              type="text"
              placeholder="Ruang Kelas / Aula"
              class="w-full px-3 py-2 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-400"
            />
          </div>
        </div>

        <div>
          <label class="block font-semibold text-slate-700 mb-1">A — Situasi Sebelum (Antecedent)</label>
          <textarea
            v-model="form.situasi_sebelum"
            rows="2"
            placeholder="Apa yang terjadi sebelum perilaku muncul?"
            class="w-full px-3 py-2 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-400"
          />
        </div>

        <div>
          <label class="block font-semibold text-slate-700 mb-1">B — Perilaku Diamati (Behavior) *</label>
          <textarea
            v-model="form.perilaku_diamati"
            rows="2"
            required
            placeholder="Deskripsikan perilaku secara objektif..."
            class="w-full px-3 py-2 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-400"
          />
        </div>

        <div>
          <label class="block font-semibold text-slate-700 mb-1">C — Respons Lingkungan (Consequence)</label>
          <textarea
            v-model="form.respons_lingkungan"
            rows="2"
            placeholder="Apa respons guru / teman setelahnya?"
            class="w-full px-3 py-2 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-400"
          />
        </div>

        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
          <button
            type="button"
            @click="emit('close')"
            class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50 cursor-pointer"
          >
            Batal
          </button>
          <button
            type="submit"
            :disabled="saving"
            class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold disabled:opacity-50 cursor-pointer"
          >
            {{ saving ? 'Menyimpan...' : 'Simpan Observasi' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
