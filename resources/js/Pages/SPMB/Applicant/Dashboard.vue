<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { 
    AcademicCapIcon, 
    CheckCircleIcon, 
    ClockIcon, 
    CalendarDaysIcon, 
    ArrowDownTrayIcon,
    CheckBadgeIcon,
    ExclamationTriangleIcon,
    CreditCardIcon,
    ArrowRightOnRectangleIcon,
    UserIcon,
    MapPinIcon,
    PhoneIcon,
    DocumentTextIcon,
    PencilSquareIcon,
    PhotoIcon,
    XMarkIcon
} from '@heroicons/vue/24/outline';

import { compressImageFile } from '@/Utils/imageCompressor';
import { toDateInputValue, formatIndonesianDate } from '@/Utils/dateHelper';

const props = defineProps({
    applicant: Object,
    siblings: {
        type: Array,
        default: () => [],
    },
    setting: Object,
    isAnnouncementReleased: {
        type: Boolean,
        default: false,
    },
    isFutureInden: {
        type: Boolean,
        default: false,
    },
    sdKraksaanFeeGuide: {
        type: Object,
        default: null,
    },
});

const isSameSelectionDay = computed(() => {
    if (props.isFutureInden) return false;
    const d1 = toDateInputValue(props.applicant?.observation_date) || toDateInputValue(props.setting?.selection_date);
    const d2 = toDateInputValue(props.applicant?.psychotest_date) || d1;
    return Boolean(d1 && d2 && d1 === d2);
});

const applicantAcademicYear = computed(() => props.applicant?.academic_year || props.setting?.academic_year || '2027/2028');
const isWithdrawn = computed(() => props.applicant?.status === 'withdrawn');
const isInactive = computed(() => ['withdrawn', 'cancelled'].includes(props.applicant?.status));

const isTkKb = computed(() => {
    const unitName = (props.applicant?.unit?.name || '').toLowerCase();
    const unitCode = (props.applicant?.unit?.code || '').toUpperCase();
    return ['TK-KRA', 'TK-DRI', 'KB-KRA', 'KB-DRI', 'TK', 'KB'].includes(unitCode)
        || unitName.includes('tk ')
        || unitName.includes('kb ');
});

const normalizeCategoryValue = (cat) => {
    if (cat === 'external_umum' || cat === 'external' || !cat) {
        return 'eksternal_umum';
    }
    return cat;
};

const panitiaWaLink = computed(() => {
    const raw = String(props.setting?.contact_whatsapp || '6282332922521').replace(/[^0-9]/g, '');
    let intl = raw || '6282332922521';
    if (intl.startsWith('0')) {
        intl = '62' + intl.slice(1);
    } else if (!intl.startsWith('62')) {
        intl = '62' + intl;
    }
    const msg = `Assalamu'alaikum Panitia SPMB ${unitDisplayName.value}, saya orang tua dari ${props.applicant?.full_name || ''} (Reg: ${props.applicant?.registration_number || ''})`;
    return `https://wa.me/${intl}?text=${encodeURIComponent(msg)}`;
});

const isSmp = computed(() => {
    const unitName = (props.applicant?.unit?.name || '').toLowerCase();
    const unitCode = props.applicant?.unit?.code || '';
    return unitCode === 'SMP' || unitName.includes('smp');
});

const dpPercentage = computed(() => Number(props.setting?.min_down_payment_percentage ?? 60));
const isFullPaymentOnly = computed(() => dpPercentage.value >= 100);
const isFreeAdmission = computed(() => {
    const fee = props.applicant?.total_admission_fee;
    return fee !== null && fee !== undefined && fee !== '' && Number(fee) <= 0;
});
const isReceiptAvailable = computed(() => (
    props.isAnnouncementReleased
    && (
        ['partial_paid', 'fully_paid', 'enrolled'].includes(props.applicant?.status)
        || !!props.applicant?.admission_payment_verified_at
        || !!props.applicant?.settlement_payment_verified_at
    )
));
const hasPendingProofUpload = computed(() => (
    !isReceiptAvailable.value
    && !isFreeAdmission.value
    && !!(props.applicant?.re_registration_payment_proof || props.applicant?.settlement_payment_proof)
));

const unitDisplayName = computed(() => {
    const code = (props.applicant?.unit?.code || '').toUpperCase();
    if (code === 'SD') {
        return 'SD Namira Kraksaan';
    }
    if (code === 'SD-02') {
        return 'SD Namira Kota Probolinggo';
    }
    if (props.applicant?.unit?.name) {
        return props.applicant.unit.name;
    }
    return isSmp.value ? 'SMP Namira Kota Probolinggo' : 'SD Namira Kraksaan';
});

const formatDate = (dateStr) => {
    if (!dateStr) return null;
    return formatIndonesianDate(dateStr, { dateStyle: 'full' }) || String(dateStr);
};

const uploadForm = useForm({
    payment_proof: null,
    payment_type: 'termin_1',
});

const handleUploadProof = async (e, type = 'termin_1') => {
    const file = e.target.files[0];
    if (!file) return;

    let uploadFile = file;
    if (file.type && file.type.startsWith('image/')) {
        try {
            uploadFile = await compressImageFile(file, 1280, 0.75);
        } catch (err) {
            console.error('Kompresi bukti daftar ulang gagal:', err);
        }
    }

    uploadForm.payment_proof = uploadFile;
    uploadForm.payment_type = type;
    uploadForm.post(route('spmb.applicant.upload-proof', props.applicant.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (isFullPaymentOnly.value) {
                alert('Bukti transfer pembayaran daftar ulang (100%) berhasil diunggah.');
            } else {
                alert(type === 'termin_2' ? 'Bukti transfer pelunasan berhasil diunggah.' : 'Bukti transfer daftar ulang Termin 1 berhasil diunggah.');
            }
        }
    });
};

const formatRupiah = (amount) => {
    if (!amount) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount);
};

// Self-service Edit Biodata & Pas Foto
const showEditModal = ref(false);
const editForm = useForm({
    full_name: props.applicant.full_name || '',
    nickname: props.applicant.nickname || '',
    gender: props.applicant.gender || 'L',
    nik: props.applicant.nik || '',
    nisn: props.applicant.nisn || '',
    birth_place: props.applicant.birth_place || '',
    birth_date: toDateInputValue(props.applicant.birth_date),
    religion: props.applicant.religion || 'Islam',
    child_order: props.applicant.child_order || 1,
    total_siblings: props.applicant.total_siblings || 1,
    category: normalizeCategoryValue(props.applicant.category),
    previous_school: props.applicant.previous_school || '',
    special_notes: props.applicant.special_notes || '',
    father_name: props.applicant.father_name || '',
    father_nik: props.applicant.father_nik || '',
    father_phone: props.applicant.father_phone || '',
    father_job: props.applicant.father_job || '',
    father_education: props.applicant.father_education || '',
    mother_name: props.applicant.mother_name || '',
    mother_nik: props.applicant.mother_nik || '',
    mother_phone: props.applicant.mother_phone || '',
    mother_job: props.applicant.mother_job || '',
    mother_education: props.applicant.mother_education || '',
    parent_phone: props.applicant.parent_phone || '',
    address: props.applicant.address || '',
    rt: props.applicant.rt || '',
    rw: props.applicant.rw || '',
    village: props.applicant.village || '',
    district: props.applicant.district || '',
    city: props.applicant.city || '',
    postal_code: props.applicant.postal_code || '',
    photo: null,
});

const openEditModal = () => {
    editForm.full_name = props.applicant.full_name || '';
    editForm.nickname = props.applicant.nickname || '';
    editForm.gender = props.applicant.gender || 'L';
    editForm.nik = props.applicant.nik || '';
    editForm.nisn = props.applicant.nisn || '';
    editForm.birth_place = props.applicant.birth_place || '';
    editForm.birth_date = toDateInputValue(props.applicant.birth_date);
    editForm.religion = props.applicant.religion || 'Islam';
    editForm.child_order = props.applicant.child_order || 1;
    editForm.total_siblings = props.applicant.total_siblings || 1;
    editForm.category = normalizeCategoryValue(props.applicant.category);
    editForm.previous_school = props.applicant.previous_school || '';
    editForm.special_notes = props.applicant.special_notes || '';
    editForm.father_name = props.applicant.father_name || '';
    editForm.father_nik = props.applicant.father_nik || '';
    editForm.father_phone = props.applicant.father_phone || '';
    editForm.father_job = props.applicant.father_job || '';
    editForm.father_education = props.applicant.father_education || '';
    editForm.mother_name = props.applicant.mother_name || '';
    editForm.mother_nik = props.applicant.mother_nik || '';
    editForm.mother_phone = props.applicant.mother_phone || '';
    editForm.mother_job = props.applicant.mother_job || '';
    editForm.mother_education = props.applicant.mother_education || '';
    editForm.parent_phone = props.applicant.parent_phone || '';
    editForm.address = props.applicant.address || '';
    editForm.rt = props.applicant.rt || '';
    editForm.rw = props.applicant.rw || '';
    editForm.village = props.applicant.village || '';
    editForm.district = props.applicant.district || '';
    editForm.city = props.applicant.city || '';
    editForm.postal_code = props.applicant.postal_code || '';
    editForm.photo = null;
    editForm.clearErrors();
    showEditModal.value = true;
};

const handlePhotoSelect = async (e) => {
    const file = e.target.files[0];
    if (!file) return;
    let uploadFile = file;
    if (file.type && file.type.startsWith('image/')) {
        try {
            uploadFile = await compressImageFile(file, 900, 0.8);
        } catch (err) {
            console.error('Kompresi foto gagal:', err);
        }
    }
    editForm.photo = uploadFile;
};

const submitEditProfile = () => {
    if (!editForm.father_name && !editForm.mother_name) {
        alert('Mohon isi setidaknya salah satu nama orang tua (Ayah atau Ibu).');
        return;
    }
    editForm.post(route('spmb.applicant.update-profile', props.applicant.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            showEditModal.value = false;
            editForm.photo = null;
        },
    });
};

// Ganti Bukti Transfer Biaya Formulir Awal (Sebelum diverifikasi Admin)
const regProofForm = useForm({
    registration_payment_proof: null,
});

const handleReplaceRegistrationProof = async (e) => {
    const file = e.target.files[0];
    if (!file) return;

    let uploadFile = file;
    if (file.type && file.type.startsWith('image/')) {
        try {
            uploadFile = await compressImageFile(file, 1280, 0.75);
        } catch (err) {
            console.error('Kompresi bukti pendaftaran gagal:', err);
        }
    }

    regProofForm.registration_payment_proof = uploadFile;
    regProofForm.post(route('spmb.applicant.upload-registration-proof', props.applicant.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            alert('Bukti transfer biaya pendaftaran berhasil diperbarui.');
        },
    });
};

// Unggah Fleksibel Berkas Persyaratan (Pas Foto, KK, Akta, KTP)
const uploadingDocType = ref(null);
const docUploadForm = useForm({
    doc_type: '',
    file: null,
});

const handleSupportingDocUpload = async (e, docType) => {
    const file = e.target.files[0];
    if (!file) return;

    uploadingDocType.value = docType;
    let uploadFile = file;
    if (file.type && file.type.startsWith('image/')) {
        try {
            uploadFile = await compressImageFile(file, docType === 'photo' ? 900 : 1280, 0.8);
        } catch (err) {
            console.error(`Kompresi berkas ${docType} gagal:`, err);
        }
    }

    docUploadForm.doc_type = docType;
    docUploadForm.file = uploadFile;
    docUploadForm.post(route('spmb.applicant.upload-document', props.applicant.id), {
        preserveScroll: true,
        forceFormData: true,
        onFinish: () => {
            uploadingDocType.value = null;
            e.target.value = '';
        },
    });
};

const supportingDocsCompletedCount = computed(() => {
    let count = 0;
    if (props.applicant?.photo_url) count++;
    if (props.applicant?.family_card_url) count++;
    if (props.applicant?.birth_cert_url) count++;
    if (props.applicant?.parent_id_card_url) count++;
    return count;
});
</script>

<template>
    <Head :title="`Portal Calon Siswa - SPMB ${unitDisplayName}`" />

    <div class="min-h-screen bg-slate-50 font-sans text-slate-900 flex flex-col justify-between selection:bg-emerald-100 selection:text-emerald-900">
        
        <!-- Top Institutional App Bar -->
        <header class="bg-white border-b border-slate-200 sticky top-0 z-30 shadow-xs">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 py-3 flex items-center justify-between">
                <div class="flex items-center gap-2.5 sm:gap-3">
                    <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-white border border-slate-200 p-1 flex items-center justify-center shrink-0 shadow-xs">
                        <img 
                            :src="isSmp ? '/images/landing/logo-smp.webp' : (isTkKb ? '/images/landing/logo-tk.webp' : '/images/landing/logo-sd.webp')" 
                            :alt="`Logo ${unitDisplayName}`" 
                            class="w-full h-full object-contain"
                            :onerror="`this.onerror=null; this.src='${isSmp ? '/images/landing/logo-smp.png' : (isTkKb ? '/images/landing/logo-tk.png' : '/images/landing/logo-sd.png')}';`"
                        />
                    </div>
                    <div>
                        <span class="text-[9px] sm:text-[10px] text-slate-500 font-bold uppercase tracking-wider block">Portal Calon Siswa SPMB</span>
                        <h1 class="text-xs sm:text-sm font-black text-slate-900 leading-tight uppercase">{{ unitDisplayName }}</h1>
                    </div>
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    <a 
                        :href="panitiaWaLink"
                        target="_blank"
                        class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold transition border border-emerald-200"
                    >
                        <PhoneIcon class="w-3.5 h-3.5 text-emerald-700" />
                        <span>Bantuan Panitia</span>
                    </a>

                    <Link 
                        :href="route('logout')" 
                        method="post" 
                        as="button"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-rose-50 hover:text-rose-700 border border-slate-200 text-slate-700 text-xs font-bold transition"
                    >
                        <ArrowRightOnRectangleIcon class="w-3.5 h-3.5" />
                        <span>Keluar</span>
                    </Link>
                </div>
            </div>
        </header>

        <!-- Main Portal Container -->
        <main class="max-w-6xl mx-auto w-full px-4 sm:px-6 py-6 sm:py-8 flex-1 space-y-5 sm:space-y-6">
            
            <!-- Multi-Child / Sibling Switcher (For Twins or Multiple Registered Children) -->
            <div v-if="siblings && siblings.length > 1" class="bg-white border border-emerald-200 rounded-2xl p-3.5 sm:p-4 shadow-2xs flex flex-wrap items-center gap-2">
                <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider mr-1">Pilih Data Ananda:</span>
                <a
                    v-for="sib in siblings"
                    :key="sib.id"
                    :href="route('spmb.applicant.dashboard', { applicant_id: sib.id })"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold transition border"
                    :class="sib.id === applicant.id
                        ? 'bg-[#064e3b] text-white border-[#064e3b] shadow-2xs'
                        : 'bg-slate-50 hover:bg-emerald-50 text-slate-700 border-slate-200'"
                >
                    {{ sib.full_name }} ({{ sib.unit_name }} &bull; TA {{ sib.academic_year }})
                </a>
            </div>

            <!-- Flash Messages -->
            <div v-if="$page.props.flash?.success" class="p-4 rounded-2xl bg-emerald-50 border border-emerald-300 text-xs text-emerald-900 font-semibold">
                {{ $page.props.flash.success }}
            </div>
            <div v-if="$page.props.flash?.error" class="p-4 rounded-2xl bg-rose-50 border border-rose-300 text-xs text-rose-900 font-semibold">
                {{ $page.props.flash.error }}
            </div>

            <!-- Future Academic Year Inden Notice Banner -->
            <div v-if="isFutureInden" class="bg-gradient-to-r from-purple-50 to-indigo-50 border border-purple-200 rounded-2xl p-4 sm:p-5 shadow-xs flex items-start gap-3.5 sm:gap-4">
                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center shrink-0">
                    <CalendarDaysIcon class="w-5 h-5" />
                </div>
                <div>
                    <h3 class="text-xs sm:text-sm font-bold text-purple-950">Pendaftaran Jalur Inden Tahun Ajaran {{ applicantAcademicYear }}</h3>
                    <p class="text-[11px] sm:text-xs text-purple-900/85 mt-1 leading-relaxed">
                        Terima kasih telah memesan kursi lebih awal untuk <strong>{{ unitDisplayName }} TA {{ applicantAcademicYear }}</strong>. Data ananda telah tercatat dalam daftar prioritas Inden. Jadwal observasi, seleksi, dan pengumuman resmi untuk TA {{ applicantAcademicYear }} akan diinformasikan oleh panitia menjelang periode penerimaan tahun tersebut.
                    </p>
                </div>
            </div>

            <!-- Announcement Gating Banner (For Current Active Intake Year) -->
            <div v-else-if="!isAnnouncementReleased" class="bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-2xl p-4 sm:p-5 shadow-xs flex items-start gap-3.5 sm:gap-4">
                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center shrink-0">
                    <ClockIcon class="w-5 h-5" />
                </div>
                <div>
                    <h3 class="text-xs sm:text-sm font-bold text-blue-950">Tahap Seleksi & Observasi Sedang Berlangsung</h3>
                    <p class="text-[11px] sm:text-xs text-blue-800/80 mt-1 leading-relaxed">
                        Pengumuman hasil seleksi dan observasi penerimaan dijadwalkan pada 
                        <strong class="font-bold text-blue-950">{{ setting?.announcement_date ? formatDate(setting.announcement_date) : 'Sesuai Jadwal Panitia' }}</strong>. 
                        Silakan unduh Kartu Peserta di bawah dan hadir tepat waktu mengikuti kegiatan tatap muka di sekolah.
                    </p>
                </div>
            </div>

            <!-- Applicant Profile Card -->
            <div class="bg-white border border-slate-200 rounded-2xl p-4 sm:p-7 shadow-xs">
                <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-5 sm:gap-6">
                    <div class="flex items-start sm:items-center gap-3.5 sm:gap-4">
                        <!-- Pas Foto 3x4 -->
                        <div class="w-16 h-20 sm:w-20 sm:h-24 rounded-xl bg-slate-100 border border-slate-300 overflow-hidden shrink-0 shadow-xs">
                            <img v-if="applicant.photo_url" :src="applicant.photo_url" class="w-full h-full object-cover" alt="Pas Foto">
                            <div v-else class="w-full h-full flex items-center justify-center text-slate-400 text-xs font-bold">3x4</div>
                        </div>

                        <div>
                            <div class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[11px] font-bold mb-1">
                                <span class="font-mono">{{ applicant.registration_number }}</span>
                            </div>
                            <h2 class="text-lg sm:text-2xl font-black text-slate-900 leading-tight">
                                {{ applicant.full_name }}
                            </h2>
                            <p class="text-xs text-slate-600 mt-1">
                                Asal Sekolah: <strong>{{ applicant.previous_school || '-' }}</strong> 
                                ({{ applicant.category_label || (['internal_tk', 'internal_sd', 'internal'].includes(applicant.category) ? (isSmp ? 'Alumni SD Namira' : 'Alumni TK Namira') : 'Pendaftar Umum') }})
                            </p>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Orang Tua: {{ applicant.father_name || applicant.mother_name }} | No. WA: {{ applicant.parent_phone }}
                            </p>
                            <div v-if="applicant.status !== 'enrolled' && !isInactive" class="mt-2.5 flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    @click="openEditModal"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-[11px] font-bold transition"
                                >
                                    <PencilSquareIcon class="w-3.5 h-3.5 text-emerald-700" />
                                    <span>Edit Biodata & Pas Foto</span>
                                </button>

                                <label
                                    v-if="!applicant.registration_payment_verified_at"
                                    class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-200 text-[11px] font-bold transition"
                                >
                                    <DocumentTextIcon class="w-3.5 h-3.5 text-amber-700" />
                                    <span>{{ regProofForm.processing ? 'Mengunggah...' : 'Ganti Bukti Bayar Formulir' }}</span>
                                    <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" @change="handleReplaceRegistrationProof">
                                </label>
                                <a
                                    v-if="applicant.registration_payment_proof_url && !applicant.registration_payment_verified_at"
                                    :href="applicant.registration_payment_proof_url"
                                    target="_blank"
                                    class="text-[11px] font-bold text-slate-500 hover:text-emerald-700 underline"
                                >
                                    Lihat Bukti Saat Ini
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Status Highlight -->
                    <div
                        class="rounded-xl p-3.5 sm:p-4 text-left sm:text-right shrink-0 w-full sm:w-auto sm:min-w-[200px] border"
                        :class="isWithdrawn ? 'bg-orange-50 border-orange-200' : 'bg-slate-50 border-slate-200'"
                    >
                        <span class="text-[10px] sm:text-[11px] font-semibold text-slate-500 block uppercase">Status Pendaftaran:</span>
                        <strong
                            class="text-sm font-extrabold block mt-0.5"
                            :class="isWithdrawn ? 'text-orange-700' : 'text-emerald-700'"
                        >
                            {{ !isAnnouncementReleased && ['accepted', 'reserve', 'rejected'].includes(applicant.status) ? 'Menunggu Pengumuman' : applicant.status_label }}
                        </strong>
                        <span class="text-[10px] text-slate-500 font-semibold block mt-1">
                            {{ applicant.is_inden ? 'Jalur Inden' : 'Jalur Umum' }} &bull; TA {{ applicantAcademicYear }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Withdrawal Notice Banner -->
            <div
                v-if="isWithdrawn"
                class="bg-orange-50/90 border border-orange-200 rounded-2xl p-5 sm:p-6 shadow-xs space-y-3"
            >
                <div class="flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-xl bg-orange-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                        <ExclamationTriangleIcon class="w-5 h-5" />
                    </div>
                    <div class="space-y-1.5 text-xs text-orange-950">
                        <h3 class="text-sm sm:text-base font-black text-orange-950">
                            Status Pendaftaran: Mengundurkan Diri
                        </h3>
                        <p class="leading-relaxed">
                            Pendaftaran Ananda <strong>{{ applicant.full_name }}</strong> pada <strong>{{ unitDisplayName }}</strong> (TA {{ applicantAcademicYear }}) telah dicatat mengundurkan diri
                            <span v-if="applicant.withdrawn_at"> pada <strong>{{ formatIndonesianDate(applicant.withdrawn_at) }}</strong></span>.
                        </p>
                        <p v-if="applicant.withdrawal_reason" class="font-semibold text-orange-900">
                            Alasan: {{ applicant.withdrawal_reason }}
                        </p>
                        <p class="text-[11px] text-orange-900/80 leading-relaxed">
                            Sesuai ketentuan SPMB, biaya pendaftaran yang telah dibayarkan tidak dapat dikembalikan (<em>non-refundable</em>) dan bukti pembayaran tetap tersimpan sebagai arsip. Apabila terdapat kekeliruan atau Ayah/Bunda ingin mengaktifkan kembali pendaftaran, silakan menghubungi Panitia SPMB.
                        </p>
                        <div class="pt-1 flex flex-wrap items-center gap-2.5">
                            <a
                                v-if="applicant.registration_payment_proof_url"
                                :href="applicant.registration_payment_proof_url"
                                target="_blank"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white hover:bg-orange-100 text-orange-900 border border-orange-300 text-[11px] font-bold transition"
                            >
                                <DocumentTextIcon class="w-3.5 h-3.5" />
                                <span>Lihat Arsip Bukti Pembayaran</span>
                            </a>
                            <a
                                v-if="setting?.contact_whatsapp"
                                :href="`https://wa.me/${String(setting.contact_whatsapp).replace(/[^0-9]/g, '').replace(/^0/, '62')}`"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-bold transition"
                            >
                                <PhoneIcon class="w-3.5 h-3.5" />
                                <span>Hubungi Panitia SPMB</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Official WhatsApp Group Invitation Banner -->
            <div 
                v-if="setting?.whatsapp_group_link && !isInactive" 
                class="bg-gradient-to-r from-[#064e3b] via-emerald-800 to-teal-800 text-white rounded-2xl p-4 sm:p-6 shadow-sm border border-emerald-700/60 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4"
            >
                <div class="flex items-start gap-3.5 sm:gap-4">
                    <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-2xl bg-white/15 backdrop-blur-xs border border-white/20 flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6 text-[#25D366]" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12.031 2c-5.516 0-9.998 4.485-10 10.003-.001 1.765.46 3.488 1.337 5.008L2 22l5.123-1.343a9.963 9.963 0 0 0 4.904 1.292h.004c5.515 0 9.998-4.485 10-10.002A9.938 9.938 0 0 0 19.103 4.93 9.936 9.936 0 0 0 12.031 2Zm5.847 14.303c-.246.693-1.434 1.326-1.988 1.409-.508.076-1.15.108-1.856-.116-.428-.136-.977-.317-1.68-.621-2.957-1.277-4.888-4.254-5.036-4.451-.147-.197-1.202-1.599-1.202-3.05 0-1.451.761-2.164 1.031-2.459.27-.295.589-.369.786-.369.196 0 .393.002.565.01.181.009.424-.069.663.507.246.59.835 2.041.909 2.189.073.147.122.319.024.516-.098.197-.147.32-.295.492-.147.172-.31.384-.442.516-.148.148-.301.308-.13.603.172.295.763 1.26 1.639 2.041 1.127 1.005 2.076 1.316 2.371 1.464.295.147.467.123.639-.074.172-.197.737-.861.933-1.156.197-.295.393-.246.663-.147.27.098 1.719.811 2.014.959.295.147.491.221.565.344.074.123.074.713-.172 1.406Z"/>
                        </svg>
                    </div>
                    <div>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-400/20 border border-emerald-300/30 text-emerald-100 text-[10px] font-bold uppercase tracking-wider mb-1">
                            Grup Resmi Orang Tua / Wali
                        </span>
                        <h3 class="text-sm sm:text-base font-black text-white leading-snug">
                            Gabung Grup WhatsApp Resmi SPMB {{ unitDisplayName }}
                        </h3>
                        <p class="text-[11px] sm:text-xs text-emerald-100/90 mt-1 leading-relaxed max-w-2xl">
                            Seluruh informasi jadwal observasi, pengumuman resmi, dan koordinasi orang tua calon murid baru Tahun Ajaran {{ applicantAcademicYear }} disampaikan melalui grup WhatsApp resmi ini.
                        </p>
                    </div>
                </div>

                <a 
                    :href="setting.whatsapp_group_link"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-[#25D366] hover:bg-[#20bd5a] text-slate-950 font-black text-xs sm:text-sm shadow-md transition shrink-0"
                >
                    <svg class="w-4 h-4 shrink-0" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12.031 2c-5.516 0-9.998 4.485-10 10.003-.001 1.765.46 3.488 1.337 5.008L2 22l5.123-1.343a9.963 9.963 0 0 0 4.904 1.292h.004c5.515 0 9.998-4.485 10-10.002A9.938 9.938 0 0 0 19.103 4.93 9.936 9.936 0 0 0 12.031 2Zm5.847 14.303c-.246.693-1.434 1.326-1.988 1.409-.508.076-1.15.108-1.856-.116-.428-.136-.977-.317-1.68-.621-2.957-1.277-4.888-4.254-5.036-4.451-.147-.197-1.202-1.599-1.202-3.05 0-1.451.761-2.164 1.031-2.459.27-.295.589-.369.786-.369.196 0 .393.002.565.01.181.009.424-.069.663.507.246.59.835 2.041.909 2.189.073.147.122.319.024.516-.098.197-.147.32-.295.492-.147.172-.31.384-.442.516-.148.148-.301.308-.13.603.172.295.763 1.26 1.639 2.041 1.127 1.005 2.076 1.316 2.371 1.464.295.147.467.123.639-.074.172-.197.737-.861.933-1.156.197-.295.393-.246.663-.147.27.098 1.719.811 2.014.959.295.147.491.221.565.344.074.123.074.713-.172 1.406Z"/>
                    </svg>
                    <span>Gabung Grup WhatsApp Sekarang</span>
                </a>
            </div>

            <!-- Flexible Supporting Documents Upload Section (Pas Foto, KK, Akta, KTP) -->
            <div v-if="!isInactive" class="bg-white border border-slate-200 rounded-2xl p-4 sm:p-6 shadow-xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-xs sm:text-sm font-extrabold uppercase tracking-wider text-slate-800 flex items-center gap-2">
                            <DocumentTextIcon class="w-4 h-4 text-emerald-700" />
                            <span>Kelengkapan Berkas Persyaratan</span>
                        </h3>
                        <p class="text-[11px] sm:text-xs text-slate-500 mt-0.5">
                            Unggah atau perbarui berkas persyaratan ananda di bawah ini secara fleksibel (Format JPG, PNG, atau PDF).
                        </p>
                    </div>
                    <span 
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold self-start sm:self-auto shrink-0 border"
                        :class="supportingDocsCompletedCount === 4 
                            ? 'bg-emerald-50 text-emerald-800 border-emerald-200' 
                            : 'bg-amber-50 text-amber-800 border-amber-200'"
                    >
                        <CheckCircleIcon v-if="supportingDocsCompletedCount === 4" class="w-3.5 h-3.5 text-emerald-600" />
                        <ClockIcon v-else class="w-3.5 h-3.5 text-amber-600" />
                        <span>{{ supportingDocsCompletedCount }} / 4 Berkas Terunggah</span>
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 text-xs">
                    
                    <!-- 1. Pas Foto 3x4 -->
                    <div 
                        class="p-3.5 rounded-xl border flex flex-col justify-between gap-3 transition"
                        :class="applicant.photo_url ? 'bg-emerald-50/40 border-emerald-200' : 'bg-slate-50 border-slate-200'"
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <strong class="font-bold text-slate-900">1. Pas Foto 3x4</strong>
                                <span 
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                    :class="applicant.photo_url ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                >
                                    {{ applicant.photo_url ? 'Lengkap' : 'Belum Ada' }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-500 leading-snug">Pas foto rapi latar merah/biru.</p>
                        </div>

                        <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-200/70">
                            <a 
                                v-if="applicant.photo_url" 
                                :href="applicant.photo_url" 
                                target="_blank" 
                                class="text-[11px] font-bold text-emerald-700 hover:underline"
                            >
                                Lihat Foto
                            </a>
                            <span v-else class="text-[10px] text-slate-400">JPG / PNG</span>

                            <label 
                                v-if="applicant.status !== 'enrolled'"
                                class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold transition shadow-2xs"
                                :class="applicant.photo_url 
                                    ? 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-300' 
                                    : 'bg-[#064e3b] hover:bg-emerald-800 text-white'"
                            >
                                <PhotoIcon class="w-3.5 h-3.5" />
                                <span>{{ uploadingDocType === 'photo' ? 'Mengunggah...' : (applicant.photo_url ? 'Ganti' : 'Unggah') }}</span>
                                <input type="file" accept="image/*" class="hidden" :disabled="uploadingDocType !== null" @change="(e) => handleSupportingDocUpload(e, 'photo')">
                            </label>
                        </div>
                    </div>

                    <!-- 2. Kartu Keluarga (KK) -->
                    <div 
                        class="p-3.5 rounded-xl border flex flex-col justify-between gap-3 transition"
                        :class="applicant.family_card_url ? 'bg-emerald-50/40 border-emerald-200' : 'bg-slate-50 border-slate-200'"
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <strong class="font-bold text-slate-900">2. Kartu Keluarga</strong>
                                <span 
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                    :class="applicant.family_card_url ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                >
                                    {{ applicant.family_card_url ? 'Lengkap' : 'Belum Ada' }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-500 leading-snug">Foto atau scan Kartu Keluarga (KK).</p>
                        </div>

                        <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-200/70">
                            <a 
                                v-if="applicant.family_card_url" 
                                :href="applicant.family_card_url" 
                                target="_blank" 
                                class="text-[11px] font-bold text-emerald-700 hover:underline"
                            >
                                Lihat KK
                            </a>
                            <span v-else class="text-[10px] text-slate-400">JPG / PNG / PDF</span>

                            <label 
                                v-if="applicant.status !== 'enrolled'"
                                class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold transition shadow-2xs"
                                :class="applicant.family_card_url 
                                    ? 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-300' 
                                    : 'bg-[#064e3b] hover:bg-emerald-800 text-white'"
                            >
                                <DocumentTextIcon class="w-3.5 h-3.5" />
                                <span>{{ uploadingDocType === 'family_card' ? 'Mengunggah...' : (applicant.family_card_url ? 'Ganti' : 'Unggah') }}</span>
                                <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" :disabled="uploadingDocType !== null" @change="(e) => handleSupportingDocUpload(e, 'family_card')">
                            </label>
                        </div>
                    </div>

                    <!-- 3. Akta Kelahiran -->
                    <div 
                        class="p-3.5 rounded-xl border flex flex-col justify-between gap-3 transition"
                        :class="applicant.birth_cert_url ? 'bg-emerald-50/40 border-emerald-200' : 'bg-slate-50 border-slate-200'"
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <strong class="font-bold text-slate-900">3. Akta Kelahiran</strong>
                                <span 
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                    :class="applicant.birth_cert_url ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                >
                                    {{ applicant.birth_cert_url ? 'Lengkap' : 'Belum Ada' }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-500 leading-snug">Foto atau scan Akta Kelahiran asli.</p>
                        </div>

                        <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-200/70">
                            <a 
                                v-if="applicant.birth_cert_url" 
                                :href="applicant.birth_cert_url" 
                                target="_blank" 
                                class="text-[11px] font-bold text-emerald-700 hover:underline"
                            >
                                Lihat Akta
                            </a>
                            <span v-else class="text-[10px] text-slate-400">JPG / PNG / PDF</span>

                            <label 
                                v-if="applicant.status !== 'enrolled'"
                                class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold transition shadow-2xs"
                                :class="applicant.birth_cert_url 
                                    ? 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-300' 
                                    : 'bg-[#064e3b] hover:bg-emerald-800 text-white'"
                            >
                                <DocumentTextIcon class="w-3.5 h-3.5" />
                                <span>{{ uploadingDocType === 'birth_cert' ? 'Mengunggah...' : (applicant.birth_cert_url ? 'Ganti' : 'Unggah') }}</span>
                                <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" :disabled="uploadingDocType !== null" @change="(e) => handleSupportingDocUpload(e, 'birth_cert')">
                            </label>
                        </div>
                    </div>

                    <!-- 4. KTP Orang Tua -->
                    <div 
                        class="p-3.5 rounded-xl border flex flex-col justify-between gap-3 transition"
                        :class="applicant.parent_id_card_url ? 'bg-emerald-50/40 border-emerald-200' : 'bg-slate-50 border-slate-200'"
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <strong class="font-bold text-slate-900">4. KTP Orang Tua</strong>
                                <span 
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                    :class="applicant.parent_id_card_url ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                >
                                    {{ applicant.parent_id_card_url ? 'Lengkap' : 'Belum Ada' }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-500 leading-snug">Foto KTP Ayah atau Ibu kandung.</p>
                        </div>

                        <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-200/70">
                            <a 
                                v-if="applicant.parent_id_card_url" 
                                :href="applicant.parent_id_card_url" 
                                target="_blank" 
                                class="text-[11px] font-bold text-emerald-700 hover:underline"
                            >
                                Lihat KTP
                            </a>
                            <span v-else class="text-[10px] text-slate-400">JPG / PNG / PDF</span>

                            <label 
                                v-if="applicant.status !== 'enrolled'"
                                class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold transition shadow-2xs"
                                :class="applicant.parent_id_card_url 
                                    ? 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-300' 
                                    : 'bg-[#064e3b] hover:bg-emerald-800 text-white'"
                            >
                                <DocumentTextIcon class="w-3.5 h-3.5" />
                                <span>{{ uploadingDocType === 'parent_id_card' ? 'Mengunggah...' : (applicant.parent_id_card_url ? 'Ganti' : 'Unggah') }}</span>
                                <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" :disabled="uploadingDocType !== null" @change="(e) => handleSupportingDocUpload(e, 'parent_id_card')">
                            </label>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Milestone Progress Tracker -->
            <div v-if="!isInactive" class="bg-white border border-slate-200 rounded-2xl p-6 shadow-xs">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 mb-5 flex items-center gap-2">
                    <ClockIcon class="w-4 h-4 text-emerald-700" />
                    <span>Perjalanan Pendaftaran Peserta Didik Baru</span>
                </h3>

                <div class="grid grid-cols-2 gap-2.5 text-center" :class="isFullPaymentOnly ? 'sm:grid-cols-3 lg:grid-cols-6' : 'sm:grid-cols-4 lg:grid-cols-7'">
                    
                    <!-- 1. Form & Berkas -->
                    <div class="p-3 rounded-xl border bg-emerald-50 border-emerald-300 text-emerald-900 text-xs">
                        <CheckCircleIcon class="w-5 h-5 text-emerald-700 mx-auto mb-1" />
                        <strong class="block text-[11px]">1. Formulir</strong>
                        <span class="text-[10px] text-emerald-700 font-semibold block mt-0.5">Selesai</span>
                    </div>

                    <!-- 2. QRIS -->
                    <div 
                        class="p-3 rounded-xl border text-xs transition"
                        :class="applicant.registration_payment_verified_at 
                            ? 'bg-emerald-50 border-emerald-300 text-emerald-900' 
                            : 'bg-slate-50 border-slate-200 text-slate-500'"
                    >
                        <CheckCircleIcon v-if="applicant.registration_payment_verified_at" class="w-5 h-5 text-emerald-700 mx-auto mb-1" />
                        <ClockIcon v-else class="w-5 h-5 text-amber-600 mx-auto mb-1" />
                        <strong class="block text-[11px]">2. Cek Biaya</strong>
                        <span class="text-[10px] font-semibold block mt-0.5" :class="applicant.registration_payment_verified_at ? 'text-emerald-700' : 'text-amber-600'">
                            {{ applicant.registration_payment_verified_at ? 'Terverifikasi' : 'Menunggu Cek' }}
                        </span>
                    </div>

                    <!-- 3. Jadwal Seleksi -->
                    <div 
                        class="p-3 rounded-xl border text-xs transition"
                        :class="applicant.observation_date 
                            ? 'bg-emerald-50 border-emerald-300 text-emerald-900' 
                            : (!isFutureInden && setting?.selection_date ? 'bg-blue-50 border-blue-200 text-blue-900' : 'bg-slate-50 border-slate-200 text-slate-500')"
                    >
                        <CheckCircleIcon v-if="applicant.observation_date" class="w-5 h-5 text-emerald-700 mx-auto mb-1" />
                        <CalendarDaysIcon v-else class="w-5 h-5 mx-auto mb-1" :class="!isFutureInden && setting?.selection_date ? 'text-blue-600' : 'text-slate-400'" />
                        <strong class="block text-[11px]">{{ isSmp ? '3. Seleksi & Tes' : '3. Jadwal Tes' }}</strong>
                        <span class="text-[10px] font-semibold block mt-0.5" :class="applicant.observation_date ? 'text-emerald-700' : (!isFutureInden && setting?.selection_date ? 'text-blue-700' : 'text-slate-400')">
                            {{ applicant.observation_date ? 'Diterbitkan' : (!isFutureInden && setting?.selection_date ? formatDate(setting.selection_date) : (isFutureInden ? `Menunggu TA ${applicantAcademicYear}` : 'Belum')) }}
                        </span>
                    </div>

                    <!-- 4. Pengumuman / Keputusan -->
                    <div 
                        class="p-3 rounded-xl border text-xs transition"
                        :class="isAnnouncementReleased && (['accepted', 'partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status) || applicant.evaluation_result)
                            ? ((applicant.evaluation_result === 'rejected' || applicant.status === 'rejected')
                                ? 'bg-rose-50 border-rose-300 text-rose-900'
                                : ((applicant.evaluation_result === 'reserve' || applicant.status === 'reserve')
                                    ? 'bg-amber-50 border-amber-300 text-amber-900'
                                    : 'bg-emerald-50 border-emerald-300 text-emerald-900')) 
                            : 'bg-slate-50 border-slate-200 text-slate-500'"
                    >
                        <CheckBadgeIcon v-if="isAnnouncementReleased && (['accepted', 'partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status) || applicant.evaluation_result === 'accepted')" class="w-5 h-5 mx-auto mb-1 text-emerald-700" />
                        <ClockIcon v-else class="w-5 h-5 mx-auto mb-1 text-amber-600" />
                        <strong class="block text-[11px]">4. Keputusan</strong>
                        <span class="text-[10px] font-semibold block mt-0.5">
                            {{ !isAnnouncementReleased
                                ? 'Menunggu'
                                : ((['accepted', 'partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status) || applicant.evaluation_result === 'accepted')
                                    ? 'Diterima' 
                                    : ((applicant.evaluation_result === 'reserve' || applicant.status === 'reserve')
                                        ? 'Cadangan' 
                                        : ((applicant.evaluation_result === 'rejected' || applicant.status === 'rejected') ? 'Belum' : 'Menunggu'))) }}
                        </span>
                    </div>

                    <!-- 5. Termin DP (Hanya jika unit menggunakan pembayaran bertahap < 100%) -->
                    <div 
                        v-if="!isFullPaymentOnly"
                        class="p-3 rounded-xl border text-xs transition"
                        :class="['partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status)
                            ? 'bg-emerald-50 border-emerald-300 text-emerald-900' 
                            : 'bg-slate-50 border-slate-200 text-slate-500'"
                    >
                        <CreditCardIcon class="w-5 h-5 mx-auto mb-1" :class="['partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status) ? 'text-emerald-700' : 'text-slate-400'" />
                        <strong class="block text-[11px]">5. Termin {{ dpPercentage }}%</strong>
                        <span class="text-[10px] font-semibold block mt-0.5">
                            {{ ['partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status) ? `Lunas ${dpPercentage}%` : 'Menunggu' }}
                        </span>
                    </div>

                    <!-- 5 / 6. Daftar Ulang Lunas 100% -->
                    <div 
                        class="p-3 rounded-xl border text-xs transition"
                        :class="['fully_paid', 'enrolled'].includes(applicant.status)
                            ? 'bg-emerald-50 border-emerald-300 text-emerald-900' 
                            : 'bg-slate-50 border-slate-200 text-slate-500'"
                    >
                        <CheckCircleIcon class="w-5 h-5 mx-auto mb-1" :class="['fully_paid', 'enrolled'].includes(applicant.status) ? 'text-emerald-700' : 'text-slate-400'" />
                        <strong class="block text-[11px]">{{ isFullPaymentOnly ? '5. Daftar Ulang 100%' : '6. Lunas 100%' }}</strong>
                        <span class="text-[10px] font-semibold block mt-0.5">
                            {{ ['fully_paid', 'enrolled'].includes(applicant.status) ? 'Lunas Tuntas' : 'Menunggu' }}
                        </span>
                    </div>

                    <!-- 6 / 7. Siswa Aktif -->
                    <div 
                        class="p-3 rounded-xl border text-xs transition"
                        :class="[
                            applicant.status === 'enrolled'
                                ? 'bg-emerald-100 border-emerald-400 text-emerald-900 font-bold' 
                                : 'bg-slate-50 border-slate-200 text-slate-500',
                            !isFullPaymentOnly ? 'col-span-2 sm:col-span-1' : ''
                        ]"
                    >
                        <AcademicCapIcon class="w-5 h-5 mx-auto mb-1" :class="applicant.status === 'enrolled' ? 'text-emerald-800' : 'text-slate-400'" />
                        <strong class="block text-[11px]">{{ isFullPaymentOnly ? '6. Siswa Aktif' : '7. Siswa Aktif' }}</strong>
                        <span class="text-[10px] font-semibold block mt-0.5">
                            {{ applicant.status === 'enrolled' ? 'Resmi Siswa' : (applicant.status === 'fully_paid' ? 'Menunggu Penetapan' : 'Tahap Akhir') }}
                        </span>
                    </div>

                </div>
            </div>

            <!-- Documents Download Center -->
            <div v-if="!isInactive" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5">
                
                <!-- 1. Kartu Peserta -->
                <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-col justify-between shadow-xs">
                    <div>
                        <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center font-bold mb-3">
                            <DocumentTextIcon class="w-5 h-5" />
                        </div>
                        <h4 class="font-extrabold text-sm text-slate-900">Kartu Tanda Peserta SPMB</h4>
                        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                            Cetak dan bawa kartu ini saat hadir untuk mengikuti seleksi tatap muka di {{ unitDisplayName }}.
                        </p>
                    </div>

                    <div class="mt-5 pt-3 border-t border-slate-100">
                        <a 
                            :href="route('spmb.applicant.print-card', applicant.id)" 
                            target="_blank"
                            class="w-full inline-flex items-center justify-center gap-2 bg-[#064e3b] hover:bg-emerald-800 text-white font-bold py-2 px-3 rounded-xl text-xs transition"
                        >
                            <ArrowDownTrayIcon class="w-3.5 h-3.5 text-amber-300" />
                            <span>Unduh Kartu Peserta (PDF)</span>
                        </a>
                    </div>
                </div>

                <!-- 2. Surat Keputusan Diterima -->
                <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-col justify-between shadow-xs">
                    <div>
                        <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center font-bold mb-3">
                            <CheckBadgeIcon class="w-5 h-5" />
                        </div>
                        <h4 class="font-extrabold text-sm text-slate-900">Surat Keterangan Diterima</h4>
                        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                            Surat keputusan resmi berkop sekolah bagi ananda yang dinyatakan lulus seleksi.
                        </p>
                    </div>

                    <div class="mt-5 pt-3 border-t border-slate-100">
                        <a 
                            v-if="isAnnouncementReleased && ['accepted', 'partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status)"
                            :href="route('spmb.applicant.print-skl', applicant.id)" 
                            target="_blank"
                            class="w-full inline-flex items-center justify-center gap-2 bg-amber-600 hover:bg-amber-700 text-white font-bold py-2 px-3 rounded-xl text-xs transition"
                        >
                            <ArrowDownTrayIcon class="w-3.5 h-3.5 text-white" />
                            <span>Unduh Surat Diterima (PDF)</span>
                        </a>
                        <button 
                            v-else 
                            disabled 
                            class="w-full inline-flex items-center justify-center gap-1 bg-slate-100 text-slate-400 font-bold py-2 px-3 rounded-xl text-xs cursor-not-allowed"
                        >
                            <span>{{ !isAnnouncementReleased ? 'Tersedia Saat Pengumuman' : 'Belum Tersedia' }}</span>
                        </button>
                    </div>
                </div>

                <!-- 3. Rapor Hasil Observasi -->
                <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-col justify-between shadow-xs">
                    <div>
                        <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-700 flex items-center justify-center font-bold mb-3">
                            <AcademicCapIcon class="w-5 h-5" />
                        </div>
                        <h4 class="font-extrabold text-sm text-slate-900">{{ isSmp ? 'Hasil Seleksi & Observasi' : 'Hasil Observasi & Psikotes' }}</h4>
                        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                            Rangkuman evaluasi hasil seleksi dan catatan kesiapan belajar dari tim penguji.
                        </p>
                    </div>

                    <div class="mt-5 pt-3 border-t border-slate-100">
                        <a 
                            v-if="isAnnouncementReleased && applicant.evaluation_document_url"
                            :href="applicant.evaluation_document_url" 
                            target="_blank"
                            class="w-full inline-flex items-center justify-center gap-2 bg-blue-700 hover:bg-blue-800 text-white font-bold py-2 px-3 rounded-xl text-xs transition"
                        >
                            <ArrowDownTrayIcon class="w-3.5 h-3.5 text-white" />
                            <span>Buka Dokumen Hasil (PDF)</span>
                        </a>
                        <div v-else class="text-center py-1 text-xs text-slate-400 italic">
                            {{ !isAnnouncementReleased ? 'Hasil resmi belum dirilis' : (applicant.evaluation_notes ? applicant.evaluation_notes : 'Dokumen belum diunggah') }}
                        </div>
                    </div>
                </div>

                <!-- 4. Kwitansi Resmi Daftar Ulang -->
                <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-col justify-between shadow-xs">
                    <div>
                        <div class="w-9 h-9 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center font-bold mb-3">
                            <CreditCardIcon class="w-5 h-5" />
                        </div>
                        <h4 class="font-extrabold text-sm text-slate-900">Kwitansi Daftar Ulang</h4>
                        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                            Bukti pembayaran resmi terverifikasi untuk daftar ulang atau tanggungan full.
                        </p>
                    </div>

                    <div class="mt-5 pt-3 border-t border-slate-100">
                        <a
                            v-if="isReceiptAvailable"
                            :href="route('spmb.applicant.print-receipt', applicant.id)"
                            target="_blank"
                            class="w-full inline-flex items-center justify-center gap-2 bg-teal-700 hover:bg-teal-800 text-white font-bold py-2 px-3 rounded-xl text-xs transition"
                        >
                            <ArrowDownTrayIcon class="w-3.5 h-3.5 text-amber-300" />
                            <span>Unduh Kwitansi (PDF)</span>
                        </a>
                        <button
                            v-else
                            disabled
                            class="w-full inline-flex items-center justify-center gap-1 bg-slate-100 text-slate-400 font-bold py-2 px-3 rounded-xl text-xs cursor-not-allowed"
                        >
                            <span>{{ hasPendingProofUpload ? 'Menunggu Verifikasi Keuangan' : 'Tersedia Setelah Verifikasi' }}</span>
                        </button>
                    </div>
                </div>

            </div>

            <!-- Two Offline Schedule Cards -->
            <div v-if="!isInactive" class="bg-white border border-slate-200 rounded-2xl p-6 shadow-xs">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 flex items-center gap-2">
                        <CalendarDaysIcon class="w-4 h-4 text-emerald-700" />
                        <span>{{ isSmp ? 'Jadwal Seleksi Akademik & Observasi Calon Murid' : 'Jadwal Kegiatan Seleksi Tatap Muka di Sekolah' }}</span>
                    </h3>
                    <span
                        v-if="isSameSelectionDay && !isSmp"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold"
                    >
                        <CheckCircleIcon class="w-3.5 h-3.5 text-emerald-600" />
                        <span>Observasi Dasar &amp; Psikotes Dilaksanakan Bersamaan (Satu Hari)</span>
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Agenda 1 -->
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 border-l-4 border-l-emerald-600 text-xs space-y-2">
                        <div class="flex items-center justify-between">
                            <strong class="text-emerald-900 font-bold">{{ isSmp ? '1. Seleksi Akademik (B. Indonesia & Matematika)' : '1. Agenda Observasi Dasar' }}</strong>
                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">Offline</span>
                        </div>
                        <div class="space-y-1 text-slate-600 pt-1">
                            <div>Hari/Tgl: <strong class="text-slate-900">{{ applicant.observation_date ? formatDate(applicant.observation_date) : (!isFutureInden && setting?.selection_date ? formatDate(setting.selection_date) : (isFutureInden ? `Menunggu Jadwal Seleksi TA ${applicantAcademicYear}` : 'Menunggu Penetapan Panitia')) }}</strong></div>
                            <div>Waktu: <strong class="text-slate-900">{{ applicant.observation_time || (isSmp ? '08:00 - 10:00 WIB' : 'Akan diinfokan via WA') }}</strong></div>
                            <div>Lokasi: <strong class="text-slate-900">{{ applicant.observation_location || `Gedung ${unitDisplayName}` }}</strong></div>
                        </div>
                    </div>

                    <!-- Agenda 2 -->
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 border-l-4 border-l-amber-600 text-xs space-y-2">
                        <div class="flex items-center justify-between">
                            <strong class="text-amber-900 font-bold">{{ isSmp ? '2. Observasi Calon Murid (Wawancara & Mengaji)' : '2. Agenda Psikotes Calon Siswa' }}</strong>
                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Offline</span>
                        </div>
                        <div class="space-y-1 text-slate-600 pt-1">
                            <div>Hari/Tgl: <strong class="text-slate-900">{{ applicant.psychotest_date ? formatDate(applicant.psychotest_date) : (applicant.observation_date ? formatDate(applicant.observation_date) : (!isFutureInden && setting?.selection_date ? formatDate(setting.selection_date) : (isFutureInden ? `Menunggu Jadwal Seleksi TA ${applicantAcademicYear}` : 'Menunggu Penetapan Panitia'))) }}</strong></div>
                            <div>Waktu: <strong class="text-slate-900">{{ applicant.psychotest_time || (isSmp ? '10:00 - 12:00 WIB' : 'Akan diinfokan via WA') }}</strong></div>
                            <div>Lokasi: <strong class="text-slate-900">{{ applicant.psychotest_location || `Gedung ${unitDisplayName}` }}</strong></div>
                        </div>
                    </div>
                </div>

                <div v-if="applicant.schedule_notes" class="mt-4 p-3 rounded-xl bg-amber-50/70 border border-amber-200 text-xs text-amber-900">
                    <strong>Catatan Panitia:</strong> {{ applicant.schedule_notes }}
                </div>
            </div>

            <!-- Official Cost Breakdown Guide — STRICTLY SD Namira Kraksaan Verified Paid Applicants (TP 2027/2028) -->
            <div
                v-if="sdKraksaanFeeGuide"
                class="bg-white border border-emerald-200 rounded-2xl p-5 sm:p-6 shadow-xs space-y-5"
            >
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                    <div>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-[10px] font-bold uppercase tracking-wider mb-1.5">
                            Khusus Pendaftar Terverifikasi &bull; {{ sdKraksaanFeeGuide.unit_name }}
                        </span>
                        <h3 class="text-sm sm:text-base font-black text-slate-900 leading-snug">
                            Rincian &amp; Estimasi Biaya Pendidikan (TP {{ sdKraksaanFeeGuide.academic_year }})
                        </h3>
                        <p class="text-[11px] sm:text-xs text-slate-500 mt-0.5">
                            Informasi persiapan pembiayaan bagi Ayah &amp; Bunda — kolom <strong class="text-emerald-800">{{ sdKraksaanFeeGuide.applicant_gender_label }}</strong> ditandai sesuai data Ananda.
                        </p>
                    </div>
                    <a
                        :href="route('spmb.applicant.print-fee-guide', applicant.id)"
                        target="_blank"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-[#064e3b] hover:bg-emerald-800 text-white text-xs font-bold transition shadow-xs shrink-0"
                    >
                        <ArrowDownTrayIcon class="w-4 h-4 text-amber-300" />
                        <span>Unduh Rincian Biaya (PDF)</span>
                    </a>
                </div>

                <!-- Personalized Summary Strip for This Child -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 block">
                            Total Estimasi Awal Masuk ({{ sdKraksaanFeeGuide.applicant_gender_label }})
                        </span>
                        <strong class="text-lg sm:text-xl font-black text-slate-900 font-mono block mt-0.5">
                            {{ formatRupiah(sdKraksaanFeeGuide.totals.applicant_total) }}*
                        </strong>
                        <span class="text-[10px] text-slate-500">{{ sdKraksaanFeeGuide.totals.note }}</span>
                    </div>

                    <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 block">
                            Sudah Dibayar (Formulir Awal)
                        </span>
                        <strong class="text-lg sm:text-xl font-black text-emerald-800 font-mono block mt-0.5">
                            {{ formatRupiah(sdKraksaanFeeGuide.totals.already_paid_registration) }}
                        </strong>
                        <span class="text-[10px] font-bold text-emerald-700">Terverifikasi &check;</span>
                    </div>

                    <div class="p-3.5 rounded-xl bg-amber-50/80 border border-amber-200">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-amber-800 block">
                            Estimasi Sisa Perlu Disiapkan
                        </span>
                        <strong class="text-lg sm:text-xl font-black text-amber-900 font-mono block mt-0.5">
                            {{ formatRupiah(sdKraksaanFeeGuide.totals.remaining_estimate) }}*
                        </strong>
                        <span class="text-[10px] text-amber-800">Termasuk Psikotes Rp 200.000 saat observasi</span>
                    </div>
                </div>

                <!-- 1. Table Rincian Biaya Awal Masuk -->
                <div>
                    <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-800 mb-2.5 flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full bg-[#064e3b] text-white text-[11px] font-black inline-flex items-center justify-center">1</span>
                        <span>Rincian Biaya Awal Masuk (Murid Baru TP {{ sdKraksaanFeeGuide.academic_year }})</span>
                    </h4>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="min-w-full text-xs divide-y divide-slate-200">
                            <thead class="bg-[#064e3b] text-white text-[11px] uppercase">
                                <tr>
                                    <th class="px-3 py-2.5 text-center w-10">No</th>
                                    <th class="px-3 py-2.5 text-left">Komponen Investasi Pendidikan</th>
                                    <th
                                        class="px-3 py-2.5 text-right whitespace-nowrap"
                                        :class="sdKraksaanFeeGuide.applicant_gender === 'L' ? 'bg-emerald-800 text-amber-200' : ''"
                                    >
                                        Muslim (Putra)
                                    </th>
                                    <th
                                        class="px-3 py-2.5 text-right whitespace-nowrap"
                                        :class="sdKraksaanFeeGuide.applicant_gender === 'P' ? 'bg-emerald-800 text-amber-200' : ''"
                                    >
                                        Muslimah (Putri)
                                    </th>
                                    <th class="px-3 py-2.5 text-left">Tahapan Pembayaran</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                <tr v-for="item in sdKraksaanFeeGuide.initial_items" :key="item.key" class="hover:bg-slate-50/70">
                                    <td class="px-3 py-2.5 text-center font-bold text-slate-500">{{ item.no }}</td>
                                    <td class="px-3 py-2.5">
                                        <strong class="text-slate-900 font-bold block">{{ item.label }}</strong>
                                        <span v-if="item.sublabel" class="text-[11px] text-slate-500">{{ item.sublabel }}</span>
                                    </td>
                                    <template v-if="item.is_tbd">
                                        <td colspan="2" class="px-3 py-2.5 text-center italic text-slate-500 text-[11px]">
                                            Disampaikan saat masuk TP baru (sesuai penerbit)
                                        </td>
                                    </template>
                                    <template v-else>
                                        <td
                                            class="px-3 py-2.5 text-right font-mono whitespace-nowrap"
                                            :class="sdKraksaanFeeGuide.applicant_gender === 'L' ? 'bg-emerald-50/60 font-extrabold text-emerald-900' : 'text-slate-700 font-semibold'"
                                        >
                                            {{ formatRupiah(item.putra) }}
                                        </td>
                                        <td
                                            class="px-3 py-2.5 text-right font-mono whitespace-nowrap"
                                            :class="sdKraksaanFeeGuide.applicant_gender === 'P' ? 'bg-emerald-50/60 font-extrabold text-emerald-900' : 'text-slate-700 font-semibold'"
                                        >
                                            {{ formatRupiah(item.putri) }}
                                        </td>
                                    </template>
                                    <td class="px-3 py-2.5 text-[11px] text-slate-700">
                                        <span class="block font-semibold">{{ item.stage }}</span>
                                        <span
                                            v-if="item.is_paid"
                                            class="inline-block mt-1 px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold"
                                        >
                                            Sudah Dibayar &check;
                                        </span>
                                        <span
                                            v-else-if="item.is_observation_stage"
                                            class="inline-block mt-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 text-[10px] font-bold"
                                        >
                                            Disiapkan Saat Observasi
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot class="bg-slate-50 border-t-2 border-emerald-700">
                                <tr>
                                    <td colspan="2" class="px-3 py-3">
                                        <strong class="text-xs font-black text-slate-900 uppercase block">Total Estimasi Biaya Awal Masuk</strong>
                                        <span class="text-[10px] text-slate-500">{{ sdKraksaanFeeGuide.totals.note }}</span>
                                    </td>
                                    <td
                                        class="px-3 py-3 text-right font-mono font-black text-sm whitespace-nowrap"
                                        :class="sdKraksaanFeeGuide.applicant_gender === 'L' ? 'bg-emerald-100/70 text-emerald-950' : 'text-slate-800'"
                                    >
                                        {{ formatRupiah(sdKraksaanFeeGuide.totals.putra) }}*
                                    </td>
                                    <td
                                        class="px-3 py-3 text-right font-mono font-black text-sm whitespace-nowrap"
                                        :class="sdKraksaanFeeGuide.applicant_gender === 'P' ? 'bg-emerald-100/70 text-emerald-950' : 'text-slate-800'"
                                    >
                                        {{ formatRupiah(sdKraksaanFeeGuide.totals.putri) }}*
                                    </td>
                                    <td class="px-3 py-3 text-[11px] font-bold text-emerald-800">
                                        Sisa disiapkan: {{ formatRupiah(sdKraksaanFeeGuide.totals.remaining_estimate) }}*
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- 2 & 3. Biaya Bulanan & Tabungan -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                        <div class="flex items-center gap-2">
                            <span class="w-5 h-5 rounded-full bg-[#064e3b] text-white text-[11px] font-black inline-flex items-center justify-center shrink-0">2</span>
                            <h4 class="text-xs font-extrabold uppercase text-slate-800">{{ sdKraksaanFeeGuide.monthly_spp.title }}</h4>
                        </div>
                        <div class="flex flex-wrap items-baseline gap-2">
                            <strong class="text-lg font-black text-emerald-800 font-mono">
                                {{ formatRupiah(sdKraksaanFeeGuide.monthly_spp.amount) }} / bulan
                            </strong>
                            <span class="text-[11px] font-bold text-amber-800">({{ sdKraksaanFeeGuide.monthly_spp.due_note }})</span>
                        </div>
                        <p class="text-[11px] text-slate-600 leading-relaxed">{{ sdKraksaanFeeGuide.monthly_spp.description }}</p>
                    </div>

                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                        <div class="flex items-center gap-2">
                            <span class="w-5 h-5 rounded-full bg-[#064e3b] text-white text-[11px] font-black inline-flex items-center justify-center shrink-0">3</span>
                            <h4 class="text-xs font-extrabold uppercase text-slate-800">{{ sdKraksaanFeeGuide.monthly_savings.title }}</h4>
                        </div>
                        <div class="flex flex-wrap items-baseline gap-2">
                            <strong class="text-lg font-black text-emerald-800 font-mono">
                                {{ formatRupiah(sdKraksaanFeeGuide.monthly_savings.total) }} / bulan
                            </strong>
                            <span class="text-[11px] text-slate-500">({{ sdKraksaanFeeGuide.monthly_savings.note }})</span>
                        </div>
                        <div class="grid grid-cols-3 gap-2 pt-1">
                            <div
                                v-for="sav in sdKraksaanFeeGuide.monthly_savings.items"
                                :key="sav.label"
                                class="p-2 rounded-lg bg-white border border-slate-200 text-center"
                            >
                                <span class="text-[10px] text-slate-500 block">{{ sav.label }}</span>
                                <strong class="text-xs font-extrabold text-slate-900 font-mono">{{ formatRupiah(sav.amount) }}</strong>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Ketentuan Administrasi & Info Rekening / Kontak -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-1 text-xs">
                    <div class="p-4 rounded-xl bg-white border border-slate-200 space-y-2">
                        <h4 class="font-extrabold text-slate-800 uppercase tracking-wider text-[11px]">Ketentuan Administrasi &amp; Pembayaran</h4>
                        <ol class="list-decimal pl-4 space-y-1 text-[11px] text-slate-600 leading-relaxed">
                            <li v-for="(term, idx) in sdKraksaanFeeGuide.terms" :key="idx">{{ term }}</li>
                        </ol>
                    </div>

                    <div class="p-4 rounded-xl bg-white border border-slate-200 space-y-2.5">
                        <div>
                            <h4 class="font-extrabold text-slate-800 uppercase tracking-wider text-[11px]">Pembayaran Via Rekening</h4>
                            <p class="text-[11px] text-slate-600 mt-1 leading-relaxed">{{ sdKraksaanFeeGuide.payment_channel_note }}</p>
                        </div>
                        <div class="pt-2 border-t border-slate-100 space-y-1 text-[11px] text-slate-600">
                            <div v-for="loc in sdKraksaanFeeGuide.locations" :key="loc.name">
                                <strong class="text-slate-800">{{ loc.name }}:</strong> {{ loc.address }}
                            </div>
                            <div class="pt-1 font-bold text-emerald-800">
                                Layanan Informasi &amp; Pembayaran: WA {{ sdKraksaanFeeGuide.contact_whatsapp }} ({{ sdKraksaanFeeGuide.contact_label }})
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Virtual Account & Re-registration Section -->
            <div v-if="isAnnouncementReleased && ['accepted', 'partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status)" class="bg-white border-2 border-emerald-600/70 rounded-2xl p-6 sm:p-7 shadow-sm space-y-5">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-800 flex items-center justify-center">
                        <CreditCardIcon class="w-6 h-6" />
                    </div>
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900">{{ isSmp ? 'Ketentuan Daftar Ulang (Virtual Account / VA)' : 'Ketentuan Daftar Ulang (Virtual Account Bank Jatim)' }}</h3>
                        <p class="text-xs text-slate-500">Selamat! Ananda dinyatakan diterima. Silakan selesaikan pembayaran daftar ulang.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    
                    <!-- Banking Receipt Card -->
                    <div class="p-5 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                        <span class="text-[11px] font-bold text-slate-500 block uppercase">{{ isSmp ? 'Nomor Virtual Account (VA):' : 'Nomor Virtual Account (VA) Bank Jatim:' }}</span>
                        <div class="text-xl sm:text-2xl font-black text-emerald-800 font-mono tracking-wider">
                            {{ applicant.virtual_account_number || (isFreeAdmission ? 'Bebas Biaya (Tanggungan Full)' : 'Sedang Diterbitkan oleh Keuangan') }}
                        </div>

                        <div class="space-y-1.5 pt-3 border-t border-slate-200 text-xs text-slate-600">
                            <div class="flex justify-between">
                                <span>{{ isFullPaymentOnly ? 'Biaya Daftar Ulang (100%):' : 'Total Biaya Masuk:' }}</span>
                                <strong class="text-slate-900">
                                    {{ formatRupiah(applicant.total_admission_fee) }}
                                    <span v-if="isFreeAdmission" class="text-emerald-700 font-bold">(Tanggungan Full)</span>
                                </strong>
                            </div>
                            <div v-if="!isFullPaymentOnly && !isFreeAdmission" class="flex justify-between">
                                <span>Termin 1 (Minimal {{ dpPercentage }}%):</span>
                                <strong class="text-amber-700">{{ formatRupiah(applicant.min_down_payment) }}</strong>
                            </div>
                            <div class="flex justify-between">
                                <span>Total Sudah Masuk:</span>
                                <strong class="text-emerald-700">{{ isFreeAdmission ? 'Lunas (Rp 0 — Bebas Biaya)' : formatRupiah(applicant.paid_admission_amount) }}</strong>
                            </div>
                            <div v-if="!isFullPaymentOnly && !isFreeAdmission && applicant.down_payment_deadline" class="flex justify-between text-rose-600">
                                <span>Batas Bayar Termin 1:</span>
                                <strong>{{ formatIndonesianDate(applicant.down_payment_deadline) || applicant.down_payment_deadline }}</strong>
                            </div>
                            <div v-if="!isFreeAdmission && applicant.full_payment_deadline" class="flex justify-between text-rose-600">
                                <span>{{ isFullPaymentOnly ? 'Batas Pembayaran (100%):' : 'Batas Pelunasan 100%:' }}</span>
                                <strong>{{ formatIndonesianDate(applicant.full_payment_deadline) || applicant.full_payment_deadline }}</strong>
                            </div>
                        </div>
                    </div>

                    <!-- Upload Proof Box -->
                    <div class="p-5 rounded-xl bg-slate-50 border border-slate-200 flex flex-col justify-between">
                        <div>
                            <span class="text-xs font-bold text-slate-800 block">
                                {{ isFreeAdmission ? 'Status Daftar Ulang Bebas Biaya' : 'Konfirmasi Bukti Transfer VA' }}
                            </span>
                            <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                                {{ isFreeAdmission
                                    ? 'Selamat! Biaya daftar ulang Ananda ditanggung penuh (Rp 0) dan sudah tercatat Lunas. Orang tua tidak perlu melakukan transfer atau mengunggah bukti pembayaran.'
                                    : (isFullPaymentOnly
                                        ? 'Setelah transfer pelunasan 100% ke nomor Virtual Account di samping, silakan unggah bukti transfer agar panitia memvalidasi daftar ulang Ananda.'
                                        : 'Setelah transfer ke nomor Virtual Account di samping, silakan unggah bukti transfer per termin agar panitia memvalidasi pendaftaran Ananda.') }}
                            </p>
                        </div>

                        <div class="mt-4 space-y-3">
                            <div v-if="isFreeAdmission" class="p-3.5 rounded-xl border bg-emerald-50 border-emerald-200 flex items-center justify-between">
                                <strong class="text-xs font-bold text-emerald-900">Bebas Biaya / Tanggungan Full</strong>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">Lunas 100%</span>
                            </div>

                            <!-- Mode Langsung 100% -->
                            <div
                                v-else-if="isFullPaymentOnly"
                                class="p-3.5 rounded-xl border"
                                :class="(applicant.settlement_payment_verified_at || applicant.admission_payment_verified_at || ['fully_paid', 'enrolled'].includes(applicant.status))
                                    ? 'bg-emerald-50 border-emerald-200'
                                    : ((applicant.settlement_payment_proof || applicant.re_registration_payment_proof) ? 'bg-amber-50 border-amber-200' : 'bg-white border-slate-200')"
                            >
                                <div class="flex items-center justify-between mb-1">
                                    <strong
                                        class="text-xs font-bold"
                                        :class="(applicant.settlement_payment_verified_at || applicant.admission_payment_verified_at || ['fully_paid', 'enrolled'].includes(applicant.status)) ? 'text-emerald-900' : 'text-slate-800'"
                                    >
                                        Pembayaran Daftar Ulang (Lunas 100%)
                                    </strong>
                                    <span
                                        class="text-[10px] font-bold px-2 py-0.5 rounded-full"
                                        :class="(applicant.settlement_payment_verified_at || applicant.admission_payment_verified_at || ['fully_paid', 'enrolled'].includes(applicant.status))
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : ((applicant.settlement_payment_proof || applicant.re_registration_payment_proof) ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-500')"
                                    >
                                        {{ (applicant.settlement_payment_verified_at || applicant.admission_payment_verified_at || ['fully_paid', 'enrolled'].includes(applicant.status))
                                            ? 'Lunas 100%'
                                            : ((applicant.settlement_payment_proof || applicant.re_registration_payment_proof) ? 'Menunggu Cek' : 'Belum Ada') }}
                                    </span>
                                </div>
                                <div v-if="applicant.settlement_payment_proof_url || applicant.re_registration_payment_proof_url" class="flex items-center justify-between text-[11px] pt-1 mb-2">
                                    <span class="text-slate-500">Berkas terunggah:</span>
                                    <a :href="applicant.settlement_payment_proof_url || applicant.re_registration_payment_proof_url" target="_blank" class="font-bold text-emerald-700 hover:underline">
                                        Lihat Bukti Transfer &rarr;
                                    </a>
                                </div>
                                <label v-if="!['fully_paid', 'enrolled'].includes(applicant.status) && !applicant.settlement_payment_verified_at" class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#064e3b] hover:bg-emerald-800 text-white text-[11px] font-bold transition">
                                    <DocumentTextIcon class="w-3.5 h-3.5 text-amber-300" />
                                    <span>{{ (applicant.settlement_payment_proof || applicant.re_registration_payment_proof) ? 'Ganti Bukti Pembayaran (100%)' : 'Unggah Bukti Pembayaran (100%)' }}</span>
                                    <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" @change="(e) => handleUploadProof(e, 'pelunasan')">
                                </label>
                            </div>

                            <!-- Mode Termin (< 100%) -->
                            <template v-else>
                                <!-- Box Termin 1 -->
                                <div class="p-3.5 rounded-xl border" :class="applicant.admission_payment_verified_at ? 'bg-emerald-50 border-emerald-200' : (applicant.re_registration_payment_proof ? 'bg-amber-50 border-amber-200' : 'bg-white border-slate-200')">
                                    <div class="flex items-center justify-between mb-1">
                                        <strong class="text-xs font-bold" :class="applicant.admission_payment_verified_at ? 'text-emerald-900' : 'text-slate-800'">
                                            1. Bukti Pembayaran Termin 1 (DP {{ dpPercentage }}%)
                                        </strong>
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" :class="applicant.admission_payment_verified_at ? 'bg-emerald-100 text-emerald-800' : (applicant.re_registration_payment_proof ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-500')">
                                            {{ applicant.admission_payment_verified_at ? 'Terverifikasi' : (applicant.re_registration_payment_proof ? 'Menunggu Cek' : 'Belum Ada') }}
                                        </span>
                                    </div>
                                    <div v-if="applicant.re_registration_payment_proof_url" class="flex items-center justify-between text-[11px] pt-1 mb-2">
                                        <span class="text-slate-500">Berkas terunggah:</span>
                                        <a :href="applicant.re_registration_payment_proof_url" target="_blank" class="font-bold text-teal-700 hover:underline">
                                            Lihat Bukti Termin 1 &rarr;
                                        </a>
                                    </div>
                                    <label v-if="!applicant.admission_payment_verified_at" class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#064e3b] hover:bg-emerald-800 text-white text-[11px] font-bold transition">
                                        <DocumentTextIcon class="w-3.5 h-3.5 text-amber-300" />
                                        <span>{{ applicant.re_registration_payment_proof ? 'Ganti Bukti Termin 1' : 'Unggah Bukti Termin 1' }}</span>
                                        <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" @change="(e) => handleUploadProof(e, 'termin_1')">
                                    </label>
                                </div>

                                <!-- Box Termin 2: Pelunasan 100% -->
                                <div v-if="applicant.status === 'partial_paid' || applicant.settlement_payment_proof" class="p-3.5 rounded-xl border" :class="applicant.settlement_payment_verified_at || applicant.status === 'fully_paid' ? 'bg-emerald-50 border-emerald-200' : (applicant.settlement_payment_proof ? 'bg-amber-50 border-amber-200' : 'bg-white border-slate-200')">
                                    <div class="flex items-center justify-between mb-1">
                                        <strong class="text-xs font-bold" :class="applicant.settlement_payment_verified_at || applicant.status === 'fully_paid' ? 'text-emerald-900' : 'text-slate-800'">
                                            2. Bukti Pelunasan (Termin 2 - 100%)
                                        </strong>
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" :class="applicant.settlement_payment_verified_at || applicant.status === 'fully_paid' ? 'bg-emerald-100 text-emerald-800' : (applicant.settlement_payment_proof ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-800')">
                                            {{ applicant.settlement_payment_verified_at || applicant.status === 'fully_paid' ? 'Lunas 100%' : (applicant.settlement_payment_proof ? 'Menunggu Cek' : 'Siap Diunggah') }}
                                        </span>
                                    </div>
                                    <div v-if="applicant.settlement_payment_proof_url" class="flex items-center justify-between text-[11px] pt-1 mb-2">
                                        <span class="text-slate-500">Berkas pelunasan:</span>
                                        <a :href="applicant.settlement_payment_proof_url" target="_blank" class="font-bold text-indigo-700 hover:underline">
                                            Lihat Bukti Pelunasan &rarr;
                                        </a>
                                    </div>
                                    <label v-if="applicant.status === 'partial_paid' || !applicant.settlement_payment_verified_at" class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-700 hover:bg-indigo-800 text-white text-[11px] font-bold transition">
                                        <DocumentTextIcon class="w-3.5 h-3.5 text-amber-300" />
                                        <span>{{ applicant.settlement_payment_proof ? 'Ganti Bukti Pelunasan' : 'Unggah Bukti Pelunasan (Termin 2)' }}</span>
                                        <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" @change="(e) => handleUploadProof(e, 'termin_2')">
                                    </label>
                                </div>
                            </template>

                            <!-- Status Menunggu Verifikasi / Tombol Cetak Kwitansi Resmi -->
                            <div
                                v-if="hasPendingProofUpload"
                                class="p-3 rounded-xl bg-amber-50/80 border border-amber-200 text-[11px] text-amber-900 leading-relaxed"
                            >
                                <strong>Bukti transfer telah diunggah.</strong> Kwitansi Resmi (PDF) akan otomatis aktif di sini setelah Panitia Keuangan memverifikasi pembayaran Ananda.
                            </div>

                            <div
                                v-if="isReceiptAvailable"
                                class="p-3 rounded-xl bg-teal-50/80 border border-teal-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5"
                            >
                                <div>
                                    <strong class="text-xs font-extrabold text-teal-950 block">Kwitansi Resmi Tersedia</strong>
                                    <span class="text-[11px] text-teal-800">Unduh bukti sah pembayaran daftar ulang (PDF).</span>
                                </div>
                                <a
                                    :href="route('spmb.applicant.print-receipt', applicant.id)"
                                    target="_blank"
                                    class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-xs font-bold transition shadow-2xs shrink-0"
                                >
                                    <ArrowDownTrayIcon class="w-3.5 h-3.5 text-amber-300" />
                                    <span>Cetak Kwitansi (PDF)</span>
                                </a>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

        </main>

        <!-- Footer -->
        <footer class="bg-white border-t border-slate-200 py-6 text-center text-xs text-slate-500">
            <div class="max-w-6xl mx-auto px-4">
                <p>&copy; {{ new Date().getFullYear() }} Yayasan Pendidikan Namira — {{ unitDisplayName }}. Bantuan SPMB: {{ setting?.contact_whatsapp || '082332922521' }}</p>
            </div>
        </footer>

        <!-- Modal Edit Biodata & Pas Foto -->
        <div v-if="showEditModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-xs overflow-y-auto">
            <div class="bg-white rounded-3xl max-w-2xl w-full p-5 sm:p-7 shadow-2xl border border-slate-200 my-8 max-h-[90vh] overflow-y-auto space-y-5">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900">Perbarui Biodata Calon Siswa</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Periksa dan perbaiki penulisan nama, asal sekolah, data orang tua, atau unggah pas foto 3x4.</p>
                    </div>
                    <button type="button" @click="showEditModal = false" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100">
                        <XMarkIcon class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="submitEditProfile" class="space-y-5 text-xs">
                    <!-- A. Identitas Calon Siswa -->
                    <div class="space-y-3">
                        <h4 class="font-bold text-emerald-800 uppercase tracking-wider text-[11px]">A. Identitas Calon Siswa</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-slate-700 mb-1">Nama Lengkap Sesuai Akta *</label>
                                <input v-model="editForm.full_name" type="text" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                                <p v-if="editForm.errors.full_name" class="text-rose-600 text-[11px] mt-1">{{ editForm.errors.full_name }}</p>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Nama Panggilan</label>
                                <input v-model="editForm.nickname" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Jenis Kelamin *</label>
                                <select v-model="editForm.gender" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                                    <option value="L">Laki-laki</option>
                                    <option value="P">Perempuan</option>
                                </select>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Tempat Lahir *</label>
                                <input v-model="editForm.birth_place" type="text" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Tanggal Lahir *</label>
                                <input v-model="editForm.birth_date" type="date" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">NIK Anak</label>
                                <input v-model="editForm.nik" type="text" maxlength="20" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">NISN (Opsional)</label>
                                <input v-model="editForm.nisn" type="text" maxlength="20" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Kategori Pendaftar *</label>
                                <select v-model="editForm.category" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                                    <option :value="isSmp ? 'internal_sd' : (isTkKb ? 'internal_kb' : 'internal_tk')">{{ isSmp ? 'Alumni SD Namira (Internal)' : (isTkKb ? 'Internal KB / Daycare Namira' : 'Alumni TK Namira (Internal)') }}</option>
                                    <option value="eksternal_umum">Pendaftar Umum (Eksternal)</option>
                                </select>
                                <p v-if="editForm.errors.category" class="text-rose-600 text-[11px] mt-1">{{ editForm.errors.category }}</p>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Asal Sekolah ({{ isSmp ? 'SD/MI' : 'TK/RA' }})</label>
                                <input v-model="editForm.previous_school" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Anak Ke-</label>
                                <input v-model="editForm.child_order" type="number" min="1" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Jumlah Saudara Kandung</label>
                                <input v-model="editForm.total_siblings" type="number" min="1" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-slate-700 mb-1">Pas Foto 3x4 (Opsional / Ganti Foto)</label>
                                <input type="file" accept=".jpg,.jpeg,.png" @change="handlePhotoSelect" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-50 file:text-emerald-800 hover:file:bg-emerald-100">
                            </div>
                        </div>
                    </div>

                    <!-- B. Data Orang Tua & Domisili -->
                    <div class="space-y-3 pt-3 border-t border-slate-100">
                        <h4 class="font-bold text-emerald-800 uppercase tracking-wider text-[11px]">B. Data Orang Tua & Alamat</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Nama Ayah Kandung / Wali</label>
                                <input v-model="editForm.father_name" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                                <p v-if="editForm.errors.father_name" class="text-rose-600 text-[11px] mt-1">{{ editForm.errors.father_name }}</p>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Pekerjaan Ayah</label>
                                <input v-model="editForm.father_job" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Nama Ibu Kandung / Wali</label>
                                <input v-model="editForm.mother_name" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                                <p v-if="editForm.errors.mother_name" class="text-rose-600 text-[11px] mt-1">{{ editForm.errors.mother_name }}</p>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Pekerjaan Ibu</label>
                                <input v-model="editForm.mother_job" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-slate-700 mb-1">Nomor WhatsApp Aktif (Digunakan untuk Login) *</label>
                                <input v-model="editForm.parent_phone" type="text" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                                <p v-if="editForm.errors.parent_phone" class="text-rose-600 text-[11px] mt-1">{{ editForm.errors.parent_phone }}</p>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-slate-700 mb-1">Alamat Lengkap Domisili *</label>
                                <textarea v-model="editForm.address" rows="2" required class="w-full rounded-xl border border-slate-300 p-2.5 text-xs"></textarea>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-slate-700 mb-1">Catatan Khusus / Riwayat Kesehatan (Opsional)</label>
                                <input v-model="editForm.special_notes" type="text" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="showEditModal = false" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-500 hover:text-slate-800">
                            Batal
                        </button>
                        <button type="submit" :disabled="editForm.processing" class="px-5 py-2 rounded-xl bg-[#064e3b] hover:bg-emerald-800 text-white text-xs font-bold shadow transition disabled:opacity-50">
                            {{ editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan Biodata' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</template>
