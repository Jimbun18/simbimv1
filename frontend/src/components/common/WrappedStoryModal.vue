<script setup lang="ts">
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import api from '../../services/api'
import { showSuccess, showError } from '../../services/swal'

const props = defineProps<{
  show: boolean
  preview?: boolean
  date?: string
}>()

const emit = defineEmits<{
  (e: 'close'): void
}>()

const loading = ref(false)
const wrapped = ref<any | null>(null)
const currentSlide = ref(0)
const sharing = ref(false)
const totalSlides = 5

const gradients = [
  'from-emerald-900 via-teal-800 to-cyan-900',
  'from-slate-900 via-emerald-900 to-teal-900',
  'from-indigo-950 via-purple-900 to-emerald-900',
  'from-amber-900 via-orange-900 to-rose-950',
  'from-emerald-950 via-teal-900 to-slate-950',
]

const currentGradient = computed(() => gradients[currentSlide.value] || gradients[0])

const fetchWrapped = async () => {
  loading.value = true
  currentSlide.value = 0
  try {
    const params: Record<string, any> = {}
    if (props.preview) params.preview = 1
    if (props.date) params.date = props.date
    const res = await api.get('/wrapped', { params })
    if (res.data?.success) {
      wrapped.value = res.data.data
    }
  } catch (err: any) {
    showError('Gagal Memuat Wrapped', err, 'SIM-BIM Wrapped belum tersedia saat ini.')
    emit('close')
  } finally {
    loading.value = false
  }
}

const nextSlide = () => {
  if (currentSlide.value < totalSlides - 1) currentSlide.value++
}

const prevSlide = () => {
  if (currentSlide.value > 0) currentSlide.value--
}

const handleKeydown = (e: KeyboardEvent) => {
  if (!props.show) return
  if (e.key === 'ArrowRight') nextSlide()
  else if (e.key === 'ArrowLeft') prevSlide()
  else if (e.key === 'Escape') emit('close')
}

const drawWrappedCardBlob = async (): Promise<Blob | null> => {
  if (!wrapped.value) return null
  const w = wrapped.value
  const canvas = document.createElement('canvas')
  canvas.width = 1080
  canvas.height = 1350
  const ctx = canvas.getContext('2d')
  if (!ctx) return null

  const grad = ctx.createLinearGradient(0, 0, 1080, 1350)
  grad.addColorStop(0, '#064e3b')
  grad.addColorStop(0.55, '#0f766e')
  grad.addColorStop(1, '#0f172a')
  ctx.fillStyle = grad
  ctx.fillRect(0, 0, 1080, 1350)

  ctx.fillStyle = 'rgba(255,255,255,0.06)'
  ctx.beginPath()
  ctx.arc(930, 180, 260, 0, Math.PI * 2)
  ctx.fill()
  ctx.beginPath()
  ctx.arc(140, 1180, 300, 0, Math.PI * 2)
  ctx.fill()

  ctx.fillStyle = '#a7f3d0'
  ctx.font = 'bold 34px sans-serif'
  ctx.fillText(String(w.title || 'SIM-BIM Wrapped').toUpperCase(), 80, 120)

  ctx.fillStyle = 'rgba(255,255,255,0.85)'
  ctx.font = '600 30px sans-serif'
  ctx.fillText(`Edisi Bulan ${w.date_label || w.month || ''}`, 80, 170)

  ctx.fillStyle = '#ffffff'
  ctx.font = 'bold 58px sans-serif'
  ctx.fillText(String(w.user?.name || '').slice(0, 28), 80, 290)

  ctx.fillStyle = '#fde68a'
  ctx.font = '600 30px sans-serif'
  ctx.fillText(String(w.user?.role_label || ''), 80, 340)

  const stats = [
    { label: 'TOTAL HADIR', val: `${w.personal_attendance?.total_hadir ?? 0} Hari` },
    { label: 'TOTAL JAM KERJA', val: w.personal_attendance?.total_jam_label || '0j 0m' },
    { label: 'JURNAL TERKIRIM', val: `${w.personal_journal?.journals_submitted ?? 0} Hari` },
    { label: 'OBSERVASI ABC', val: `${w.personal_journal?.observations_count ?? 0} Catatan` },
    { label: 'PROGRES DICATAT', val: `${w.school_highlights?.progress_count ?? 0} Data` },
    { label: 'KEHADIRAN SISWA', val: `${w.school_highlights?.student_attendance_pct ?? 0}%` },
  ]

  stats.forEach((st, i) => {
    const col = i % 2
    const row = Math.floor(i / 2)
    const x = 80 + col * 475
    const y = 420 + row * 185

    ctx.fillStyle = 'rgba(255,255,255,0.10)'
    ctx.beginPath()
    ctx.roundRect(x, y, 445, 155, 28)
    ctx.fill()

    ctx.fillStyle = '#a7f3d0'
    ctx.font = 'bold 22px sans-serif'
    ctx.fillText(st.label, x + 32, y + 58)

    ctx.fillStyle = '#ffffff'
    ctx.font = 'bold 46px sans-serif'
    ctx.fillText(st.val, x + 32, y + 118)
  })

  ctx.fillStyle = 'rgba(255,255,255,0.92)'
  ctx.font = 'italic 30px sans-serif'
  const words = `"${w.motivation_quote || ''}"`.split(' ')
  let line = ''
  let qy = 1040
  for (const word of words) {
    const test = line ? `${line} ${word}` : word
    if (ctx.measureText(test).width > 920) {
      ctx.fillText(line, 80, qy)
      line = word
      qy += 44
    } else {
      line = test
    }
  }
  if (line) ctx.fillText(line, 80, qy)

  ctx.fillStyle = '#6ee7b7'
  ctx.font = 'bold 26px sans-serif'
  ctx.fillText('SDI Bina Insan Mandiri • SIM-BIM', 80, 1280)

  return new Promise((resolve) => canvas.toBlob((blob) => resolve(blob), 'image/png'))
}

const shareWrapped = async () => {
  if (!wrapped.value) return
  sharing.value = true
  try {
    const w = wrapped.value
    const shareText = [
      `✨ ${w.title} — Bulan ${w.date_label}`,
      `👤 ${w.user?.name} (${w.user?.role_label})`,
      `📅 Hadir: ${w.personal_attendance?.total_hadir ?? 0} hari (${w.personal_attendance?.hadir_tepat_waktu ?? 0} tepat waktu)`,
      `⏰ Total Jam Kerja: ${w.personal_attendance?.total_jam_label || '0j 0m'}`,
      `📒 Jurnal Terkirim: ${w.personal_journal?.journals_submitted ?? 0} hari (${w.personal_journal?.entries_count ?? 0} sesi)`,
      `🏫 Kehadiran Siswa: ${w.school_highlights?.student_attendance_pct ?? 0}%`,
      '',
      `"${w.motivation_quote}"`,
    ].join('\n')

    const blob = await drawWrappedCardBlob()
    const file = blob ? new File([blob], `SIMBIM-Wrapped-${w.month || w.date}.png`, { type: 'image/png' }) : null

    if (navigator.share && file && navigator.canShare?.({ files: [file] })) {
      await navigator.share({
        title: `${w.title} — ${w.date_label}`,
        text: shareText,
        files: [file],
      })
      return
    }

    if (blob) {
      const url = URL.createObjectURL(blob)
      const a = document.createElement('a')
      a.href = url
      a.download = `SIMBIM-Wrapped-${w.month || w.date}.png`
      document.body.appendChild(a)
      a.click()
      a.remove()
      URL.revokeObjectURL(url)
    }

    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(shareText)
    }

    showSuccess('Kartu Wrapped Siap Dibagikan!', 'Gambar kartu bulanan berhasil diunduh dan ringkasan teks disalin ke clipboard.')
  } catch (err: any) {
    if (err?.name !== 'AbortError') {
      showError('Gagal Membagikan', err, 'Tidak dapat membagikan kartu Wrapped.')
    }
  } finally {
    sharing.value = false
  }
}

watch(
  () => props.show,
  (isOpen) => {
    if (isOpen) fetchWrapped()
  }
)

onMounted(() => {
  window.addEventListener('keydown', handleKeydown)
  if (props.show) fetchWrapped()
})

onUnmounted(() => {
  window.removeEventListener('keydown', handleKeydown)
})
</script>

<template>
  <div
    v-if="show"
    class="fixed inset-0 z-[100] bg-black/80 backdrop-blur-sm flex items-center justify-center p-3 sm:p-6"
    @click="emit('close')"
  >
    <div
      class="relative w-full max-w-md min-h-[580px] sm:min-h-[640px] rounded-[2rem] overflow-hidden shadow-2xl text-white flex flex-col justify-between bg-gradient-to-br transition-all duration-500"
      :class="currentGradient"
      @click.stop
    >
      <div class="pointer-events-none absolute -top-20 -right-20 w-64 h-64 rounded-full bg-white/10 blur-3xl"></div>
      <div class="pointer-events-none absolute -bottom-24 -left-16 w-72 h-72 rounded-full bg-emerald-400/15 blur-3xl"></div>

      <!-- Header: Progress Bar + Tombol Close -->
      <div class="relative z-10 p-5 pb-2 space-y-3">
        <div class="grid grid-cols-5 gap-1.5">
          <button
            v-for="n in totalSlides"
            :key="n"
            type="button"
            @click="currentSlide = n - 1"
            class="h-1 rounded-full bg-white/25 overflow-hidden cursor-pointer"
          >
            <div
              class="h-full bg-white rounded-full transition-all duration-300"
              :style="{ width: currentSlide >= n - 1 ? '100%' : '0%' }"
            ></div>
          </button>
        </div>

        <div class="flex items-center justify-between">
          <div class="flex items-center gap-2">
            <span class="px-2.5 py-0.5 rounded-full bg-white/15 text-[10px] font-black uppercase tracking-wider text-emerald-100">
              {{ wrapped?.title || 'SIM-BIM Wrapped' }}
            </span>
            <span v-if="wrapped?.is_preview" class="px-2 py-0.5 rounded-full bg-amber-400 text-slate-900 text-[10px] font-black uppercase">
              Preview
            </span>
          </div>
          <button
            type="button"
            @click="emit('close')"
            class="w-8 h-8 rounded-full bg-white/15 hover:bg-white/25 flex items-center justify-center text-white text-xl font-bold transition cursor-pointer"
            title="Tutup Wrapped"
          >
            &times;
          </button>
        </div>
      </div>

      <!-- Body Slide -->
      <div class="relative z-10 flex-1 px-6 py-4 flex flex-col justify-center">
        <div v-if="loading" class="text-center space-y-3 py-16">
          <div class="w-10 h-10 border-4 border-white/30 border-t-white rounded-full animate-spin mx-auto"></div>
          <p class="text-xs font-semibold text-white/80">Menyiapkan Wrapped Bulanan Anda...</p>
        </div>

        <template v-else-if="wrapped">
          <!-- Slide 1: Cover -->
          <div v-if="currentSlide === 0" class="text-center space-y-5">
            <div class="text-6xl">✨</div>
            <p class="text-xs font-bold uppercase tracking-[0.25em] text-emerald-200">
              Edisi Bulan {{ wrapped.date_label }}
            </p>
            <h2 class="text-3xl font-black tracking-tight leading-tight">
              Halo, {{ wrapped.user?.name }}!
            </h2>
            <p class="text-sm text-white/80 max-w-xs mx-auto leading-relaxed">
              Ini adalah rangkuman perjalanan, kehadiran, dan dedikasi Anda selama bulan
              <strong class="text-emerald-200">{{ wrapped.date_label }}</strong> sebagai
              <strong class="text-amber-300">{{ wrapped.user?.role_label }}</strong>.
            </p>
          </div>

          <!-- Slide 2: Presensi & Jam Kerja Bulanan -->
          <div v-else-if="currentSlide === 1" class="space-y-4">
            <div class="space-y-1">
              <span class="text-xs font-bold uppercase tracking-widest text-emerald-300">Presensi Bulan Ini</span>
              <h3 class="text-2xl font-black">Dedikasi Waktu Anda</h3>
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div class="bg-white/10 border border-white/10 rounded-2xl p-4 text-center">
                <span class="text-3xl font-black block">{{ wrapped.personal_attendance?.total_hadir ?? 0 }}</span>
                <span class="text-[11px] text-emerald-200 font-semibold block">Total Hari Hadir</span>
              </div>
              <div class="bg-white/10 border border-white/10 rounded-2xl p-4 text-center">
                <span class="text-3xl font-black block">{{ wrapped.personal_attendance?.hadir_tepat_waktu ?? 0 }}</span>
                <span class="text-[11px] text-emerald-200 font-semibold block">Hadir Tepat Waktu</span>
              </div>
            </div>

            <div class="bg-white/12 border border-white/15 rounded-2xl p-5 text-center space-y-1">
              <span class="text-[11px] font-bold uppercase tracking-wider text-amber-200 block">Total Jam Kerja Bulan Ini</span>
              <span class="text-4xl font-black font-mono block">
                {{ wrapped.personal_attendance?.total_jam_label || '0j 0m' }}
              </span>
              <div class="text-xs text-white/80 pt-1 flex items-center justify-center gap-3 flex-wrap">
                <span>Reguler: <strong>{{ wrapped.personal_attendance?.jam_kerja_label || '0j 0m' }}</strong></span>
                <span v-if="wrapped.personal_attendance?.has_overtime" class="text-amber-300">
                  Lembur: <strong>{{ wrapped.personal_attendance?.lembur_label }}</strong>
                </span>
              </div>
            </div>

            <div v-if="wrapped.personal_attendance?.avg_jam_masuk" class="text-center text-xs text-emerald-100/90">
              Rata-rata jam masuk: <strong class="font-mono">{{ wrapped.personal_attendance.avg_jam_masuk }} WIB</strong>
            </div>
          </div>

          <!-- Slide 3: Jurnal Harian Bulanan -->
          <div v-else-if="currentSlide === 2" class="space-y-5">
            <div class="space-y-1">
              <span class="text-xs font-bold uppercase tracking-widest text-purple-200">Jurnal &amp; Pembinaan</span>
              <h3 class="text-2xl font-black">Jejak Mengajar Sebulan</h3>
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div class="bg-white/10 border border-white/10 rounded-2xl p-4 text-center">
                <span class="text-4xl font-black block">{{ wrapped.personal_journal?.journals_submitted ?? 0 }}</span>
                <span class="text-[11px] text-white/80 font-semibold mt-1 block">Hari Jurnal Terkirim</span>
              </div>
              <div class="bg-white/10 border border-white/10 rounded-2xl p-4 text-center">
                <span class="text-4xl font-black block">{{ wrapped.personal_journal?.entries_count ?? 0 }}</span>
                <span class="text-[11px] text-white/80 font-semibold mt-1 block">Total Sesi Terisi</span>
              </div>
              <div class="bg-white/10 border border-white/10 rounded-2xl p-4 text-center">
                <span class="text-4xl font-black block">{{ wrapped.personal_journal?.student_rows_count ?? 0 }}</span>
                <span class="text-[11px] text-white/80 font-semibold mt-1 block">Catatan Siswa</span>
              </div>
              <div class="bg-white/10 border border-white/10 rounded-2xl p-4 text-center">
                <span class="text-4xl font-black block">{{ wrapped.personal_journal?.observations_count ?? 0 }}</span>
                <span class="text-[11px] text-white/80 font-semibold mt-1 block">Observasi ABC</span>
              </div>
            </div>
          </div>

          <!-- Slide 4: Sorotan Sekolah Bulanan -->
          <div v-else-if="currentSlide === 3" class="space-y-4">
            <div class="space-y-1">
              <span class="text-xs font-bold uppercase tracking-widest text-amber-200">Sorotan Bulan {{ wrapped.date_label }}</span>
              <h3 class="text-2xl font-black">SDI Bina Insan Mandiri</h3>
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div class="bg-white/10 border border-white/10 rounded-2xl p-3.5 text-center">
                <span class="text-3xl font-black block">{{ wrapped.school_highlights?.student_attendance_pct ?? 0 }}%</span>
                <span class="text-[11px] text-white/80 font-semibold">Kehadiran Siswa</span>
              </div>
              <div class="bg-white/10 border border-white/10 rounded-2xl p-3.5 text-center">
                <span class="text-3xl font-black block">{{ wrapped.school_highlights?.journals_submitted ?? 0 }}</span>
                <span class="text-[11px] text-white/80 font-semibold">Jurnal Terkirim</span>
              </div>
              <div class="bg-white/10 border border-white/10 rounded-2xl p-3.5 text-center">
                <span class="text-3xl font-black block">{{ wrapped.school_highlights?.progress_count ?? 0 }}</span>
                <span class="text-[11px] text-white/80 font-semibold">Progres Dicatat</span>
              </div>
              <div class="bg-white/10 border border-white/10 rounded-2xl p-3.5 text-center">
                <span class="text-3xl font-black block">{{ wrapped.school_highlights?.activities_count ?? 0 }}</span>
                <span class="text-[11px] text-white/80 font-semibold">Kegiatan Kelas</span>
              </div>
            </div>

            <div v-if="wrapped.school_highlights?.earliest_ptk_name" class="bg-white/12 border border-white/15 rounded-2xl p-3.5 flex items-center gap-3">
              <span class="text-2xl">🌅</span>
              <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase text-amber-200 block">Rata-Rata Datang Paling Pagi</span>
                <span class="text-sm font-black truncate block">
                  {{ wrapped.school_highlights.earliest_ptk_name }}
                  <span class="font-mono font-semibold text-xs text-white/80">({{ wrapped.school_highlights.earliest_ptk_time }})</span>
                </span>
              </div>
            </div>

            <div v-if="wrapped.school_highlights?.top_journal_name" class="bg-white/12 border border-white/15 rounded-2xl p-3.5 flex items-center gap-3">
              <span class="text-2xl">🏆</span>
              <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase text-amber-200 block">Jurnal Terkirim Terbanyak</span>
                <span class="text-sm font-black truncate block">
                  {{ wrapped.school_highlights.top_journal_name }}
                  <span class="font-semibold text-xs text-white/80">({{ wrapped.school_highlights.top_journal_count }} hari)</span>
                </span>
              </div>
            </div>
          </div>

          <!-- Slide 5: Motivasi & Bagikan -->
          <div v-else class="text-center space-y-5">
            <div class="text-5xl">🌟</div>
            <span class="text-xs font-bold uppercase tracking-[0.2em] text-emerald-200 block">
              Pesan Penyemangat
            </span>
            <blockquote class="text-base sm:text-lg font-bold leading-relaxed text-white/95 italic bg-white/10 border border-white/15 rounded-2xl p-5">
              "{{ wrapped.motivation_quote }}"
            </blockquote>
            <div class="flex flex-col sm:flex-row items-center justify-center gap-2.5 pt-2">
              <button
                type="button"
                @click="shareWrapped"
                :disabled="sharing"
                class="w-full sm:w-auto px-5 py-2.5 rounded-2xl bg-amber-400 hover:bg-amber-300 text-slate-900 font-black text-xs shadow-lg transition cursor-pointer disabled:opacity-60"
              >
                {{ sharing ? 'Menyiapkan Kartu...' : '📤 Bagikan Wrapped' }}
              </button>
              <button
                type="button"
                @click="emit('close')"
                class="w-full sm:w-auto px-5 py-2.5 rounded-2xl bg-white/15 hover:bg-white/25 text-white font-bold text-xs transition cursor-pointer"
              >
                Tutup
              </button>
            </div>
          </div>
        </template>
      </div>

      <!-- Footer Navigation -->
      <div class="relative z-10 p-5 pt-2 flex items-center justify-between gap-2">
        <button
          type="button"
          :disabled="currentSlide === 0"
          @click="prevSlide"
          class="px-4 py-2 rounded-xl bg-white/10 hover:bg-white/20 disabled:opacity-30 text-xs font-bold transition cursor-pointer"
        >
          ← Sebelumnya
        </button>
        <span class="text-[11px] font-bold text-white/60">
          {{ currentSlide + 1 }} / {{ totalSlides }}
        </span>
        <button
          v-if="currentSlide < totalSlides - 1"
          type="button"
          @click="nextSlide"
          class="px-4 py-2 rounded-xl bg-white text-slate-900 hover:bg-emerald-50 text-xs font-black transition cursor-pointer"
        >
          Lanjut →
        </button>
        <button
          v-else
          type="button"
          @click="emit('close')"
          class="px-4 py-2 rounded-xl bg-emerald-400 text-slate-950 hover:bg-emerald-300 text-xs font-black transition cursor-pointer"
        >
          Selesai
        </button>
      </div>
    </div>
  </div>
</template>
