<script setup lang="ts">
export interface JournalStudentRow {
  student_id: number | string
  kelompok: string
  progres: string
  nilai: string
  catatan: string
}

const props = defineProps<{
  modelValue: JournalStudentRow[]
  studentsOptions: Array<{ id: number; nama_lengkap: string; nis?: string }>
  placeholderProgres?: string
  disabled?: boolean
  readonlyGroup?: boolean
}>()

const getStudentName = (studentId: number | string) => {
  const found = props.studentsOptions.find(s => String(s.id) === String(studentId))
  return found?.nama_lengkap || '-'
}

const emit = defineEmits<{
  (e: 'update:modelValue', value: JournalStudentRow[]): void
}>()

const addRow = () => {
  emit('update:modelValue', [
    ...props.modelValue,
    { student_id: '', kelompok: '', progres: '', nilai: '', catatan: '' },
  ])
}

const removeRow = (index: number) => {
  const next = [...props.modelValue]
  next.splice(index, 1)
  emit('update:modelValue', next)
}

const updateField = (index: number, field: keyof JournalStudentRow, value: string) => {
  const next = props.modelValue.map((r, i) => (i === index ? { ...r, [field]: value } : r))
  emit('update:modelValue', next)
}
</script>

<template>
  <div class="space-y-2.5">
    <div class="flex items-center justify-between">
      <span class="text-xs font-bold text-slate-700">Daftar Progres Siswa</span>
      <button
        v-if="!readonlyGroup"
        type="button"
        :disabled="disabled"
        @click="addRow"
        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 disabled:opacity-50 cursor-pointer"
      >
        + Tambah Siswa
      </button>
      <span v-else class="text-[11px] text-slate-400 italic">
        Anggota & kelompok dikelola di menu <strong>Kelompok Tahfidz</strong>
      </span>
    </div>

    <div v-if="modelValue.length === 0" class="text-xs text-slate-400 italic py-2 px-3 rounded-xl bg-slate-50 border border-dashed border-slate-200">
      Belum ada baris siswa. Klik <strong>+ Tambah Siswa</strong> untuk mencatat progres per anak (otomatis tersinkron ke Tahfidz & Kegiatan).
    </div>

    <div v-else class="overflow-x-auto border border-slate-200 rounded-xl">
      <table class="w-full text-xs">
        <thead class="bg-slate-50 text-slate-600">
          <tr>
            <th class="px-2 py-2 text-left font-semibold w-28">Kelompok</th>
            <th class="px-2 py-2 text-left font-semibold min-w-[170px]">Nama Siswa</th>
            <th class="px-2 py-2 text-left font-semibold min-w-[170px]">Progres</th>
            <th class="px-2 py-2 text-left font-semibold w-20">Nilai</th>
            <th class="px-2 py-2 text-left font-semibold min-w-[130px]">Catatan</th>
            <th v-if="!readonlyGroup" class="px-2 py-2 w-10"></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 bg-white">
          <tr v-for="(row, idx) in modelValue" :key="idx">
            <td class="px-1.5 py-1.5">
              <span
                v-if="readonlyGroup"
                class="inline-block px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 font-semibold text-[11px] whitespace-nowrap"
              >
                {{ row.kelompok || '-' }}
              </span>
              <input
                v-else
                type="text"
                :value="row.kelompok"
                :disabled="disabled"
                @input="updateField(idx, 'kelompok', ($event.target as HTMLInputElement).value)"
                placeholder="Mis. Kel. A"
                class="w-full px-2 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-emerald-400"
              />
            </td>
            <td class="px-1.5 py-1.5">
              <span v-if="readonlyGroup && row.student_id" class="block px-2 py-1.5 font-medium text-slate-800">
                {{ getStudentName(row.student_id) }}
              </span>
              <select
                v-else
                :value="row.student_id"
                :disabled="disabled"
                @change="updateField(idx, 'student_id', ($event.target as HTMLSelectElement).value)"
                class="w-full px-2 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-emerald-400 bg-white"
              >
                <option value="">-- Pilih Siswa --</option>
                <option v-for="s in studentsOptions" :key="s.id" :value="s.id">
                  {{ s.nama_lengkap }}
                </option>
              </select>
            </td>
            <td class="px-1.5 py-1.5">
              <input
                type="text"
                :value="row.progres"
                :disabled="disabled"
                @input="updateField(idx, 'progres', ($event.target as HTMLInputElement).value)"
                :placeholder="placeholderProgres || 'Surat / Jilid / Materi'"
                class="w-full px-2 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-emerald-400"
              />
            </td>
            <td class="px-1.5 py-1.5">
              <input
                type="text"
                :value="row.nilai"
                :disabled="disabled"
                @input="updateField(idx, 'nilai', ($event.target as HTMLInputElement).value)"
                placeholder="A / 90"
                class="w-full px-2 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-emerald-400"
              />
            </td>
            <td class="px-1.5 py-1.5">
              <input
                type="text"
                :value="row.catatan"
                :disabled="disabled"
                @input="updateField(idx, 'catatan', ($event.target as HTMLInputElement).value)"
                placeholder="Opsional"
                class="w-full px-2 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-emerald-400"
              />
            </td>
            <td v-if="!readonlyGroup" class="px-1.5 py-1.5 text-center">
              <button
                type="button"
                :disabled="disabled"
                @click="removeRow(idx)"
                class="text-rose-500 hover:text-rose-700 font-bold px-1.5 py-1 rounded hover:bg-rose-50 cursor-pointer"
                title="Hapus baris"
              >
                &times;
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
