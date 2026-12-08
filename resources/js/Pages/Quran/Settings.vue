<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import QuranNav from './Components/QuranNav.vue';

defineOptions({ layout: AuthenticatedLayout });
import {
    CheckIcon,
    TrashIcon,
    ArrowUpTrayIcon,
    ArrowPathIcon,
    MinusIcon,
    PlusIcon,
} from '@heroicons/vue/24/outline';

const props = defineProps({
    unit: Object,
    eligibleUnits: Array,
    canManage: Boolean,
    isGlobalAdmin: Boolean,
    setting: Object,
    unitLogoUrl: String,
});

const cfg = props.setting?.ttd_config || {};

const form = useForm({
    unit_id: props.unit.id,
    school_name: props.setting?.school_name || props.unit.name,
    school_address: props.setting?.school_address || '',
    city_name: props.setting?.city_name || 'Kraksaan',
    kepala_sekolah: props.setting?.kepala_sekolah || '',
    kepala_tpq: props.setting?.kepala_tpq || '',
    kepala_tpq_title: props.setting?.kepala_tpq_title || `Kepala TPQ Ummi ${props.unit.name}`,
    lock_input_nilai: Boolean(props.setting?.lock_input_nilai),
    lock_cetak_rapor: Boolean(props.setting?.lock_cetak_rapor),
    allow_teacher_promote: props.setting?.allow_teacher_promote !== false,
    allow_teacher_self_plotting: props.setting?.allow_teacher_self_plotting !== false,
    report_date: props.setting?.report_date ? String(props.setting.report_date).slice(0, 10) : '',
    ttd_kepala_tpq_file: null,
    ttd_kepala_sekolah_file: null,
    remove_ttd_kepala_tpq: false,
    remove_ttd_kepala_sekolah: false,
    ttd_tpq_width: Number(cfg.tpq_width ?? 130),
    ttd_tpq_offset_x: Number(cfg.tpq_offset_x ?? 0),
    ttd_tpq_offset_y: Number(cfg.tpq_offset_y ?? 0),
    ttd_kepsek_width: Number(cfg.kepsek_width ?? 130),
    ttd_kepsek_offset_x: Number(cfg.kepsek_offset_x ?? 0),
    ttd_kepsek_offset_y: Number(cfg.kepsek_offset_y ?? 0),
});

const tpqPreview = ref(props.setting?.ttd_kepala_tpq_url || null);
const kepsekPreview = ref(props.setting?.ttd_kepala_sekolah_url || null);

const buildTrimmedPreview = (file, targetRef) => {
    const rawUrl = URL.createObjectURL(file);
    targetRef.value = rawUrl;

    if (!['image/png', 'image/webp'].includes(file.type)) return;

    const img = new Image();
    img.onload = () => {
        try {
            const w = img.naturalWidth;
            const h = img.naturalHeight;
            if (!w || !h) return;
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d');
            if (!ctx) return;
            ctx.drawImage(img, 0, 0);
            const { data } = ctx.getImageData(0, 0, w, h);
            let minX = w, minY = h, maxX = -1, maxY = -1;
            for (let y = 0; y < h; y++) {
                for (let x = 0; x < w; x++) {
                    if (data[(y * w + x) * 4 + 3] > 20) {
                        if (x < minX) minX = x;
                        if (x > maxX) maxX = x;
                        if (y < minY) minY = y;
                        if (y > maxY) maxY = y;
                    }
                }
            }
            if (maxX < minX || maxY < minY) return;
            const pad = 6;
            const cropX = Math.max(0, minX - pad);
            const cropY = Math.max(0, minY - pad);
            const cropW = Math.min(w - cropX, (maxX - minX + 1) + pad * 2);
            const cropH = Math.min(h - cropY, (maxY - minY + 1) + pad * 2);
            if (cropW >= w - 4 && cropH >= h - 4) return;
            const out = document.createElement('canvas');
            out.width = cropW;
            out.height = cropH;
            out.getContext('2d')?.drawImage(canvas, cropX, cropY, cropW, cropH, 0, 0, cropW, cropH);
            targetRef.value = out.toDataURL('image/png');
        } catch {
            // Keep raw object URL fallback
        }
    };
    img.src = rawUrl;
};

const onTpqFile = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    form.ttd_kepala_tpq_file = file;
    form.remove_ttd_kepala_tpq = false;
    buildTrimmedPreview(file, tpqPreview);
};

const onKepsekFile = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    form.ttd_kepala_sekolah_file = file;
    form.remove_ttd_kepala_sekolah = false;
    buildTrimmedPreview(file, kepsekPreview);
};

const clearTpq = () => {
    form.ttd_kepala_tpq_file = null;
    form.remove_ttd_kepala_tpq = true;
    tpqPreview.value = null;
};

const clearKepsek = () => {
    form.ttd_kepala_sekolah_file = null;
    form.remove_ttd_kepala_sekolah = true;
    kepsekPreview.value = null;
};

const clamp = (val, min, max) => Math.max(min, Math.min(max, Number(val) || 0));

const stepWidth = (who, delta) => {
    const key = who === 'tpq' ? 'ttd_tpq_width' : 'ttd_kepsek_width';
    form[key] = clamp(Number(form[key]) + delta, 40, 360);
};

const resetTtdLayout = (who) => {
    if (who === 'tpq') {
        form.ttd_tpq_width = 130;
        form.ttd_tpq_offset_x = 0;
        form.ttd_tpq_offset_y = 0;
    } else {
        form.ttd_kepsek_width = 130;
        form.ttd_kepsek_offset_x = 0;
        form.ttd_kepsek_offset_y = 0;
    }
};

// Exact 1:1 positioning math matching resources/views/quran/report_print.blade.php
const sigImgStyle = (width, offsetX, offsetY) => {
    const w = clamp(width, 40, 360);
    const x = clamp(offsetX, -120, 120);
    const y = clamp(offsetY, -120, 120);
    return {
        width: `${w}px`,
        height: 'auto',
        maxWidth: 'none',
        position: 'absolute',
        bottom: `${-6 - y}px`,
        left: '50%',
        marginLeft: `${-(w / 2) + x}px`,
        zIndex: 10,
    };
};

const submit = () => {
    form.post(route('quran.settings.update'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: (page) => {
            const updated = page.props?.setting;
            if (updated) {
                tpqPreview.value = updated.ttd_kepala_tpq_url || null;
                kepsekPreview.value = updated.ttd_kepala_sekolah_url || null;
            }
            form.ttd_kepala_tpq_file = null;
            form.ttd_kepala_sekolah_file = null;
        },
    });
};

const accessToggles = [
    {
        field: 'lock_input_nilai',
        title: 'Kunci Input Nilai',
        onDesc: 'Terkunci — Guru tidak dapat mengubah nilai.',
        offDesc: 'Terbuka — Guru dapat mengisi dan mengubah nilai.',
        dangerOn: true,
    },
    {
        field: 'lock_cetak_rapor',
        title: 'Kunci Cetak Rapor',
        onDesc: 'Terkunci — Hanya Koordinator & Admin yang dapat mencetak.',
        offDesc: 'Terbuka — Guru pengampu dapat mencetak rapor siswanya.',
        dangerOn: true,
    },
    {
        field: 'allow_teacher_promote',
        title: 'Izinkan Guru Menaikkan Jilid',
        onDesc: 'Aktif — Guru pengampu dapat mencatat kenaikan jilid muridnya.',
        offDesc: 'Nonaktif — Hanya Koordinator & Admin yang dapat menaikkan jilid.',
        dangerOn: false,
    },
    {
        field: 'allow_teacher_self_plotting',
        title: 'Izinkan Pengampu Plotting Mandiri',
        onDesc: 'Aktif — Pengampu dapat mencari & memplot siswa belum diplot ke kelompoknya sendiri (siswa kelompok lain tetap terlindungi).',
        offDesc: 'Terkunci — Hanya Koordinator & Admin yang dapat menambah atau mengeluarkan siswa dari kelompok.',
        dangerOn: false,
    },
];
</script>

<template>
    <div>
        <Head title="Pengaturan — Program Al-Qur'an" />

        <div class="max-w-4xl mx-auto py-1 sm:py-2 pb-36 md:pb-20 space-y-5">
            <QuranNav
                active-tab="settings"
                page-title="Pengaturan Rapor & Periode"
                :unit="unit"
                :eligible-units="eligibleUnits"
                :can-manage="canManage"
                :is-global-admin="isGlobalAdmin"
            >
                <!-- Desktop Header CTA (100% Preserved) -->
                <template #actions>
                    <button
                        type="submit"
                        form="quran-settings-form"
                        :disabled="form.processing"
                        class="h-8 px-3.5 rounded-lg text-xs font-medium text-white bg-[#00796B] hover:bg-[#00695C] disabled:opacity-50 shadow-[0_1px_2px_rgba(0,121,107,0.25)] transition-all active:scale-[0.98] inline-flex items-center gap-1.5"
                    >
                        <span v-if="form.processing" class="w-3.5 h-3.5 border-2 border-white/30 border-t-white rounded-full animate-spin" />
                        <CheckIcon v-else class="w-3.5 h-3.5 stroke-[2.5]" />
                        <span>{{ form.processing ? 'Menyimpan...' : 'Simpan Pengaturan' }}</span>
                    </button>
                </template>

                <!-- Mobile Header Save CTA -->
                <template #mobile-actions>
                    <button
                        type="submit"
                        form="quran-settings-form"
                        :disabled="form.processing"
                        class="h-9 px-3 rounded-xl text-xs font-semibold text-white bg-[#00796B] disabled:opacity-50 active:scale-95 transition-all inline-flex items-center gap-1 shadow-xs"
                    >
                        <CheckIcon class="w-4 h-4 stroke-[2.5]" />
                        <span>Simpan</span>
                    </button>
                </template>
            </QuranNav>

            <form id="quran-settings-form" @submit.prevent="submit" class="space-y-4 md:space-y-5">
                <!-- 1. Kontrol Periode & Hak Akses Guru -->
                <section class="bg-white rounded-2xl md:rounded-xl border border-slate-200/80 shadow-[0_1px_2px_rgba(15,23,42,0.03)] overflow-hidden">
                    <div class="px-4 md:px-5 py-3.5 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Kontrol Periode &amp; Akses Guru</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Kunci fitur guru setelah masa penilaian selesai. Koordinator &amp; Admin tetap memiliki akses penuh.</p>
                    </div>

                    <div class="divide-y divide-slate-100">
                        <div
                            v-for="item in accessToggles"
                            :key="item.field"
                            class="px-4 md:px-5 py-4 md:py-3.5 flex items-center justify-between gap-4"
                        >
                            <div class="min-w-0">
                                <div class="text-[13px] font-medium text-slate-900">{{ item.title }}</div>
                                <div class="text-xs text-slate-500 mt-0.5 leading-snug">
                                    {{ form[item.field] ? item.onDesc : item.offDesc }}
                                </div>
                            </div>

                            <button
                                type="button"
                                role="switch"
                                :aria-checked="form[item.field]"
                                @click="form[item.field] = !form[item.field]"
                                class="relative inline-flex h-6 w-11 md:h-5 md:w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-[cubic-bezier(0.16,1,0.3,1)] focus:outline-none focus:ring-2 focus:ring-[#00796B]/30 focus:ring-offset-1"
                                :class="form[item.field] ? (item.dangerOn ? 'bg-rose-600' : 'bg-[#00796B]') : 'bg-slate-200'"
                            >
                                <span
                                    class="pointer-events-none inline-block h-5 w-5 md:h-4 md:w-4 rounded-full bg-white shadow-xs transform transition-transform duration-200 ease-[cubic-bezier(0.16,1,0.3,1)]"
                                    :class="form[item.field] ? 'translate-x-5 md:translate-x-4' : 'translate-x-0'"
                                />
                            </button>
                        </div>
                    </div>
                </section>

                <!-- 2. Kop Rapor & Pejabat Penandatangan -->
                <section class="bg-white rounded-2xl md:rounded-xl border border-slate-200/80 shadow-[0_1px_2px_rgba(15,23,42,0.03)] overflow-hidden">
                    <div class="px-4 md:px-5 py-3.5 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Kop Rapor &amp; Identitas Penandatangan</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Informasi ini dicetak pada bagian header dan tanda tangan rapor F4.</p>
                    </div>

                    <div class="p-4 md:p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Nama Sekolah pada Kop Rapor <span class="text-rose-500">*</span></label>
                            <input v-model="form.school_name" required type="text" class="w-full h-10 md:h-9 rounded-xl md:rounded-lg border-slate-200 text-sm focus:border-[#00796B] focus:ring-2 focus:ring-[#00796B]/15" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Kota Tanggal Rapor</label>
                            <input v-model="form.city_name" type="text" placeholder="Kraksaan / Probolinggo" class="w-full h-10 md:h-9 rounded-xl md:rounded-lg border-slate-200 text-sm focus:border-[#00796B] focus:ring-2 focus:ring-[#00796B]/15" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-medium text-slate-700 mb-1">Alamat Sekolah</label>
                            <input v-model="form.school_address" type="text" class="w-full h-10 md:h-9 rounded-xl md:rounded-lg border-slate-200 text-sm focus:border-[#00796B] focus:ring-2 focus:ring-[#00796B]/15" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Jabatan Penandatangan TPQ / Ummi</label>
                            <input v-model="form.kepala_tpq_title" type="text" placeholder="Kepala TPQ Ummi SD Namira" class="w-full h-10 md:h-9 rounded-xl md:rounded-lg border-slate-200 text-sm focus:border-[#00796B] focus:ring-2 focus:ring-[#00796B]/15" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Nama Kepala TPQ / Koordinator Ummi</label>
                            <input v-model="form.kepala_tpq" type="text" placeholder="Nur Halimah" class="w-full h-10 md:h-9 rounded-xl md:rounded-lg border-slate-200 text-sm focus:border-[#00796B] focus:ring-2 focus:ring-[#00796B]/15" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Nama Kepala Sekolah</label>
                            <input v-model="form.kepala_sekolah" type="text" placeholder="Astutik, S.Pd.I" class="w-full h-10 md:h-9 rounded-xl md:rounded-lg border-slate-200 text-sm focus:border-[#00796B] focus:ring-2 focus:ring-[#00796B]/15" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Tanggal Cetak Rapor (Kosong = Hari Ini)</label>
                            <input v-model="form.report_date" type="date" class="w-full h-10 md:h-9 rounded-xl md:rounded-lg border-slate-200 text-sm tabular-nums focus:border-[#00796B] focus:ring-2 focus:ring-[#00796B]/15" />
                        </div>
                    </div>
                </section>

                <!-- 3. Tanda Tangan Digital + Live Preview -->
                <section class="bg-white rounded-2xl md:rounded-xl border border-slate-200/80 shadow-[0_1px_2px_rgba(15,23,42,0.03)] overflow-hidden">
                    <div class="px-4 md:px-5 py-3.5 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Tanda Tangan Digital</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Unggah gambar PNG transparan (pinggiran kosong otomatis dipangkas) lalu atur besar dan posisinya — pratinjau memakai skala 1:1 sesuai hasil cetak F4.</p>
                    </div>

                    <div class="p-4 md:p-5 grid grid-cols-1 md:grid-cols-2 gap-4 md:gap-5">
                        <!-- TTD Kepala TPQ -->
                        <div class="rounded-xl border border-slate-200/80 bg-slate-50/50 p-4 space-y-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-slate-800">TTD Kepala TPQ / Koordinator</span>
                                <div class="flex items-center gap-1.5">
                                    <label class="h-8 md:h-7 px-3 md:px-2.5 rounded-lg bg-white border border-slate-200 text-[11px] font-medium text-slate-700 hover:bg-slate-50 cursor-pointer inline-flex items-center gap-1 transition-colors">
                                        <ArrowUpTrayIcon class="w-3.5 h-3.5 text-slate-400" />
                                        <span>Unggah</span>
                                        <input type="file" @change="onTpqFile" accept="image/png,image/jpeg,image/webp" class="sr-only" />
                                    </label>
                                    <button v-if="tpqPreview" type="button" @click="clearTpq" title="Hapus TTD" class="h-8 md:h-7 px-2 rounded-lg text-[11px] font-medium text-rose-600 hover:bg-rose-50 inline-flex items-center gap-1 transition-colors">
                                        <TrashIcon class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>

                            <div class="bg-white rounded-lg border border-slate-200/90 px-4 py-5 text-center text-xs relative overflow-hidden">
                                <p class="text-slate-600 relative z-20">Mengetahui,</p>
                                <p class="text-slate-800 font-medium relative z-20">{{ form.kepala_tpq_title }}</p>
                                <div class="h-16 relative">
                                    <img
                                        v-if="tpqPreview"
                                        :src="tpqPreview"
                                        alt="Pratinjau TTD Kepala TPQ"
                                        :style="sigImgStyle(form.ttd_tpq_width, form.ttd_tpq_offset_x, form.ttd_tpq_offset_y)"
                                        class="pointer-events-none select-none max-w-none"
                                    />
                                    <span v-else class="absolute inset-0 flex items-center justify-center text-[11px] italic text-slate-300">Belum ada TTD</span>
                                </div>
                                <div class="font-bold text-slate-900 border-t border-slate-800 pt-1 w-[185px] mx-auto relative z-20">{{ form.kepala_tpq || '........................' }}</div>
                            </div>

                            <!-- Ukuran TTD (Prominent) -->
                            <div class="rounded-lg bg-white border border-slate-200/80 p-3 space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="text-xs font-semibold text-slate-700">Ukuran TTD</label>
                                    <div class="flex items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded-md bg-teal-50 text-[#00796B] border border-teal-200/70 text-[11px] font-bold tabular-nums">{{ form.ttd_tpq_width }} px</span>
                                        <button
                                            type="button"
                                            @click="resetTtdLayout('tpq')"
                                            class="h-6 px-2 rounded-md text-[11px] font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-100 inline-flex items-center gap-1 transition-colors"
                                            title="Reset ukuran & posisi"
                                        >
                                            <ArrowPathIcon class="w-3 h-3" />
                                            <span>Reset</span>
                                        </button>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="stepWidth('tpq', -10)"
                                        class="w-7 h-7 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 flex items-center justify-center shrink-0 active:scale-95 transition-all"
                                        title="Perkecil TTD"
                                    >
                                        <MinusIcon class="w-3.5 h-3.5" />
                                    </button>
                                    <input
                                        v-model.number="form.ttd_tpq_width"
                                        type="range"
                                        min="40"
                                        max="360"
                                        step="2"
                                        class="w-full accent-[#00796B] cursor-pointer"
                                    />
                                    <button
                                        type="button"
                                        @click="stepWidth('tpq', 10)"
                                        class="w-7 h-7 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 flex items-center justify-center shrink-0 active:scale-95 transition-all"
                                        title="Perbesar TTD"
                                    >
                                        <PlusIcon class="w-3.5 h-3.5" />
                                    </button>
                                </div>

                                <div class="grid grid-cols-2 gap-3 pt-1 border-t border-slate-100 text-[11px] text-slate-500 tabular-nums">
                                    <div>
                                        <div class="flex justify-between mb-1">
                                            <span>Geser Kiri / Kanan</span>
                                            <span class="font-semibold text-slate-700">{{ form.ttd_tpq_offset_x }}px</span>
                                        </div>
                                        <input v-model.number="form.ttd_tpq_offset_x" type="range" min="-120" max="120" class="w-full accent-[#00796B] cursor-pointer" />
                                    </div>
                                    <div>
                                        <div class="flex justify-between mb-1">
                                            <span>Geser Atas / Bawah</span>
                                            <span class="font-semibold text-slate-700">{{ form.ttd_tpq_offset_y }}px</span>
                                        </div>
                                        <input v-model.number="form.ttd_tpq_offset_y" type="range" min="-120" max="120" class="w-full accent-[#00796B] cursor-pointer" />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TTD Kepala Sekolah -->
                        <div class="rounded-xl border border-slate-200/80 bg-slate-50/50 p-4 space-y-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-slate-800">TTD Kepala Sekolah</span>
                                <div class="flex items-center gap-1.5">
                                    <label class="h-8 md:h-7 px-3 md:px-2.5 rounded-lg bg-white border border-slate-200 text-[11px] font-medium text-slate-700 hover:bg-slate-50 cursor-pointer inline-flex items-center gap-1 transition-colors">
                                        <ArrowUpTrayIcon class="w-3.5 h-3.5 text-slate-400" />
                                        <span>Unggah</span>
                                        <input type="file" @change="onKepsekFile" accept="image/png,image/jpeg,image/webp" class="sr-only" />
                                    </label>
                                    <button v-if="kepsekPreview" type="button" @click="clearKepsek" title="Hapus TTD" class="h-8 md:h-7 px-2 rounded-lg text-[11px] font-medium text-rose-600 hover:bg-rose-50 inline-flex items-center gap-1 transition-colors">
                                        <TrashIcon class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>

                            <div class="bg-white rounded-lg border border-slate-200/90 px-4 py-5 text-center text-xs relative overflow-hidden">
                                <p class="text-slate-600 relative z-20">Mengetahui,</p>
                                <p class="text-slate-800 font-medium relative z-20">Kepala Sekolah</p>
                                <div class="h-16 relative">
                                    <img
                                        v-if="kepsekPreview"
                                        :src="kepsekPreview"
                                        alt="Pratinjau TTD Kepala Sekolah"
                                        :style="sigImgStyle(form.ttd_kepsek_width, form.ttd_kepsek_offset_x, form.ttd_kepsek_offset_y)"
                                        class="pointer-events-none select-none max-w-none"
                                    />
                                    <span v-else class="absolute inset-0 flex items-center justify-center text-[11px] italic text-slate-300">Belum ada TTD</span>
                                </div>
                                <div class="font-bold text-slate-900 border-t border-slate-800 pt-1 w-[185px] mx-auto relative z-20">{{ form.kepala_sekolah || '........................' }}</div>
                            </div>

                            <!-- Ukuran TTD (Prominent) -->
                            <div class="rounded-lg bg-white border border-slate-200/80 p-3 space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="text-xs font-semibold text-slate-700">Ukuran TTD</label>
                                    <div class="flex items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded-md bg-teal-50 text-[#00796B] border border-teal-200/70 text-[11px] font-bold tabular-nums">{{ form.ttd_kepsek_width }} px</span>
                                        <button
                                            type="button"
                                            @click="resetTtdLayout('kepsek')"
                                            class="h-6 px-2 rounded-md text-[11px] font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-100 inline-flex items-center gap-1 transition-colors"
                                            title="Reset ukuran & posisi"
                                        >
                                            <ArrowPathIcon class="w-3 h-3" />
                                            <span>Reset</span>
                                        </button>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="stepWidth('kepsek', -10)"
                                        class="w-7 h-7 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 flex items-center justify-center shrink-0 active:scale-95 transition-all"
                                        title="Perkecil TTD"
                                    >
                                        <MinusIcon class="w-3.5 h-3.5" />
                                    </button>
                                    <input
                                        v-model.number="form.ttd_kepsek_width"
                                        type="range"
                                        min="40"
                                        max="360"
                                        step="2"
                                        class="w-full accent-[#00796B] cursor-pointer"
                                    />
                                    <button
                                        type="button"
                                        @click="stepWidth('kepsek', 10)"
                                        class="w-7 h-7 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 flex items-center justify-center shrink-0 active:scale-95 transition-all"
                                        title="Perbesar TTD"
                                    >
                                        <PlusIcon class="w-3.5 h-3.5" />
                                    </button>
                                </div>

                                <div class="grid grid-cols-2 gap-3 pt-1 border-t border-slate-100 text-[11px] text-slate-500 tabular-nums">
                                    <div>
                                        <div class="flex justify-between mb-1">
                                            <span>Geser Kiri / Kanan</span>
                                            <span class="font-semibold text-slate-700">{{ form.ttd_kepsek_offset_x }}px</span>
                                        </div>
                                        <input v-model.number="form.ttd_kepsek_offset_x" type="range" min="-120" max="120" class="w-full accent-[#00796B] cursor-pointer" />
                                    </div>
                                    <div>
                                        <div class="flex justify-between mb-1">
                                            <span>Geser Atas / Bawah</span>
                                            <span class="font-semibold text-slate-700">{{ form.ttd_kepsek_offset_y }}px</span>
                                        </div>
                                        <input v-model.number="form.ttd_kepsek_offset_y" type="range" min="-120" max="120" class="w-full accent-[#00796B] cursor-pointer" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full md:w-auto h-11 md:h-9 px-5 rounded-xl md:rounded-lg bg-[#00796B] hover:bg-[#00695C] text-white text-xs font-semibold md:font-medium shadow-[0_1px_2px_rgba(0,121,107,0.25)] disabled:opacity-50 transition-all active:scale-[0.98] inline-flex items-center justify-center gap-1.5"
                    >
                        <span v-if="form.processing" class="w-3.5 h-3.5 border-2 border-white/30 border-t-white rounded-full animate-spin" />
                        <CheckIcon v-else class="w-4 h-4 stroke-[2.5]" />
                        <span>{{ form.processing ? 'Menyimpan...' : 'Simpan Pengaturan' }}</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Mobile Floating Unsaved Settings Bar -->
        <Teleport to="body">
            <Transition name="q-float">
                <div
                    v-if="form.isDirty"
                    class="md:hidden fixed bottom-[94px] inset-x-3 z-[90] flex justify-center pointer-events-none"
                >
                    <div class="pointer-events-auto flex items-center gap-2.5 px-3.5 py-2.5 rounded-2xl bg-slate-900 text-white shadow-xl shadow-slate-900/30 border border-slate-700/80 w-full max-w-md">
                        <span class="w-2 h-2 rounded-full bg-amber-400 shrink-0" />
                        <span class="text-xs font-medium text-slate-100 flex-1">Pengaturan belum disimpan</span>
                        <button
                            type="submit"
                            form="quran-settings-form"
                            :disabled="form.processing"
                            class="h-8 px-3.5 rounded-lg text-xs font-semibold bg-[#00796B] text-white active:scale-95 transition-all"
                        >
                            {{ form.processing ? 'Menyimpan...' : 'Simpan' }}
                        </button>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<style scoped>
.q-float-enter-active {
    transition: opacity 220ms cubic-bezier(0.16, 1, 0.3, 1), transform 240ms cubic-bezier(0.16, 1, 0.3, 1);
}
.q-float-leave-active {
    transition: opacity 150ms ease-in, transform 150ms ease-in;
}
.q-float-enter-from,
.q-float-leave-to {
    opacity: 0;
    transform: translateY(16px);
}
</style>
