<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

defineOptions({ layout: AuthenticatedLayout });
import { toDateInputValue, formatIndonesianDate } from '@/Utils/dateHelper';
import { resolveInitialSmpBreakdownState } from '@/Utils/spmbSmpBreakdown';
import SmpBreakdownEditor from '@/Components/SPMB/SmpBreakdownEditor.vue';
import { 
    ArrowLeftIcon,
    CheckCircleIcon,
    XCircleIcon,
    CalendarDaysIcon,
    ClockIcon,
    DocumentTextIcon,
    ArrowDownTrayIcon,
    CreditCardIcon,
    AcademicCapIcon,
    ChatBubbleLeftRightIcon,
    ExclamationTriangleIcon,
    ClipboardDocumentCheckIcon,
    PhotoIcon,
    TrashIcon,
    PencilSquareIcon,
    KeyIcon,
    XMarkIcon,
    ArrowRightOnRectangleIcon,
    ArrowUturnLeftIcon
} from '@heroicons/vue/24/outline';

const props = defineProps({
    applicant: Object,
    setting: Object,
    classrooms: {
        type: Array,
        default: () => []
    },
    academicYearOptions: {
        type: Array,
        default: () => []
    },
    isFutureInden: {
        type: Boolean,
        default: false,
    },
    isSdKraksaan: {
        type: Boolean,
        default: false,
    },
    sdKraksaanFeeGuide: {
        type: Object,
        default: null,
    },
    withdrawalReasonPresets: {
        type: Array,
        default: () => [
            'Diterima di sekolah lain',
            'Pindah domisili / luar kota',
            'Pertimbangan keluarga',
            'Pertimbangan biaya pendidikan',
            'Menunda masuk sekolah (tahun ajaran berikutnya)',
            'Lainnya',
        ],
    },
    canWithdraw: {
        type: Boolean,
        default: false,
    },
});

const effectiveObservationDate = computed(() => (
    props.applicant?.observation_date || (!props.isFutureInden ? props.setting?.selection_date : null)
));
const effectivePsychotestDate = computed(() => (
    props.applicant?.psychotest_date || effectiveObservationDate.value
));
const isSameSelectionDay = computed(() => {
    const d1 = toDateInputValue(effectiveObservationDate.value);
    const d2 = toDateInputValue(effectivePsychotestDate.value);
    return Boolean(d1 && d2 && d1 === d2);
});

const isSmp = computed(() => {
    const unitName = (props.applicant?.unit?.name || '').toLowerCase();
    const unitCode = (props.applicant?.unit?.code || '').toUpperCase();
    return unitCode === 'SMP' || unitName.includes('smp');
});

const isTkKb = computed(() => {
    const unitName = (props.applicant?.unit?.name || '').toLowerCase();
    const unitCode = (props.applicant?.unit?.code || '').toUpperCase();
    return ['TK-KRA', 'TK-DRI', 'KB-KRA', 'KB-DRI', 'TK', 'KB'].includes(unitCode) || unitName.includes('tk ') || unitName.includes('kb ');
});

const applicantAcademicYear = computed(() => props.applicant?.academic_year || props.setting?.academic_year || '2027/2028');

// Modals / Sections state
const showScheduleModal = ref(false);
const showEvaluationModal = ref(false);
const showVaModal = ref(false);
const showPaymentModal = ref(false);
const showEditBiodataModal = ref(false);
const showResetPasswordModal = ref(false);
const showEnrollModal = ref(false);
const showWithdrawModal = ref(false);

const isWithdrawn = computed(() => props.applicant?.status === 'withdrawn');
const isInactive = computed(() => ['withdrawn', 'cancelled'].includes(props.applicant?.status));

const withdrawPreset = ref('Diterima di sekolah lain');
const withdrawCustomReason = ref('');
const withdrawForm = useForm({
    withdrawal_reason: 'Diterima di sekolah lain',
    withdrawal_notes: '',
});

const openWithdrawModal = () => {
    withdrawPreset.value = props.withdrawalReasonPresets?.[0] || 'Diterima di sekolah lain';
    withdrawCustomReason.value = '';
    withdrawForm.withdrawal_reason = withdrawPreset.value;
    withdrawForm.withdrawal_notes = '';
    withdrawForm.clearErrors();
    showWithdrawModal.value = true;
};

const submitWithdraw = () => {
    const resolvedReason = withdrawPreset.value === 'Lainnya'
        ? withdrawCustomReason.value.trim()
        : withdrawPreset.value;

    if (!resolvedReason) {
        withdrawForm.setError('withdrawal_reason', 'Mohon tuliskan alasan mengundurkan diri.');
        return;
    }

    withdrawForm.withdrawal_reason = resolvedReason;
    withdrawForm.post(route('spmb.admin.withdraw', props.applicant.id), {
        preserveScroll: true,
        onSuccess: () => {
            showWithdrawModal.value = false;
        },
    });
};

const restoreApplicant = () => {
    if (confirm(`Aktifkan kembali pendaftaran ${props.applicant.full_name} (${props.applicant.registration_number}) ke status sebelumnya?`)) {
        router.post(route('spmb.admin.restore', props.applicant.id), {}, {
            preserveScroll: true,
        });
    }
};

const enrollForm = useForm({
    classroom_id: '',
});

const normalizeCategoryValue = (cat) => {
    if (cat === 'external_umum' || cat === 'external' || !cat) {
        return 'eksternal_umum';
    }
    return cat;
};

// Form: Edit Biodata oleh Admin / Panitia
const editBiodataForm = useForm({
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
    academic_year: props.applicant.academic_year || props.setting?.academic_year || '2027/2028',
    is_inden: Boolean(props.applicant.is_inden),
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

const openEditBiodataModal = () => {
    editBiodataForm.full_name = props.applicant.full_name || '';
    editBiodataForm.nickname = props.applicant.nickname || '';
    editBiodataForm.gender = props.applicant.gender || 'L';
    editBiodataForm.nik = props.applicant.nik || '';
    editBiodataForm.nisn = props.applicant.nisn || '';
    editBiodataForm.birth_place = props.applicant.birth_place || '';
    editBiodataForm.birth_date = toDateInputValue(props.applicant.birth_date);
    editBiodataForm.religion = props.applicant.religion || 'Islam';
    editBiodataForm.child_order = props.applicant.child_order || 1;
    editBiodataForm.total_siblings = props.applicant.total_siblings || 1;
    editBiodataForm.academic_year = props.applicant.academic_year || props.setting?.academic_year || '2027/2028';
    editBiodataForm.is_inden = Boolean(props.applicant.is_inden);
    editBiodataForm.category = normalizeCategoryValue(props.applicant.category);
    editBiodataForm.previous_school = props.applicant.previous_school || '';
    editBiodataForm.special_notes = props.applicant.special_notes || '';
    editBiodataForm.father_name = props.applicant.father_name || '';
    editBiodataForm.father_nik = props.applicant.father_nik || '';
    editBiodataForm.father_phone = props.applicant.father_phone || '';
    editBiodataForm.father_job = props.applicant.father_job || '';
    editBiodataForm.father_education = props.applicant.father_education || '';
    editBiodataForm.mother_name = props.applicant.mother_name || '';
    editBiodataForm.mother_nik = props.applicant.mother_nik || '';
    editBiodataForm.mother_phone = props.applicant.mother_phone || '';
    editBiodataForm.mother_job = props.applicant.mother_job || '';
    editBiodataForm.mother_education = props.applicant.mother_education || '';
    editBiodataForm.parent_phone = props.applicant.parent_phone || '';
    editBiodataForm.address = props.applicant.address || '';
    editBiodataForm.rt = props.applicant.rt || '';
    editBiodataForm.rw = props.applicant.rw || '';
    editBiodataForm.village = props.applicant.village || '';
    editBiodataForm.district = props.applicant.district || '';
    editBiodataForm.city = props.applicant.city || '';
    editBiodataForm.postal_code = props.applicant.postal_code || '';
    editBiodataForm.photo = null;
    editBiodataForm.clearErrors();
    showEditBiodataModal.value = true;
};

const submitEditBiodata = () => {
    if (!editBiodataForm.father_name && !editBiodataForm.mother_name) {
        alert('Mohon isi setidaknya salah satu nama orang tua (Ayah atau Ibu).');
        return;
    }
    editBiodataForm.post(route('spmb.admin.update-biodata', props.applicant.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            showEditBiodataModal.value = false;
            editBiodataForm.photo = null;
        },
    });
};

// Form: Reset Password Akun Orang Tua
const resetPasswordForm = useForm({
    new_password: props.applicant.parent_phone || '',
});

const submitResetPassword = () => {
    resetPasswordForm.post(route('spmb.admin.reset-password', props.applicant.id), {
        preserveScroll: true,
        onSuccess: () => {
            showResetPasswordModal.value = false;
        },
    });
};

// Form: Atur Jadwal
const defaultSelectionDate = toDateInputValue(props.setting?.selection_date);
const scheduleForm = useForm({
    observation_date: toDateInputValue(props.applicant.observation_date) || defaultSelectionDate,
    observation_time: props.applicant.observation_time || '08:00 - 10:00 WIB',
    observation_location: props.applicant.observation_location || (isSmp.value ? 'Gedung SMP Namira Kota Probolinggo' : 'Ruang Konseling & Bermain SD Namira'),
    psychotest_date: toDateInputValue(props.applicant.psychotest_date) || toDateInputValue(props.applicant.observation_date) || defaultSelectionDate,
    psychotest_time: props.applicant.psychotest_time || (isSmp.value ? '10:00 - 12:00 WIB' : '08:00 - 11:30 WIB'),
    psychotest_location: props.applicant.psychotest_location || (isSmp.value ? 'Gedung SMP Namira Kota Probolinggo' : 'Aula Pertemuan SD Namira'),
    schedule_notes: props.applicant.schedule_notes || '',
});

const openScheduleModal = () => {
    const fallbackDate = toDateInputValue(props.setting?.selection_date);
    scheduleForm.observation_date = toDateInputValue(props.applicant.observation_date) || fallbackDate;
    scheduleForm.observation_time = props.applicant.observation_time || '08:00 - 10:00 WIB';
    scheduleForm.observation_location = props.applicant.observation_location || (isSmp.value ? 'Gedung SMP Namira Kota Probolinggo' : 'Ruang Konseling & Bermain SD Namira');
    scheduleForm.psychotest_date = toDateInputValue(props.applicant.psychotest_date) || toDateInputValue(props.applicant.observation_date) || fallbackDate;
    scheduleForm.psychotest_time = props.applicant.psychotest_time || (isSmp.value ? '10:00 - 12:00 WIB' : '08:00 - 11:30 WIB');
    scheduleForm.psychotest_location = props.applicant.psychotest_location || (isSmp.value ? 'Gedung SMP Namira Kota Probolinggo' : 'Aula Pertemuan SD Namira');
    scheduleForm.schedule_notes = props.applicant.schedule_notes || '';
    scheduleForm.clearErrors();
    showScheduleModal.value = true;
};

const submitSchedule = () => {
    scheduleForm.post(route('spmb.admin.set-schedule', props.applicant.id), {
        preserveScroll: true,
        onSuccess: () => showScheduleModal.value = false,
    });
};

// Form: Evaluasi & Hasil
const evaluationForm = useForm({
    evaluation_result: props.applicant.evaluation_result || 'accepted',
    evaluation_notes: props.applicant.evaluation_notes || '',
    evaluation_document: null,
    academic_score: props.applicant.academic_score_details?.academic_score ?? props.applicant.academic_score_details?.bahasa_indonesia ?? '',
    wawancara_notes: props.applicant.academic_score_details?.wawancara ?? '',
    mengaji_notes: props.applicant.academic_score_details?.mengaji ?? '',
});

const submitEvaluation = () => {
    evaluationForm.post(route('spmb.admin.save-evaluation', props.applicant.id), {
        preserveScroll: true,
        onSuccess: () => showEvaluationModal.value = false,
    });
};

const dpPercentage = computed(() => Number(props.setting?.min_down_payment_percentage ?? 60));
const isFullPaymentOnly = computed(() => dpPercentage.value >= 100);

const resolveFee = (val, fallback) => (val !== null && val !== undefined && val !== '' ? Number(val) : fallback);
const defaultUnitFee = computed(() => resolveFee(props.setting?.admission_fee_total, 8500000));
const isApplicantFreeAdmission = computed(() => {
    const fee = props.applicant?.total_admission_fee;
    return fee !== null && fee !== undefined && fee !== '' && Number(fee) <= 0;
});
const isReceiptAvailable = computed(() => (
    ['partial_paid', 'fully_paid', 'enrolled'].includes(props.applicant?.status)
    || !!props.applicant?.admission_payment_verified_at
    || !!props.applicant?.settlement_payment_verified_at
));

// Form: Virtual Account Bank Jatim
const vaForm = useForm({
    virtual_account_number: props.applicant.virtual_account_number || '',
    total_admission_fee: resolveFee(props.applicant.total_admission_fee, defaultUnitFee.value),
    min_down_payment: isFullPaymentOnly.value
        ? resolveFee(props.applicant.total_admission_fee, defaultUnitFee.value)
        : resolveFee(props.applicant.min_down_payment, defaultUnitFee.value * (dpPercentage.value / 100)),
    down_payment_deadline: isFullPaymentOnly.value ? '' : toDateInputValue(props.applicant.down_payment_deadline),
    full_payment_deadline: toDateInputValue(props.applicant.full_payment_deadline),
});

const isFreeFeeModal = computed(() => (
    vaForm.total_admission_fee !== ''
    && vaForm.total_admission_fee !== null
    && vaForm.total_admission_fee !== undefined
    && Number(vaForm.total_admission_fee) <= 0
));

const setFreeAdmissionPreset = () => {
    vaForm.total_admission_fee = 0;
    vaForm.min_down_payment = 0;
    vaForm.down_payment_deadline = '';
};

const openVaModal = () => {
    const resolvedTotal = resolveFee(props.applicant.total_admission_fee, defaultUnitFee.value);
    vaForm.virtual_account_number = props.applicant.virtual_account_number || '';
    vaForm.total_admission_fee = resolvedTotal;
    vaForm.min_down_payment = (isFullPaymentOnly.value || resolvedTotal <= 0)
        ? resolvedTotal
        : resolveFee(props.applicant.min_down_payment, resolvedTotal * (dpPercentage.value / 100));
    vaForm.down_payment_deadline = (isFullPaymentOnly.value || resolvedTotal <= 0) ? '' : toDateInputValue(props.applicant.down_payment_deadline);
    vaForm.full_payment_deadline = toDateInputValue(props.applicant.full_payment_deadline);
    vaForm.clearErrors();
    showVaModal.value = true;
};

const submitVa = () => {
    const feeVal = vaForm.total_admission_fee === '' || vaForm.total_admission_fee === null
        ? ''
        : Number(vaForm.total_admission_fee);

    if (feeVal !== '' && feeVal <= 0) {
        vaForm.total_admission_fee = 0;
        vaForm.min_down_payment = 0;
        vaForm.down_payment_deadline = '';
    } else if (isFullPaymentOnly.value && feeVal !== '') {
        vaForm.min_down_payment = feeVal;
        vaForm.down_payment_deadline = '';
    }

    vaForm.post(route('spmb.admin.set-va', props.applicant.id), {
        preserveScroll: true,
        onSuccess: () => showVaModal.value = false,
    });
};

// Form: Verifikasi Bayar Daftar Ulang
const smpBreakdownState = ref(resolveInitialSmpBreakdownState(props.applicant, props.setting));

const paymentForm = useForm({
    paid_admission_amount: isFullPaymentOnly.value
        ? resolveFee(props.applicant.paid_admission_amount, resolveFee(props.applicant.total_admission_fee, defaultUnitFee.value))
        : resolveFee(props.applicant.paid_admission_amount, resolveFee(props.applicant.min_down_payment, 0)),
    admission_payment_status: (isFullPaymentOnly.value || props.applicant.status === 'partial_paid') ? 'paid' : 'partial', // partial or paid
    fee_breakdown: null,
});

const openPaymentModal = (preferredStatus = null) => {
    const resolvedTotal = resolveFee(props.applicant.total_admission_fee, defaultUnitFee.value);
    const isPaid = isFullPaymentOnly.value || preferredStatus === 'paid' || props.applicant.status === 'partial_paid';
    paymentForm.admission_payment_status = isPaid ? 'paid' : 'partial';
    paymentForm.paid_admission_amount = isPaid
        ? resolvedTotal
        : resolveFee(props.applicant.min_down_payment, resolvedTotal * (dpPercentage.value / 100));

    if (isSmp.value) {
        smpBreakdownState.value = resolveInitialSmpBreakdownState(props.applicant, props.setting);
    }

    showPaymentModal.value = true;
};

const handleSmpBreakdownTotal = (total) => {
    paymentForm.paid_admission_amount = total;
};

const setPresetAmount = (type) => {
    const resolvedTotal = resolveFee(props.applicant.total_admission_fee, defaultUnitFee.value);
    if (type === 'partial' && !isFullPaymentOnly.value) {
        paymentForm.admission_payment_status = 'partial';
        paymentForm.paid_admission_amount = resolveFee(props.applicant.min_down_payment, resolvedTotal * (dpPercentage.value / 100));
    } else {
        paymentForm.admission_payment_status = 'paid';
        paymentForm.paid_admission_amount = resolvedTotal;
    }
};

const submitPayment = () => {
    paymentForm.fee_breakdown = isSmp.value
        ? {
            with_alumni_discount: smpBreakdownState.value.withAlumniDiscount,
            with_sibling_discount: smpBreakdownState.value.withSiblingDiscount,
            with_mahad: smpBreakdownState.value.withMahad,
            treasurer_name: smpBreakdownState.value.treasurerName,
            items: smpBreakdownState.value.items,
        }
        : null;

    paymentForm.post(route('spmb.admin.verify-admission-payment', props.applicant.id), {
        preserveScroll: true,
        onSuccess: () => showPaymentModal.value = false,
    });
};

// Verifikasi QRIS Biaya Pendaftaran
const verifyQrisPayment = () => {
    if (confirm(`Verifikasi pembayaran QRIS pendaftaran untuk ${props.applicant.full_name}?`)) {
        router.post(route('spmb.admin.verify-payment', props.applicant.id));
    }
};

// Konversi ke Siswa Aktif
const enrollStudent = () => {
    showEnrollModal.value = true;
};

const submitEnrollStudent = () => {
    enrollForm.post(route('spmb.admin.enroll-student', props.applicant.id), {
        preserveScroll: true,
        onSuccess: () => showEnrollModal.value = false,
    });
};

const page = usePage();
const canDelete = computed(() => {
    const roles = page.props.auth?.user?.roles || [];
    const role = page.props.auth?.user?.role;
    return roles.includes('super_admin_yayasan') || 
           roles.includes('admin_yayasan') || 
           roles.includes('admin_unit') || 
           ['super_admin_yayasan', 'admin_yayasan', 'admin_unit'].includes(role);
});

const deleteApplicant = () => {
    if (confirm(`PERINGATAN: Apakah Anda yakin ingin MENGHAPUS PERMANEN data calon siswa ${props.applicant.full_name} (${props.applicant.registration_number})?\n\nTindakan ini akan menghapus data pendaftaran dan seluruh berkas file yang tersimpan.`)) {
        router.delete(route('spmb.admin.destroy', props.applicant.id));
    }
};

const formatRupiah = (amount) => {
    if (amount === null || amount === undefined || amount === '') return 'Rp 0';
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(amount));
};
</script>

<template>
    <Head :title="`Detail Pendaftar - ${applicant.full_name}`" />

    <div>
        <div class="space-y-6 max-w-6xl mx-auto">
            
            <!-- Breadcrumbs & Back -->
            <div class="flex items-center justify-between">
                <Link 
                    :href="route('spmb.admin.index', { unit_id: applicant?.unit_id })"
                    class="inline-flex items-center gap-2 text-xs font-bold text-slate-600 dark:text-slate-400 hover:text-emerald-600 transition"
                >
                    <ArrowLeftIcon class="w-4 h-4" />
                    <span>Kembali ke Daftar Calon Siswa</span>
                </Link>

                <div class="flex items-center gap-2">
                    <a 
                        :href="applicant.wa_link"
                        target="_blank"
                        class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition shadow"
                    >
                        <ChatBubbleLeftRightIcon class="w-4 h-4" />
                        <span>Chat WhatsApp Ortu</span>
                    </a>

                    <a
                        v-if="isReceiptAvailable"
                        :href="route('spmb.applicant.print-receipt', applicant.id)"
                        target="_blank"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-teal-700 hover:bg-teal-600 text-white text-xs font-bold transition shadow"
                    >
                        <ArrowDownTrayIcon class="w-3.5 h-3.5 text-amber-300" />
                        <span>Kwitansi (PDF)</span>
                    </a>

                    <a 
                        :href="route('spmb.applicant.print-card', applicant.id)"
                        target="_blank"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 text-xs font-semibold transition border border-slate-300 dark:border-slate-700"
                    >
                        <ArrowDownTrayIcon class="w-3.5 h-3.5" />
                        <span>Kartu Peserta (PDF)</span>
                    </a>
                </div>
            </div>

            <!-- Header Card with Status & Action Highlights -->
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 sm:p-8 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-6">
                <div class="flex items-center gap-4">
                    <div class="w-16 h-20 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 overflow-hidden shrink-0">
                        <img v-if="applicant.photo_url" :src="applicant.photo_url" class="w-full h-full object-cover">
                        <div v-else class="w-full h-full flex items-center justify-center text-xs text-slate-400">Foto</div>
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-1.5 mb-1">
                            <span class="font-mono font-bold text-xs text-emerald-700 dark:text-emerald-400">
                                {{ applicant.registration_number }}
                            </span>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-extrabold font-mono border"
                                :class="isFutureInden
                                    ? 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-700'
                                    : 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'"
                            >
                                TA {{ applicantAcademicYear }}
                            </span>
                            <span
                                v-if="applicant.is_inden"
                                class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-purple-100 text-purple-800 border border-purple-200 dark:bg-purple-950/60 dark:text-purple-300 dark:border-purple-700"
                            >
                                Jalur Inden
                            </span>
                            <span 
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                :class="['internal_tk', 'internal_sd', 'internal_kb', 'internal'].includes(applicant.category) ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'"
                            >
                                {{ applicant.category_label || (['internal_tk', 'internal_sd', 'internal_kb', 'internal'].includes(applicant.category) ? (isSmp ? 'Alumni SD Namira' : (isTkKb ? 'Internal KB Namira' : 'Alumni TK Namira')) : 'Umum') }}
                            </span>
                        </div>
                        <h2 class="text-xl font-black text-slate-900 dark:text-white">
                            {{ applicant.full_name }}
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Wali: <strong class="text-slate-700 dark:text-slate-300">{{ applicant.father_name || applicant.mother_name }}</strong> 
                            ({{ applicant.parent_phone }})
                        </p>
                    </div>
                </div>

                <!-- Action Toolbar for Panitia -->
                <div class="flex flex-wrap items-center gap-2">
                    <!-- 0. Tombol Aktifkan Kembali (Jika Berstatus Mengundurkan Diri) -->
                    <button
                        v-if="isWithdrawn"
                        @click="restoreApplicant"
                        type="button"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow transition"
                    >
                        <ArrowUturnLeftIcon class="w-4 h-4" />
                        <span>Aktifkan Kembali</span>
                    </button>

                    <template v-if="!isInactive">
                        <!-- 1. Tombol Verifikasi QRIS -->
                        <button 
                            v-if="!applicant.registration_payment_verified_at"
                            @click="verifyQrisPayment"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold shadow"
                        >
                            <CheckCircleIcon class="w-4 h-4" />
                            <span>Verifikasi QRIS Pendaftaran</span>
                        </button>

                        <!-- 2. Tombol Atur Jadwal -->
                        <button 
                            @click="openScheduleModal"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow"
                        >
                            <CalendarDaysIcon class="w-4 h-4" />
                            <span>{{ applicant.observation_date ? 'Ubah Jadwal Seleksi' : 'Atur Jadwal Seleksi' }}</span>
                        </button>

                        <!-- 3. Tombol Evaluasi / Hasil -->
                        <button 
                            @click="showEvaluationModal = true"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-purple-700 hover:bg-purple-600 text-white text-xs font-bold shadow-xs transition"
                        >
                            <ClipboardDocumentCheckIcon class="w-4 h-4" />
                            <span>Input Hasil Evaluasi</span>
                        </button>

                        <!-- 4. Tombol Virtual Account -->
                        <button 
                            v-if="['accepted', 'partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status)"
                            @click="openVaModal"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-teal-700 hover:bg-teal-600 text-white text-xs font-bold shadow-xs transition"
                        >
                            <CreditCardIcon class="w-4 h-4" />
                            <span>{{ isSmp ? 'Nomor VA' : 'Nomor VA Bank Jatim' }}</span>
                        </button>

                        <!-- 5. Tombol Verifikasi Bayar Daftar Ulang -->
                        <button 
                            v-if="['accepted', 'partial_paid'].includes(applicant.status)"
                            @click="openPaymentModal()"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-bold shadow-xs transition"
                        >
                            <CreditCardIcon class="w-4 h-4" />
                            <span>Verifikasi Daftar Ulang</span>
                        </button>

                        <!-- 6. Tombol Konversi Siswa Resmi -->
                        <button 
                            v-if="['accepted', 'partial_paid', 'fully_paid'].includes(applicant.status) && applicant.status !== 'enrolled'"
                            @click="enrollStudent"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#064e3b] hover:bg-emerald-800 text-white text-xs font-bold shadow-xs transition"
                        >
                            <AcademicCapIcon class="w-4 h-4 text-[#fbbf24]" />
                            <span>Pindahkan ke Data Siswa Aktif</span>
                        </button>

                        <!-- 6b. Tombol Tandai Mengundurkan Diri (Selama Masih Dalam Proses) -->
                        <button
                            v-if="canWithdraw"
                            @click="openWithdrawModal"
                            type="button"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-orange-50 dark:bg-orange-950/50 hover:bg-orange-100 dark:hover:bg-orange-900/60 text-orange-800 dark:text-orange-300 border border-orange-300 dark:border-orange-700 text-xs font-bold shadow-xs transition"
                            title="Tandai pendaftar mengundurkan diri (bebaskan kuota & simpan arsip pembayaran)"
                        >
                            <ArrowRightOnRectangleIcon class="w-4 h-4" />
                            <span>Tandai Mundur</span>
                        </button>
                    </template>

                    <!-- 7. Tombol Edit Biodata -->
                    <button 
                        @click="openEditBiodataModal"
                        type="button"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 border border-slate-300 dark:border-slate-700 text-xs font-bold shadow-xs transition"
                    >
                        <PencilSquareIcon class="w-4 h-4 text-emerald-600" />
                        <span>Edit Biodata</span>
                    </button>

                    <!-- 8. Tombol Reset Password Ortu -->
                    <button 
                        @click="showResetPasswordModal = true"
                        type="button"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-50 dark:bg-amber-950/50 hover:bg-amber-100 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-800 text-xs font-bold shadow-xs transition"
                    >
                        <KeyIcon class="w-4 h-4" />
                        <span>Reset Password Ortu</span>
                    </button>

                    <!-- 9. Tombol Hapus Data Pendaftar (Super Admin & Admin) -->
                    <button 
                        v-if="canDelete"
                        @click="deleteApplicant"
                        type="button"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold shadow-xs transition"
                        title="Hapus Data Calon Siswa Secara Permanen"
                    >
                        <TrashIcon class="w-4 h-4" />
                        <span>Hapus Pendaftar</span>
                    </button>
                </div>
            </div>

            <!-- Banner Status Mengundurkan Diri -->
            <div
                v-if="isWithdrawn"
                class="bg-orange-50/90 dark:bg-orange-950/30 border border-orange-300 dark:border-orange-800 rounded-3xl p-5 sm:p-6 shadow-sm flex flex-col sm:flex-row sm:items-start justify-between gap-4"
            >
                <div class="flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-2xl bg-orange-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                        <ExclamationTriangleIcon class="w-5 h-5" />
                    </div>
                    <div class="space-y-1 text-xs">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-sm font-black text-orange-950 dark:text-orange-200">
                                Status: Mengundurkan Diri (Kuota Aktif Dibebaskan)
                            </h3>
                            <span
                                v-if="applicant.status_before_withdrawal"
                                class="px-2 py-0.5 rounded-full bg-white dark:bg-slate-900 border border-orange-200 dark:border-orange-800 text-[10px] font-bold text-orange-800 dark:text-orange-300"
                            >
                                Status sebelumnya: {{ applicant.status_before_withdrawal }}
                            </span>
                        </div>
                        <p class="text-orange-900 dark:text-orange-200 font-semibold">
                            Alasan: {{ applicant.withdrawal_reason || '-' }}
                        </p>
                        <p v-if="applicant.withdrawal_notes" class="text-orange-800/90 dark:text-orange-300/90 italic">
                            Catatan Panitia: {{ applicant.withdrawal_notes }}
                        </p>
                        <p class="text-[11px] text-orange-800/80 dark:text-orange-300/80">
                            Dicatat pada <strong>{{ formatIndonesianDate(applicant.withdrawn_at) || '-' }}</strong>
                            <span v-if="applicant.withdrawn_by?.name"> oleh <strong>{{ applicant.withdrawn_by.name }}</strong></span>.
                            Biaya pendaftaran yang sudah dibayarkan berstatus <strong>hangus (non-refundable)</strong> dan seluruh bukti bayar tetap tersimpan sebagai arsip keuangan.
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="restoreApplicant"
                    class="shrink-0 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition shadow-xs"
                >
                    <ArrowUturnLeftIcon class="w-4 h-4" />
                    <span>Batalkan Mundur / Aktifkan</span>
                </button>
            </div>

            <!-- Grid 2 Kolom: Detail Biodata & Dokumen -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                
                <!-- Kolom Kiri: Biodata Lengkap (2 cols) -->
                <div class="lg:col-span-2 space-y-6">
                    
                    <!-- Biodata Calon Siswa -->
                    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-sm">
                        <div class="flex items-center justify-between mb-4 border-b border-slate-100 dark:border-slate-800 pb-2">
                            <h3 class="text-xs font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">
                                A. Identitas Calon Siswa
                            </h3>
                            <button
                                type="button"
                                @click="openEditBiodataModal"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-[11px] font-bold transition"
                            >
                                <PencilSquareIcon class="w-3.5 h-3.5" />
                                <span>Edit Biodata</span>
                            </button>
                        </div>

                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-3 text-xs">
                            <div>
                                <dt class="text-slate-400">Target Tahun Ajaran Masuk</dt>
                                <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">
                                    TA {{ applicantAcademicYear }}
                                    <span v-if="isFutureInden" class="ml-1 px-1.5 py-0.5 rounded bg-purple-100 text-purple-800 font-sans text-[10px] font-extrabold">Inden Mendatang</span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Jalur Pendaftaran</dt>
                                <dd class="font-bold text-slate-800 dark:text-slate-200">{{ applicant.is_inden ? 'Jalur Inden' : 'Jalur Umum (Reguler)' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Nama Lengkap</dt>
                                <dd class="font-bold text-slate-800 dark:text-slate-200">{{ applicant.full_name }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Nama Panggilan</dt>
                                <dd class="font-medium text-slate-800 dark:text-slate-200">{{ applicant.nickname || '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Jenis Kelamin</dt>
                                <dd class="font-medium text-slate-800 dark:text-slate-200">{{ applicant.gender === 'L' ? 'Laki-laki' : 'Perempuan' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Tempat, Tanggal Lahir</dt>
                                <dd class="font-medium text-slate-800 dark:text-slate-200">{{ applicant.birth_place }}, {{ formatIndonesianDate(applicant.birth_date) || '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">NIK Calon Siswa</dt>
                                <dd class="font-mono text-slate-800 dark:text-slate-200">{{ applicant.nik || '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Asal TK / Sekolah</dt>
                                <dd class="font-medium text-slate-800 dark:text-slate-200">{{ applicant.previous_school || '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Anak Ke / Jumlah Saudara</dt>
                                <dd class="font-medium text-slate-800 dark:text-slate-200">Anak ke-{{ applicant.child_order || 1 }} dari {{ applicant.total_siblings || 1 }} bersaudara</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-slate-400">Catatan Khusus / Riwayat</dt>
                                <dd class="text-slate-700 dark:text-slate-300 italic">{{ applicant.special_notes || 'Tidak ada catatan khusus.' }}</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Biodata Orang Tua -->
                    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-sm">
                        <div class="flex items-center justify-between mb-4 border-b border-slate-100 dark:border-slate-800 pb-2">
                            <h3 class="text-xs font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">
                                B. Data Orang Tua & Domisili
                            </h3>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="showResetPasswordModal = true"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/60 hover:bg-amber-100 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800 text-[11px] font-bold transition"
                                >
                                    <KeyIcon class="w-3.5 h-3.5" />
                                    <span>Reset Password</span>
                                </button>
                                <button
                                    type="button"
                                    @click="openEditBiodataModal"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-[11px] font-bold transition"
                                >
                                    <PencilSquareIcon class="w-3.5 h-3.5" />
                                    <span>Edit Data Ortu</span>
                                </button>
                            </div>
                        </div>

                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-3 text-xs">
                            <div>
                                <dt class="text-slate-400">Nama Ayah</dt>
                                <dd class="font-bold text-slate-800 dark:text-slate-200">{{ applicant.father_name || '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Pekerjaan Ayah</dt>
                                <dd class="font-medium text-slate-800 dark:text-slate-200">{{ applicant.father_job || '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Nama Ibu</dt>
                                <dd class="font-bold text-slate-800 dark:text-slate-200">{{ applicant.mother_name || '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Pekerjaan Ibu</dt>
                                <dd class="font-medium text-slate-800 dark:text-slate-200">{{ applicant.mother_job || '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Nomor WhatsApp Akun</dt>
                                <dd class="font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ applicant.parent_phone }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Alamat Lengkap</dt>
                                <dd class="text-slate-800 dark:text-slate-200">{{ applicant.address }}</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Dua Agenda Offline Card -->
                    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-sm space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100 dark:border-slate-800">
                            <h3 class="text-xs font-bold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider">
                                C. Jadwal Agenda Offline
                            </h3>
                            <span
                                v-if="isSameSelectionDay && !isSmp"
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-[10px] font-bold"
                            >
                                <CheckCircleIcon class="w-3.5 h-3.5" />
                                <span>Observasi Dasar &amp; Psikotes Bersamaan (Satu Hari)</span>
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                                <strong class="text-emerald-700 dark:text-emerald-400 block mb-1.5 font-bold">{{ isSmp ? '1. Seleksi Akademik (B. Indonesia & MTK)' : '1. Observasi Dasar Anak' }}</strong>
                                <p class="text-slate-700 dark:text-slate-300">Tgl: <strong>{{ formatIndonesianDate(effectiveObservationDate) || 'Belum diatur' }}</strong></p>
                                <p class="text-slate-700 dark:text-slate-300">Jam: {{ applicant.observation_time || 'Akan diinfokan via WA' }}</p>
                                <p class="text-slate-700 dark:text-slate-300">Ruang: {{ applicant.observation_location || (isSdKraksaan ? 'Gedung SD Namira Kraksaan' : '-') }}</p>
                            </div>

                            <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                                <strong class="text-amber-700 dark:text-amber-400 block mb-1.5 font-bold">{{ isSmp ? '2. Observasi Calon Murid (Wawancara & Mengaji)' : '2. Psikotes Calon Siswa' }}</strong>
                                <p class="text-slate-700 dark:text-slate-300">Tgl: <strong>{{ formatIndonesianDate(effectivePsychotestDate) || 'Belum diatur' }}</strong></p>
                                <p class="text-slate-700 dark:text-slate-300">Jam: {{ applicant.psychotest_time || 'Akan diinfokan via WA' }}</p>
                                <p class="text-slate-700 dark:text-slate-300">Ruang: {{ applicant.psychotest_location || (isSdKraksaan ? 'Gedung SD Namira Kraksaan' : '-') }}</p>
                            </div>
                        </div>

                        <!-- Nilai Seleksi Akademik & Observasi jika ada -->
                        <div v-if="applicant.academic_score_details" class="p-3.5 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 text-xs text-indigo-900 dark:text-indigo-300 space-y-1.5">
                            <strong class="block font-bold">Hasil Penilaian Seleksi & Observasi:</strong>
                            <div class="text-[11px]">
                                Nilai Tes Akademik: <strong>{{ applicant.academic_score_details.academic_score ?? applicant.academic_score_details.bahasa_indonesia ?? '-' }}</strong>
                            </div>
                            <div v-if="applicant.academic_score_details.wawancara" class="text-[11px]">
                                Observasi Wawancara: <em>{{ applicant.academic_score_details.wawancara }}</em>
                            </div>
                            <div v-if="applicant.academic_score_details.mengaji" class="text-[11px]">
                                Observasi Mengaji: <em>{{ applicant.academic_score_details.mengaji }}</em>
                            </div>
                        </div>

                        <div v-if="applicant.evaluation_notes" class="p-3.5 rounded-xl bg-purple-50 dark:bg-purple-950/40 border border-purple-200 dark:border-purple-800 text-xs text-purple-900 dark:text-purple-300">
                            <strong>Catatan Evaluasi / Observasi:</strong> {{ applicant.evaluation_notes }}
                        </div>
                    </div>

                    <!-- Pratinjau Rincian Biaya Pendidikan SD Namira Kraksaan (TP 2027/2028) di Panel Admin -->
                    <div
                        v-if="isSdKraksaan && !isFutureInden"
                        class="bg-white dark:bg-slate-900 border border-emerald-200 dark:border-emerald-900 rounded-3xl p-6 shadow-sm space-y-4"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100 dark:border-slate-800">
                            <div>
                                <h3 class="text-xs font-bold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider">
                                    Rincian Biaya Pendidikan SD Namira Kraksaan (TP 2027/2028)
                                </h3>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Pratinjau rincian biaya yang tampil di <strong>Portal Orang Tua</strong> khusus bagi pendaftar yang pembayarannya sudah terverifikasi.
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <span
                                    v-if="sdKraksaanFeeGuide"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-[10px] font-bold"
                                >
                                    <CheckCircleIcon class="w-3.5 h-3.5" />
                                    <span>Aktif di Portal Ortu</span>
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 border border-amber-200 text-amber-800 text-[10px] font-bold"
                                >
                                    <ClockIcon class="w-3.5 h-3.5" />
                                    <span>Menunggu Verifikasi Bayar</span>
                                </span>
                                <a
                                    v-if="sdKraksaanFeeGuide"
                                    :href="route('spmb.applicant.print-fee-guide', applicant.id)"
                                    target="_blank"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[#064e3b] hover:bg-emerald-800 text-white text-[11px] font-bold transition shadow-2xs"
                                >
                                    <ArrowDownTrayIcon class="w-3.5 h-3.5 text-amber-300" />
                                    <span>Lihat / Unduh PDF</span>
                                </a>
                            </div>
                        </div>

                        <template v-if="sdKraksaanFeeGuide">
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                                    <span class="text-[10px] text-slate-500 uppercase font-bold block">Total ({{ sdKraksaanFeeGuide.applicant_gender_label }})</span>
                                    <strong class="text-sm font-black font-mono text-slate-900 dark:text-white">{{ formatRupiah(sdKraksaanFeeGuide.totals.applicant_total) }}*</strong>
                                </div>
                                <div class="p-3 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800">
                                    <span class="text-[10px] text-emerald-700 dark:text-emerald-400 uppercase font-bold block">Formulir Awal</span>
                                    <strong class="text-sm font-black font-mono text-emerald-800 dark:text-emerald-300">{{ formatRupiah(sdKraksaanFeeGuide.totals.already_paid_registration) }} &check;</strong>
                                </div>
                                <div class="p-3 rounded-xl bg-amber-50/80 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800">
                                    <span class="text-[10px] text-amber-800 dark:text-amber-300 uppercase font-bold block">Estimasi Sisa Disiapkan</span>
                                    <strong class="text-sm font-black font-mono text-amber-900 dark:text-amber-200">{{ formatRupiah(sdKraksaanFeeGuide.totals.remaining_estimate) }}*</strong>
                                </div>
                            </div>

                            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
                                <table class="min-w-full text-[11px] divide-y divide-slate-200 dark:divide-slate-700">
                                    <thead class="bg-[#064e3b] text-white uppercase text-[10px]">
                                        <tr>
                                            <th class="px-2.5 py-2 text-center w-8">No</th>
                                            <th class="px-2.5 py-2 text-left">Komponen</th>
                                            <th class="px-2.5 py-2 text-right">Putra</th>
                                            <th class="px-2.5 py-2 text-right">Putri</th>
                                            <th class="px-2.5 py-2 text-left">Tahapan</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                                        <tr v-for="item in sdKraksaanFeeGuide.initial_items" :key="item.key">
                                            <td class="px-2.5 py-2 text-center font-bold text-slate-500">{{ item.no }}</td>
                                            <td class="px-2.5 py-2">
                                                <strong class="text-slate-900 dark:text-slate-100 block">{{ item.label }}</strong>
                                                <span v-if="item.sublabel" class="text-[10px] text-slate-500">{{ item.sublabel }}</span>
                                            </td>
                                            <template v-if="item.is_tbd">
                                                <td colspan="2" class="px-2.5 py-2 text-center italic text-slate-500">Sesuai penerbit</td>
                                            </template>
                                            <template v-else>
                                                <td class="px-2.5 py-2 text-right font-mono whitespace-nowrap" :class="sdKraksaanFeeGuide.applicant_gender === 'L' ? 'bg-emerald-50/70 dark:bg-emerald-950/30 font-extrabold text-emerald-800 dark:text-emerald-300' : 'text-slate-700 dark:text-slate-300'">{{ formatRupiah(item.putra) }}</td>
                                                <td class="px-2.5 py-2 text-right font-mono whitespace-nowrap" :class="sdKraksaanFeeGuide.applicant_gender === 'P' ? 'bg-emerald-50/70 dark:bg-emerald-950/30 font-extrabold text-emerald-800 dark:text-emerald-300' : 'text-slate-700 dark:text-slate-300'">{{ formatRupiah(item.putri) }}</td>
                                            </template>
                                            <td class="px-2.5 py-2 text-slate-600 dark:text-slate-300">
                                                {{ item.stage }}
                                                <span v-if="item.is_paid" class="ml-1 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] font-bold">Lunas</span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-[11px] text-slate-600 dark:text-slate-300">
                                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                                    <strong class="text-slate-900 dark:text-white block">2. SPP &amp; Bekal Sehat: {{ formatRupiah(sdKraksaanFeeGuide.monthly_spp.amount) }}/bln</strong>
                                    <span>{{ sdKraksaanFeeGuide.monthly_spp.due_note }}</span>
                                </div>
                                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                                    <strong class="text-slate-900 dark:text-white block">3. Tabungan &amp; Komite: {{ formatRupiah(sdKraksaanFeeGuide.monthly_savings.total) }}/bln</strong>
                                    <span>Rihlah Rp 15.000 &bull; Tutup Tahun Rp 10.000 &bull; Komite Rp 5.000</span>
                                </div>
                            </div>
                        </template>

                        <div v-else class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-300">
                            Rincian biaya TP 2027/2028 akan otomatis muncul di <strong>Portal Orang Tua</strong> dan di panel ini setelah tombol <strong>Verifikasi QRIS Pendaftaran</strong> diklik.
                        </div>
                    </div>

                    <!-- Tagihan & Virtual Account Card -->
                    <div
                        v-if="['accepted', 'partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status)"
                        class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-sm space-y-4"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 dark:border-slate-800 pb-2">
                            <h3 class="text-xs font-bold text-teal-700 dark:text-teal-400 uppercase tracking-wider">
                                D. Ketentuan Daftar Ulang &amp; Nomor VA
                            </h3>
                            <div class="flex items-center gap-1.5">
                                <a
                                    v-if="isReceiptAvailable"
                                    :href="route('spmb.applicant.print-receipt', applicant.id)"
                                    target="_blank"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-bold transition shadow-2xs"
                                >
                                    <ArrowDownTrayIcon class="w-3.5 h-3.5 text-amber-300" />
                                    <span>Cetak Kwitansi (PDF)</span>
                                </a>
                                <button
                                    type="button"
                                    @click="openVaModal"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-teal-50 dark:bg-teal-950/60 hover:bg-teal-100 text-teal-700 dark:text-teal-300 border border-teal-200 dark:border-teal-800 text-[11px] font-bold transition"
                                >
                                    <PencilSquareIcon class="w-3.5 h-3.5" />
                                    <span>Ubah Tagihan / VA</span>
                                </button>
                            </div>
                        </div>

                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            <div>
                                <dt class="text-slate-400">Nomor Virtual Account (VA)</dt>
                                <dd class="font-mono font-bold text-slate-800 dark:text-slate-200 mt-0.5">
                                    {{ applicant.virtual_account_number || (isApplicantFreeAdmission ? 'Tidak diperlukan (Bebas Biaya)' : 'Belum diisi') }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Total Biaya Masuk (Rp)</dt>
                                <dd class="font-bold text-slate-900 dark:text-white mt-0.5 flex flex-wrap items-center gap-2">
                                    <span>{{ formatRupiah(applicant.total_admission_fee) }}</span>
                                    <span
                                        v-if="isApplicantFreeAdmission"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                                    >
                                        Tanggungan Full / Bebas Biaya
                                    </span>
                                </dd>
                            </div>
                            <div v-if="!isFullPaymentOnly && !isApplicantFreeAdmission">
                                <dt class="text-slate-400">Termin 1 (Min {{ dpPercentage }}%)</dt>
                                <dd class="font-bold text-amber-700 dark:text-amber-400 mt-0.5">{{ formatRupiah(applicant.min_down_payment) }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Total Sudah Dibayar</dt>
                                <dd class="font-bold text-emerald-700 dark:text-emerald-400 mt-0.5">
                                    {{ isApplicantFreeAdmission ? 'Lunas (Rp 0 — Bebas Biaya)' : formatRupiah(applicant.paid_admission_amount) }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                </div>

                <!-- Kolom Kanan: Berkas Dokumen Upload (1 col) -->
                <div class="space-y-6">
                    
                    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-sm space-y-4">
                        <h3 class="text-xs font-bold text-slate-800 dark:text-slate-200 uppercase tracking-wider pb-2 border-b border-slate-100 dark:border-slate-800">
                            Berkas Persyaratan
                        </h3>

                        <!-- 1. Pas Foto -->
                        <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 text-xs">
                            <span class="font-bold text-slate-700 dark:text-slate-300 block mb-2">1. Pas Foto Calon Siswa</span>
                            <div class="w-24 h-32 rounded-xl bg-slate-200 dark:bg-slate-700 overflow-hidden border">
                                <img v-if="applicant.photo_url" :src="applicant.photo_url" class="w-full h-full object-cover">
                                <div v-else class="w-full h-full flex items-center justify-center text-slate-400 text-center px-2 text-[10px]">{{ isSmp ? 'Menyusul (Tahap Lanjutan)' : 'Belum ada' }}</div>
                            </div>
                        </div>

                        <!-- 2. Kartu Keluarga -->
                        <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 text-xs flex items-center justify-between">
                            <span class="font-bold text-slate-700 dark:text-slate-300">2. Kartu Keluarga (KK)</span>
                            <a v-if="applicant.family_card_url" :href="applicant.family_card_url" target="_blank" class="text-emerald-600 dark:text-emerald-400 font-bold hover:underline">
                                Buka File &rarr;
                            </a>
                            <span v-else class="text-slate-400 italic text-[11px]">{{ isSmp ? 'Menyusul (Wawancara Ortu)' : 'Belum ada' }}</span>
                        </div>

                        <!-- 3. Akta Lahir -->
                        <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 text-xs flex items-center justify-between">
                            <span class="font-bold text-slate-700 dark:text-slate-300">3. Akta Kelahiran</span>
                            <a v-if="applicant.birth_cert_url" :href="applicant.birth_cert_url" target="_blank" class="text-emerald-600 dark:text-emerald-400 font-bold hover:underline">
                                Buka File &rarr;
                            </a>
                            <span v-else class="text-slate-400 italic text-[11px]">{{ isSmp ? 'Menyusul (Wawancara Ortu)' : 'Belum ada' }}</span>
                        </div>

                        <!-- 4. KTP Ortu -->
                        <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 text-xs flex items-center justify-between">
                            <span class="font-bold text-slate-700 dark:text-slate-300">4. KTP Orang Tua</span>
                            <a v-if="applicant.parent_id_card_url" :href="applicant.parent_id_card_url" target="_blank" class="text-emerald-600 dark:text-emerald-400 font-bold hover:underline">
                                Buka File &rarr;
                            </a>
                            <span v-else class="text-slate-400 italic text-[11px]">{{ isSmp ? 'Menyusul (Wawancara Ortu)' : 'Belum ada' }}</span>
                        </div>

                        <!-- 5. Bukti QRIS / Transfer Pendaftaran Awal -->
                        <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 text-xs">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="font-bold text-slate-700 dark:text-slate-300">5. Bukti Bayar Pendaftaran (Awal)</span>
                                <span 
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                    :class="applicant.registration_payment_verified_at ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-amber-100 text-amber-800'"
                                >
                                    {{ applicant.registration_payment_verified_at ? 'Valid' : 'Menunggu Cek' }}
                                </span>
                            </div>
                            <a v-if="applicant.registration_payment_proof_url" :href="applicant.registration_payment_proof_url" target="_blank" class="text-emerald-600 dark:text-emerald-400 font-bold hover:underline block text-center py-1 bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700 mt-2">
                                Lihat Bukti Transfer Registrasi &rarr;
                            </a>
                            <span v-else class="text-slate-400 italic block mt-1">Belum ada berkas</span>
                        </div>

                        <!-- Mode 100% Langsung: 1 Kotak Bukti Daftar Ulang (Lunas 100%) -->
                        <div v-if="isFullPaymentOnly" class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 text-xs">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="font-bold text-slate-700 dark:text-slate-300">6. Bukti Daftar Ulang (Lunas 100%)</span>
                                <span 
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                    :class="applicant.settlement_payment_verified_at || applicant.admission_payment_verified_at || ['fully_paid', 'enrolled'].includes(applicant.status)
                                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                                        : ((applicant.settlement_payment_proof_url || applicant.re_registration_payment_proof_url) ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600 dark:bg-slate-700 dark:text-slate-300')"
                                >
                                    {{ applicant.settlement_payment_verified_at || applicant.admission_payment_verified_at || ['fully_paid', 'enrolled'].includes(applicant.status)
                                        ? 'Lunas 100%'
                                        : ((applicant.settlement_payment_proof_url || applicant.re_registration_payment_proof_url) ? 'Menunggu Cek' : 'Belum Ada') }}
                                </span>
                            </div>
                            <a
                                v-if="applicant.settlement_payment_proof_url || applicant.re_registration_payment_proof_url"
                                :href="applicant.settlement_payment_proof_url || applicant.re_registration_payment_proof_url"
                                target="_blank"
                                class="text-emerald-700 dark:text-emerald-400 font-bold hover:underline block text-center py-1 bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700 mt-2"
                            >
                                Periksa Bukti Transfer (100%) &rarr;
                            </a>
                            <span v-else class="text-slate-400 italic block mt-1">
                                {{ ['accepted', 'partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status) ? 'Menunggu upload dari orang tua' : 'Belum tahap daftar ulang' }}
                            </span>
                        </div>

                        <!-- Mode Termin (< 100%): 2 Kotak (Termin 1 + Termin 2 Pelunasan) -->
                        <template v-else>
                            <!-- 6. Bukti Bayar Daftar Ulang: Termin 1 -->
                            <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 text-xs">
                                <div class="flex items-center justify-between mb-1.5">
                                    <span class="font-bold text-slate-700 dark:text-slate-300">6. Bukti Daftar Ulang: Termin 1 (DP {{ dpPercentage }}%)</span>
                                    <span 
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                        :class="applicant.admission_payment_verified_at ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : (applicant.re_registration_payment_proof_url ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600 dark:bg-slate-700 dark:text-slate-300')"
                                    >
                                        {{ applicant.admission_payment_verified_at ? 'Terverifikasi' : (applicant.re_registration_payment_proof_url ? 'Menunggu Cek' : 'Belum Ada') }}
                                    </span>
                                </div>
                                <a v-if="applicant.re_registration_payment_proof_url" :href="applicant.re_registration_payment_proof_url" target="_blank" class="text-teal-700 dark:text-teal-400 font-bold hover:underline block text-center py-1 bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700 mt-2">
                                    Periksa Bukti Termin 1 &rarr;
                                </a>
                                <span v-else class="text-slate-400 italic block mt-1">{{ ['accepted', 'partial_paid', 'fully_paid', 'enrolled'].includes(applicant.status) ? 'Menunggu upload dari orang tua' : 'Belum tahap daftar ulang' }}</span>
                            </div>

                            <!-- 7. Bukti Bayar Daftar Ulang: Termin 2 (Pelunasan 100%) -->
                            <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 text-xs">
                                <div class="flex items-center justify-between mb-1.5">
                                    <span class="font-bold text-slate-700 dark:text-slate-300">7. Bukti Pelunasan: Termin 2 (100%)</span>
                                    <span 
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                        :class="applicant.settlement_payment_verified_at || applicant.status === 'fully_paid' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : (applicant.settlement_payment_proof_url ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600 dark:bg-slate-700 dark:text-slate-300')"
                                    >
                                        {{ applicant.settlement_payment_verified_at || applicant.status === 'fully_paid' ? 'Lunas 100%' : (applicant.settlement_payment_proof_url ? 'Menunggu Cek' : 'Belum Ada') }}
                                    </span>
                                </div>
                                <a v-if="applicant.settlement_payment_proof_url" :href="applicant.settlement_payment_proof_url" target="_blank" class="text-indigo-700 dark:text-indigo-400 font-bold hover:underline block text-center py-1 bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700 mt-2">
                                    Periksa Bukti Pelunasan &rarr;
                                </a>
                                <span v-else class="text-slate-400 italic block mt-1">
                                    {{ applicant.status === 'partial_paid' ? 'Menunggu pelunasan dari orang tua' : (applicant.status === 'fully_paid' ? 'Lunas sekaligus pada pembayaran awal' : 'Belum tahap pelunasan') }}
                                </span>
                            </div>
                        </template>

                        <!-- Riwayat Histori Transaksi Pembayaran -->
                        <div v-if="applicant.payment_history && applicant.payment_history.length > 0" class="p-3.5 rounded-2xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-xs space-y-2">
                            <span class="font-bold text-emerald-950 dark:text-emerald-300 block">Riwayat Transaksi Angsuran:</span>
                            <div v-for="(hist, idx) in applicant.payment_history" :key="idx" class="p-2 rounded-xl bg-white dark:bg-slate-800 border border-emerald-100 dark:border-slate-700 text-[11px] space-y-0.5">
                                <div class="flex items-center justify-between font-bold">
                                    <span class="text-slate-800 dark:text-slate-200">{{ hist.title }}</span>
                                    <span class="px-1.5 py-0.5 rounded text-[10px]" :class="hist.status === 'verified' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'">
                                        {{ hist.status === 'verified' ? 'Valid' : 'Pending' }}
                                    </span>
                                </div>
                                <div class="text-slate-500 text-[10px]">Waktu Unggah: {{ hist.uploaded_at ? new Date(hist.uploaded_at).toLocaleString('id-ID') : '-' }}</div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <!-- ================= MODAL 1: ATUR JADWAL ================= -->
            <div v-if="showScheduleModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
                <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Atur Jadwal Observasi & Psikotes</h3>
                    
                    <div class="space-y-3 text-xs">
                        <div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 space-y-2">
                            <strong class="text-emerald-800 dark:text-emerald-300 block">1. Jadwal Observasi Dasar</strong>
                            <div class="grid grid-cols-2 gap-2">
                                <input v-model="scheduleForm.observation_date" type="date" class="bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs">
                                <input v-model="scheduleForm.observation_time" type="text" placeholder="Jam pelaksanaan" class="bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs">
                            </div>
                            <input v-model="scheduleForm.observation_location" type="text" placeholder="Ruangan / Lokasi" class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs">
                        </div>

                        <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 space-y-2">
                            <strong class="text-amber-800 dark:text-amber-300 block">2. Jadwal Psikotes Anak</strong>
                            <div class="grid grid-cols-2 gap-2">
                                <input v-model="scheduleForm.psychotest_date" type="date" class="bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs">
                                <input v-model="scheduleForm.psychotest_time" type="text" placeholder="Jam pelaksanaan" class="bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs">
                            </div>
                            <input v-model="scheduleForm.psychotest_location" type="text" placeholder="Ruangan / Lokasi" class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs">
                        </div>

                        <div>
                            <label class="block text-slate-400 mb-1">Catatan Tambahan untuk Orang Tua</label>
                            <textarea v-model="scheduleForm.schedule_notes" rows="2" placeholder="Contoh: Harap membawa pensil warna dan berpakaian rapi" class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg p-2 text-xs"></textarea>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" @click="showScheduleModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:text-slate-700">
                            Batal
                        </button>
                        <button type="button" @click="submitSchedule" class="px-5 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold hover:bg-indigo-500 shadow">
                            Simpan & Terbitkan Jadwal
                        </button>
                    </div>
                </div>
            </div>

            <!-- ================= MODAL 2: INPUT EVALUASI ================= -->
            <div v-if="showEvaluationModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
                <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Input Hasil Seleksi & Evaluasi</h3>

                    <div class="space-y-3 text-xs">
                        <div>
                            <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Hasil Keputusan Seleksi</label>
                            <select v-model="evaluationForm.evaluation_result" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                                <option value="accepted">★ Diterima (Lulus)</option>
                                <option value="reserve">Cadangan</option>
                                <option value="rejected">Belum Diterima</option>
                            </select>
                        </div>

                        <div>
                            <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Catatan Hasil Observasi / Psikolog</label>
                            <textarea v-model="evaluationForm.evaluation_notes" rows="2" placeholder="Catatan umum kesiapan belajar anak..." class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl p-2.5 text-xs text-slate-900 dark:text-white"></textarea>
                        </div>

                        <!-- Nilai Seleksi Akademik & Observasi (Khusus SMP) -->
                        <div v-if="isSmp" class="p-3 rounded-2xl bg-indigo-50/70 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 space-y-2.5">
                            <span class="block font-bold text-indigo-950 dark:text-indigo-300 text-xs">Penilaian Seleksi Akademik & Observasi:</span>
                            
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-600 dark:text-slate-400 mb-0.5">Nilai Tes Akademik (0-100)</label>
                                <input v-model="evaluationForm.academic_score" type="number" min="0" max="100" placeholder="Masukkan skor tunggal (0-100)..." class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 dark:text-white">
                            </div>

                            <div>
                                <label class="block text-[10px] font-semibold text-slate-600 dark:text-slate-400 mb-0.5">Catatan Observasi Wawancara</label>
                                <input v-model="evaluationForm.wawancara_notes" type="text" placeholder="Catatan karakter & kesiapan..." class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 dark:text-white">
                            </div>

                            <div>
                                <label class="block text-[10px] font-semibold text-slate-600 dark:text-slate-400 mb-0.5">Catatan Observasi Mengaji</label>
                                <input v-model="evaluationForm.mengaji_notes" type="text" placeholder="Kelancaran membaca Al-Qur'an..." class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 dark:text-white">
                            </div>
                        </div>

                        <div>
                            <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Unggah Dokumen Rapor / Hasil Evaluasi (PDF)</label>
                            <input type="file" accept=".pdf,.jpg,.jpeg,.png" @change="evaluationForm.evaluation_document = $event.target.files[0]" class="w-full text-xs text-slate-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-purple-100 file:text-purple-700">
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" @click="showEvaluationModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:text-slate-700">
                            Batal
                        </button>
                        <button type="button" @click="submitEvaluation" class="px-5 py-2 rounded-xl bg-purple-600 text-white text-xs font-bold hover:bg-purple-500 shadow">
                            Simpan Hasil Evaluasi
                        </button>
                    </div>
                </div>
            </div>

            <!-- ================= MODAL 3: VIRTUAL ACCOUNT ================= -->
            <div v-if="showVaModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
                <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ isSmp ? 'Nomor Virtual Account (VA) & Ketentuan' : 'Nomor Virtual Account Bank Jatim & Ketentuan' }}</h3>
                        <button type="button" @click="showVaModal = false" class="text-slate-400 hover:text-slate-600">
                            <XMarkIcon class="w-5 h-5" />
                        </button>
                    </div>

                    <div v-if="Object.keys(vaForm.errors).length > 0" class="rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 px-3 py-2 text-xs text-rose-700 dark:text-rose-300 space-y-0.5">
                        <p v-for="(msg, field) in vaForm.errors" :key="field">{{ msg }}</p>
                    </div>

                    <div class="space-y-3 text-xs">
                        <div>
                            <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">
                                {{ isSmp ? 'Nomor Virtual Account (VA)' : 'Nomor Virtual Account (VA) Bank Jatim' }}
                                <span class="text-[11px] font-normal" :class="isFreeFeeModal ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400'">
                                    {{ isFreeFeeModal ? '(Opsional untuk tagihan Rp 0)' : '(Wajib jika biaya > Rp 0)' }}
                                </span>
                            </label>
                            <input v-model="vaForm.virtual_account_number" type="text" placeholder="Contoh: 9881029100889901 (boleh kosong jika Rp 0)" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-mono font-bold text-emerald-700 dark:text-emerald-400">
                            <p v-if="vaForm.errors.virtual_account_number" class="text-rose-600 text-[11px] mt-1">{{ vaForm.errors.virtual_account_number }}</p>
                        </div>

                        <div class="grid gap-3" :class="(isFullPaymentOnly || isFreeFeeModal) ? 'grid-cols-1' : 'grid-cols-2'">
                            <div>
                                <div class="flex items-center justify-between gap-2 mb-1">
                                    <label class="font-medium text-slate-700 dark:text-slate-300">Total Biaya Masuk (Rp)</label>
                                    <button
                                        type="button"
                                        @click="setFreeAdmissionPreset"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-bold transition"
                                        :class="isFreeFeeModal
                                            ? 'bg-emerald-600 text-white'
                                            : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800'"
                                    >
                                        Bebas Biaya / Rp 0
                                    </button>
                                </div>
                                <input v-model.number="vaForm.total_admission_fee" type="number" min="0" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                                <p v-if="vaForm.errors.total_admission_fee" class="text-rose-600 text-[11px] mt-1">{{ vaForm.errors.total_admission_fee }}</p>
                            </div>
                            <div v-if="!isFullPaymentOnly && !isFreeFeeModal">
                                <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Termin 1 - Min {{ dpPercentage }}% (Rp)</label>
                                <input v-model.number="vaForm.min_down_payment" type="number" min="0" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                                <p v-if="vaForm.errors.min_down_payment" class="text-rose-600 text-[11px] mt-1">{{ vaForm.errors.min_down_payment }}</p>
                            </div>
                        </div>

                        <div v-if="isFreeFeeModal" class="rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 p-3 text-[11px] text-emerald-800 dark:text-emerald-300 leading-relaxed">
                            <strong>Mode Tanggungan Full (Rp 0):</strong> Nomor VA bersifat opsional, dan status calon siswa otomatis menjadi <strong>Lunas 100% (Bebas Biaya)</strong> sehingga orang tua tidak diminta mengunggah bukti transfer.
                        </div>

                        <div v-if="!isFreeFeeModal" class="grid gap-3" :class="isFullPaymentOnly ? 'grid-cols-1' : 'grid-cols-2'">
                            <div v-if="!isFullPaymentOnly">
                                <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Batas Bayar Termin 1</label>
                                <input v-model="vaForm.down_payment_deadline" type="date" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">{{ isFullPaymentOnly ? 'Batas Pembayaran Daftar Ulang (100%)' : 'Batas Pelunasan 100%' }}</label>
                                <input v-model="vaForm.full_payment_deadline" type="date" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" @click="showVaModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:text-slate-700">
                            Batal
                        </button>
                        <button type="button" :disabled="vaForm.processing" @click="submitVa" class="px-5 py-2 rounded-xl bg-teal-600 text-white text-xs font-bold hover:bg-teal-500 disabled:opacity-50 shadow">
                            {{ vaForm.processing ? 'Menyimpan...' : 'Simpan Data VA' }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- ================= MODAL 4: VERIFIKASI DAFTAR ULANG ================= -->
            <div v-if="showPaymentModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm overflow-y-auto">
                <div class="bg-white dark:bg-slate-900 rounded-3xl w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4 my-6" :class="isSmp ? 'max-w-xl' : 'max-w-md'">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Verifikasi Pembayaran Daftar Ulang</h3>

                    <!-- Tautan Cek Bukti yang Terunggah -->
                    <div class="space-y-2 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700 text-xs">
                        <span class="font-bold text-slate-700 dark:text-slate-300 block">Bukti Transfer yang Tersedia:</span>
                        <div class="flex flex-col gap-1.5 text-[11px]">
                            <div v-if="isFullPaymentOnly" class="flex items-center justify-between">
                                <span>Pembayaran Daftar Ulang (100%):</span>
                                <a v-if="applicant.settlement_payment_proof_url || applicant.re_registration_payment_proof_url" :href="applicant.settlement_payment_proof_url || applicant.re_registration_payment_proof_url" target="_blank" class="font-bold text-emerald-600 hover:underline">
                                    Buka File &rarr;
                                </a>
                                <span v-else class="text-slate-400 italic">Belum ada</span>
                            </div>
                            <template v-else>
                                <div class="flex items-center justify-between">
                                    <span>1. Termin 1 (DP {{ dpPercentage }}%):</span>
                                    <a v-if="applicant.re_registration_payment_proof_url" :href="applicant.re_registration_payment_proof_url" target="_blank" class="font-bold text-teal-600 hover:underline">
                                        Buka File &rarr;
                                    </a>
                                    <span v-else class="text-slate-400 italic">Belum ada</span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span>2. Termin 2 (Pelunasan):</span>
                                    <a v-if="applicant.settlement_payment_proof_url" :href="applicant.settlement_payment_proof_url" target="_blank" class="font-bold text-indigo-600 hover:underline">
                                        Buka File &rarr;
                                    </a>
                                    <span v-else class="text-slate-400 italic">Belum ada</span>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="space-y-3 text-xs">
                        <div>
                            <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Status Pembayaran</label>
                            <select v-model="paymentForm.admission_payment_status" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs">
                                <option v-if="!isFullPaymentOnly" value="partial">Pembayaran Termin 1 (Minimal {{ dpPercentage }}%)</option>
                                <option value="paid">Lunas 100% (Tuntas)</option>
                            </select>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="font-medium text-slate-700 dark:text-slate-300">Nominal Masuk (Rp)</label>
                                <div class="flex items-center gap-1.5 text-[10px]">
                                    <template v-if="!isFullPaymentOnly">
                                        <button type="button" @click="setPresetAmount('partial')" class="text-teal-700 dark:text-teal-400 font-bold hover:underline">Preset DP {{ dpPercentage }}%</button>
                                        <span class="text-slate-300">|</span>
                                    </template>
                                    <button type="button" @click="setPresetAmount('paid')" class="text-emerald-700 dark:text-emerald-400 font-bold hover:underline">Preset Lunas 100%</button>
                                </div>
                            </div>
                            <input v-model="paymentForm.paid_admission_amount" type="number" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold text-emerald-600">
                        </div>

                        <SmpBreakdownEditor
                            v-if="isSmp"
                            v-model="smpBreakdownState"
                            :applicant="applicant"
                            :setting="setting"
                            @update:total="handleSmpBreakdownTotal"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" @click="showPaymentModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:text-slate-700">
                            Batal
                        </button>
                        <button type="button" @click="submitPayment" class="px-5 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-500 shadow">
                            Konfirmasi Pembayaran
                        </button>
                    </div>
                </div>
            </div>

            <!-- ================= MODAL 5: EDIT BIODATA CALON SISWA ================= -->
            <div v-if="showEditBiodataModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm overflow-y-auto">
                <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-2xl w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 my-8 max-h-[90vh] overflow-y-auto space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Biodata & Data Orang Tua</h3>
                            <p class="text-xs text-slate-500">Perbaiki kesalahan ketik biodata, kategori pendaftar, atau nomor WhatsApp akun tanpa menghapus data.</p>
                        </div>
                        <button type="button" @click="showEditBiodataModal = false" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700">
                            <XMarkIcon class="w-5 h-5" />
                        </button>
                    </div>

                    <form @submit.prevent="submitEditBiodata" class="space-y-4 text-xs">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Lengkap Calon Siswa *</label>
                                <input v-model="editBiodataForm.full_name" type="text" required class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Panggilan</label>
                                <input v-model="editBiodataForm.nickname" type="text" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Kelamin *</label>
                                <select v-model="editBiodataForm.gender" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                                    <option value="L">Laki-laki</option>
                                    <option value="P">Perempuan</option>
                                </select>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tempat Lahir *</label>
                                <input v-model="editBiodataForm.birth_place" type="text" required class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Lahir *</label>
                                <input v-model="editBiodataForm.birth_date" type="date" required class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">NIK Anak</label>
                                <input v-model="editBiodataForm.nik" type="text" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-mono text-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">NISN</label>
                                <input v-model="editBiodataForm.nisn" type="text" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-mono text-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tahun Ajaran Masuk *</label>
                                <select v-model="editBiodataForm.academic_year" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-mono font-bold text-slate-900 dark:text-white">
                                    <option v-for="yr in academicYearOptions" :key="yr" :value="yr">TA {{ yr }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jalur Pendaftaran *</label>
                                <select v-model="editBiodataForm.is_inden" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                                    <option :value="false">Jalur Umum (Reguler)</option>
                                    <option :value="true">Jalur Inden</option>
                                </select>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori Pendaftar *</label>
                                <select v-model="editBiodataForm.category" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                                    <option :value="isSmp ? 'internal_sd' : (isTkKb ? 'internal_kb' : 'internal_tk')">{{ isSmp ? 'Alumni SD Namira (Internal)' : (isTkKb ? 'Internal KB / Daycare Namira' : 'Alumni TK Namira (Internal)') }}</option>
                                    <option value="eksternal_umum">Pendaftar Umum (Eksternal)</option>
                                </select>
                                <p v-if="editBiodataForm.errors.category" class="text-rose-600 text-[11px] mt-1">{{ editBiodataForm.errors.category }}</p>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Asal Sekolah</label>
                                <input v-model="editBiodataForm.previous_school" type="text" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Ayah / Wali</label>
                                <input v-model="editBiodataForm.father_name" type="text" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                                <p v-if="editBiodataForm.errors.father_name" class="text-rose-600 text-[11px] mt-1">{{ editBiodataForm.errors.father_name }}</p>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pekerjaan Ayah</label>
                                <input v-model="editBiodataForm.father_job" type="text" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Ibu / Wali</label>
                                <input v-model="editBiodataForm.mother_name" type="text" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pekerjaan Ibu</label>
                                <input v-model="editBiodataForm.mother_job" type="text" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor WhatsApp Akun Ortu (Login) *</label>
                                <input v-model="editBiodataForm.parent_phone" type="text" required class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-mono font-bold text-emerald-700 dark:text-emerald-400">
                                <p v-if="editBiodataForm.errors.parent_phone" class="text-rose-600 text-[11px] mt-1">{{ editBiodataForm.errors.parent_phone }}</p>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Alamat Lengkap *</label>
                                <textarea v-model="editBiodataForm.address" rows="2" required class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl p-2.5 text-xs text-slate-900 dark:text-white"></textarea>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Ganti Pas Foto 3x4 (Opsional)</label>
                                <input type="file" accept=".jpg,.jpeg,.png" @change="editBiodataForm.photo = $event.target.files[0]" class="w-full text-xs text-slate-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-100 file:text-emerald-800">
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                            <button type="button" @click="showEditBiodataModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:text-slate-700">
                                Batal
                            </button>
                            <button type="submit" :disabled="editBiodataForm.processing" class="px-5 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-500 shadow">
                                {{ editBiodataForm.processing ? 'Menyimpan...' : 'Simpan Biodata' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ================= MODAL 6: RESET PASSWORD ORANG TUA ================= -->
            <div v-if="showResetPasswordModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
                <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Reset Password Akun Orang Tua</h3>
                        <button type="button" @click="showResetPasswordModal = false" class="p-1 rounded-lg text-slate-400 hover:text-slate-700">
                            <XMarkIcon class="w-5 h-5" />
                        </button>
                    </div>

                    <p class="text-xs text-slate-500 leading-relaxed">
                        Atur ulang password login Portal SPMB untuk orang tua dari <strong>{{ applicant.full_name }}</strong> (No. WA Login: <span class="font-mono font-bold text-emerald-600">{{ applicant.parent_phone }}</span>).
                    </p>

                    <form @submit.prevent="submitResetPassword" class="space-y-3 text-xs">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="font-semibold text-slate-700 dark:text-slate-300">Password Baru (Minimal 6 Karakter)</label>
                                <button
                                    type="button"
                                    @click="resetPasswordForm.new_password = applicant.parent_phone"
                                    class="text-[11px] font-bold text-emerald-600 hover:underline"
                                >
                                    Samakan dengan No. WA
                                </button>
                            </div>
                            <input
                                v-model="resetPasswordForm.new_password"
                                type="text"
                                required
                                minlength="6"
                                class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-mono font-bold text-slate-900 dark:text-white"
                            >
                            <p v-if="resetPasswordForm.errors.new_password" class="text-rose-600 text-[11px] mt-1">{{ resetPasswordForm.errors.new_password }}</p>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                            <button type="button" @click="showResetPasswordModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:text-slate-700">
                                Batal
                            </button>
                            <button type="submit" :disabled="resetPasswordForm.processing" class="px-5 py-2 rounded-xl bg-amber-600 text-white text-xs font-bold hover:bg-amber-500 shadow">
                                {{ resetPasswordForm.processing ? 'Mereset...' : 'Simpan Password Baru' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ================= MODAL 7: KONVERSI KE SISWA AKTIF & PENEMPATAN KELAS ================= -->
            <div v-if="showEnrollModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
                <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <AcademicCapIcon class="w-5 h-5 text-emerald-600" />
                            <span>Konversi ke Siswa Aktif</span>
                        </h3>
                        <button type="button" @click="showEnrollModal = false" class="p-1 rounded-lg text-slate-400 hover:text-slate-700">
                            <XMarkIcon class="w-5 h-5" />
                        </button>
                    </div>

                    <div v-if="isFutureInden" class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-[11px] text-amber-900 dark:text-amber-300 leading-relaxed">
                        <strong>Perhatian Inden Mendatang:</strong> Calon siswa ini mendaftar untuk <strong>TA {{ applicantAcademicYear }}</strong>. Pastikan Anda memang ingin meresmikannya sebagai Siswa Aktif sekarang.
                    </div>

                    <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                        Pindahkan <strong>{{ applicant.full_name }}</strong> ke Data Siswa Aktif <strong>{{ applicant.unit?.name || 'Namira' }}</strong>. Sistem akan otomatis membuat NIS, memberikan akses Portal Siswa, dan mencatat pembayaran daftar ulang ke Transaksi Keuangan.
                    </p>

                    <form @submit.prevent="submitEnrollStudent" class="space-y-3 text-xs">
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Penempatan Kelas (Opsional)</label>
                            <select
                                v-model="enrollForm.classroom_id"
                                class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold text-slate-900 dark:text-white"
                            >
                                <option value="">-- Tempatkan Kelas Nanti --</option>
                                <option v-for="cls in classrooms" :key="cls.id" :value="cls.id">
                                    {{ cls.name }} (Tingkat {{ cls.level }})
                                </option>
                            </select>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                            <button type="button" @click="showEnrollModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:text-slate-700">
                                Batal
                            </button>
                            <button type="submit" :disabled="enrollForm.processing" class="px-5 py-2 rounded-xl bg-emerald-700 text-white text-xs font-bold hover:bg-emerald-600 shadow">
                                {{ enrollForm.processing ? 'Memproses...' : 'Resmikan Siswa Aktif' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ================= MODAL 8: TANDAI MENGUNDURKAN DIRI ================= -->
            <div v-if="showWithdrawModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
                <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <ArrowRightOnRectangleIcon class="w-5 h-5 text-orange-600" />
                            <span>Tandai Mengundurkan Diri</span>
                        </h3>
                        <button type="button" @click="showWithdrawModal = false" class="p-1 rounded-lg text-slate-400 hover:text-slate-700">
                            <XMarkIcon class="w-5 h-5" />
                        </button>
                    </div>

                    <div class="p-3.5 rounded-xl bg-orange-50 dark:bg-orange-950/40 border border-orange-200 dark:border-orange-800 text-[11px] text-orange-900 dark:text-orange-200 space-y-1 leading-relaxed">
                        <p>
                            Pendaftar <strong>{{ applicant.full_name }}</strong> (<span class="font-mono">{{ applicant.registration_number }}</span>) akan dipindahkan ke status <strong>Mengundurkan Diri</strong>.
                        </p>
                        <ul class="list-disc pl-4 space-y-0.5">
                            <li>Kuota aktif SPMB akan otomatis kembali tersedia.</li>
                            <li>Biaya pendaftaran yang sudah dibayar tercatat <strong>hangus (non-refundable)</strong> dan bukti bayar tetap tersimpan sebagai arsip.</li>
                            <li>Dapat diaktifkan kembali sewaktu-waktu jika terjadi kekeliruan.</li>
                        </ul>
                    </div>

                    <form @submit.prevent="submitWithdraw" class="space-y-3 text-xs">
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Alasan Mengundurkan Diri</label>
                            <select
                                v-model="withdrawPreset"
                                class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-semibold text-slate-900 dark:text-white focus:ring-orange-500 focus:border-orange-500"
                            >
                                <option v-for="reason in withdrawalReasonPresets" :key="reason" :value="reason">
                                    {{ reason }}
                                </option>
                            </select>
                        </div>

                        <div v-if="withdrawPreset === 'Lainnya'">
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tuliskan Alasan Lainnya</label>
                            <input
                                v-model="withdrawCustomReason"
                                type="text"
                                required
                                maxlength="150"
                                placeholder="Contoh: Memilih sekolah yang lebih dekat rumah"
                                class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:ring-orange-500 focus:border-orange-500"
                            >
                        </div>

                        <p v-if="withdrawForm.errors.withdrawal_reason" class="text-rose-600 text-[11px]">
                            {{ withdrawForm.errors.withdrawal_reason }}
                        </p>

                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Panitia (Opsional)</label>
                            <textarea
                                v-model="withdrawForm.withdrawal_notes"
                                rows="3"
                                maxlength="1000"
                                placeholder="Contoh: Orang tua mengonfirmasi via WhatsApp sudah diterima di SDN ..."
                                class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:ring-orange-500 focus:border-orange-500"
                            ></textarea>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                            <button type="button" @click="showWithdrawModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:text-slate-700">
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="withdrawForm.processing"
                                class="px-5 py-2 rounded-xl bg-orange-600 text-white text-xs font-bold hover:bg-orange-500 disabled:opacity-50 shadow"
                            >
                                {{ withdrawForm.processing ? 'Menyimpan...' : 'Simpan Status Mundur' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</template>
