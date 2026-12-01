<script setup>
import { ref, watch, computed } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useMediaQuery } from '@vueuse/core';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

defineOptions({ layout: AuthenticatedLayout });
const isDesktop = useMediaQuery('(min-width: 768px)');
import Pagination from '@/Components/Pagination.vue';
import { toDateInputValue, formatIndonesianDate } from '@/Utils/dateHelper';
import { resolveInitialSmpBreakdownState } from '@/Utils/spmbSmpBreakdown';
import SmpBreakdownEditor from '@/Components/SPMB/SmpBreakdownEditor.vue';
import { 
    MagnifyingGlassIcon, 
    FunnelIcon, 
    Cog6ToothIcon, 
    CheckCircleIcon,
    ClockIcon,
    CalendarDaysIcon,
    EyeIcon,
    ArrowDownTrayIcon,
    ArrowUpTrayIcon,
    ExclamationTriangleIcon,
    UserGroupIcon,
    ChatBubbleLeftRightIcon,
    DocumentCheckIcon,
    CreditCardIcon,
    AcademicCapIcon,
    XMarkIcon,
    TrashIcon,
    PencilSquareIcon,
    KeyIcon,
    ClipboardDocumentCheckIcon,
    ClipboardIcon,
    LinkIcon,
    ArrowRightOnRectangleIcon,
    ArrowUturnLeftIcon
} from '@heroicons/vue/24/outline';

const props = defineProps({
    applicants: Object,
    stats: Object,
    filters: Object,
    unit: Object,
    setting: {
        type: Object,
        default: null,
    },
    availableUnits: {
        type: Array,
        default: () => [],
    },
    academicYearBreakdown: {
        type: Array,
        default: () => [],
    },
    academicYearOptions: {
        type: Array,
        default: () => [],
    },
    indenMasterList: {
        type: Array,
        default: null,
    },
    indenMasterStats: {
        type: Object,
        default: null,
    },
    privateRegistrationUrl: {
        type: String,
        default: null,
    },
    registrationUrl: {
        type: String,
        default: null,
    },
    isTkKb: {
        type: Boolean,
        default: false,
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
});

const spmbUnits = computed(() => {
    return (props.availableUnits || []).filter((u) => {
        const c = (u.code || '').toUpperCase();
        const n = (u.name || '').toLowerCase();
        return ['SD', 'SD-02', 'SMP', 'TK-KRA', 'TK-DRI', 'KB-KRA', 'KB-DRI', 'TK', 'KB'].includes(c)
            || u.is_tk_kb
            || n.includes('sd')
            || n.includes('smp')
            || n.includes('tk ')
            || n.includes('kb ');
    });
});

const isFutureApplicantYear = (year) => {
    const base = String(props.setting?.academic_year || '2027/2028');
    const target = String(year || base);
    const mBase = base.match(/^(\d{4})\//);
    const mTarget = target.match(/^(\d{4})\//);
    if (!mBase || !mTarget) return false;
    return Number(mTarget[1]) > Number(mBase[1]);
};

const isLinkCopied = ref(false);
const copyPrivateLink = (targetUrl = null) => {
    const urlToCopy = targetUrl || props.privateRegistrationUrl || props.registrationUrl;
    if (!urlToCopy || !navigator?.clipboard) return;
    navigator.clipboard.writeText(urlToCopy).then(() => {
        isLinkCopied.value = true;
        setTimeout(() => { isLinkCopied.value = false; }, 2500);
    });
};

const showIndenModal = ref(false);
const isLoadingIndenList = ref(false);
const indenFilter = ref('all'); // all, unregistered, registered
const indenSearch = ref('');

// Load heavy 62KB Inden Master list on-demand via Inertia::optional() only when modal opens
watch(showIndenModal, (open) => {
    if (open && !Array.isArray(props.indenMasterList)) {
        isLoadingIndenList.value = true;
        router.reload({
            only: ['indenMasterList'],
            preserveState: true,
            preserveScroll: true,
            onFinish: () => { isLoadingIndenList.value = false; },
        });
    }
});

const filteredIndenMaster = computed(() => {
    let list = props.indenMasterList || [];
    if (indenFilter.value === 'registered') {
        list = list.filter((i) => i.is_registered);
    } else if (indenFilter.value === 'unregistered') {
        list = list.filter((i) => !i.is_registered);
    }
    if (indenSearch.value.trim() !== '') {
        const q = indenSearch.value.toLowerCase().trim();
        list = list.filter(
            (i) =>
                (i.full_name || '').toLowerCase().includes(q) ||
                (i.phone || '').includes(q) ||
                (i.previous_school || '').toLowerCase().includes(q)
        );
    }
    return list;
});

const isSmp = computed(() => {
    const name = (props.unit?.name || '').toLowerCase();
    const code = (props.unit?.code || '').toUpperCase();
    return code === 'SMP' || name.includes('smp');
});

const search = ref(props.filters?.search || '');
const academicYear = ref(props.filters?.academic_year || 'all');
const category = ref(props.filters?.category || 'all');
const status = ref(props.filters?.status || 'all');

// Quick Proof Modal
const showProofModal = ref(false);
const activeProofApplicant = ref(null);

const openProofModal = (app) => {
    activeProofApplicant.value = app;
    showProofModal.value = true;
};

// Quick Verify QRIS Registration
const quickVerifyQris = (app) => {
    if (confirm(`Verifikasi pembayaran biaya pendaftaran untuk ${app.full_name}?`)) {
        router.post(route('spmb.admin.verify-payment', app.id), {}, {
            preserveScroll: true,
            onSuccess: () => {
                if (activeProofApplicant.value?.id === app.id) {
                    activeProofApplicant.value.registration_payment_verified_at = new Date().toISOString();
                }
            }
        });
    }
};

const dpPercentage = computed(() => Number(props.setting?.min_down_payment_percentage ?? 60));
const isFullPaymentOnly = computed(() => dpPercentage.value >= 100);

// Quick Admission Payment Modal
const showQuickPaymentModal = ref(false);
const quickPaymentApp = ref(null);
const quickSmpBreakdownState = ref(null);
const quickPaymentForm = useForm({
    paid_admission_amount: 0,
    admission_payment_status: 'partial',
    fee_breakdown: null,
});

const resolveFee = (val, fallback) => (val !== null && val !== undefined && val !== '' ? Number(val) : fallback);

const openQuickPaymentModal = (app, preferredStatus = null) => {
    quickPaymentApp.value = app;
    const isPaid = isFullPaymentOnly.value || preferredStatus === 'paid' || app.status === 'partial_paid';
    const defaultFee = resolveFee(props.setting?.admission_fee_total, 8500000);
    const resolvedTotal = resolveFee(app.total_admission_fee, defaultFee);
    quickPaymentForm.admission_payment_status = isPaid ? 'paid' : 'partial';
    quickPaymentForm.paid_admission_amount = isPaid
        ? resolvedTotal
        : resolveFee(app.min_down_payment, resolvedTotal * (dpPercentage.value / 100));

    if (isSmp.value) {
        quickSmpBreakdownState.value = resolveInitialSmpBreakdownState(app, props.setting);
    } else {
        quickSmpBreakdownState.value = null;
    }

    showQuickPaymentModal.value = true;
};

const handleQuickSmpBreakdownTotal = (total) => {
    quickPaymentForm.paid_admission_amount = total;
};

const setPresetQuickAmount = (type) => {
    if (!quickPaymentApp.value) return;
    const defaultFee = resolveFee(props.setting?.admission_fee_total, 8500000);
    const resolvedTotal = resolveFee(quickPaymentApp.value.total_admission_fee, defaultFee);
    if (type === 'partial' && !isFullPaymentOnly.value) {
        quickPaymentForm.admission_payment_status = 'partial';
        quickPaymentForm.paid_admission_amount = resolveFee(quickPaymentApp.value.min_down_payment, resolvedTotal * (dpPercentage.value / 100));
    } else {
        quickPaymentForm.admission_payment_status = 'paid';
        quickPaymentForm.paid_admission_amount = resolvedTotal;
    }
};

const submitQuickPayment = () => {
    if (!quickPaymentApp.value) return;
    quickPaymentForm.fee_breakdown = isSmp.value && quickSmpBreakdownState.value
        ? {
            with_alumni_discount: quickSmpBreakdownState.value.withAlumniDiscount,
            with_sibling_discount: quickSmpBreakdownState.value.withSiblingDiscount,
            with_mahad: quickSmpBreakdownState.value.withMahad,
            treasurer_name: quickSmpBreakdownState.value.treasurerName,
            items: quickSmpBreakdownState.value.items,
        }
        : null;

    quickPaymentForm.post(route('spmb.admin.verify-admission-payment', quickPaymentApp.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showQuickPaymentModal.value = false;
            showProofModal.value = false;
        }
    });
};

// Quick Enroll Student
const quickEnroll = (app) => {
    const unitName = app.unit?.name || (isSmp.value ? 'SMP Namira' : 'SD Namira');
    if (confirm(`Resmikan calon siswa ${app.full_name} menjadi Siswa Aktif ${unitName}?`)) {
        router.post(route('spmb.admin.enroll-student', app.id), {}, {
            preserveScroll: true,
        });
    }
};

// Bulk Virtual Account (VA) Import Modal
const showVaImportModal = ref(false);
const vaImportStep = ref('upload'); // 'upload' | 'preview'
const vaTemplateOnlyAccepted = ref(true);
const vaTemplateIncludeExisting = ref(false);
const vaImportFile = ref(null);
const vaGlobalDpDeadline = ref('');
const vaGlobalFullDeadline = ref('');
const vaPreviewData = ref(null);
const vaSkipExisting = ref(false);
const vaPreviewLoading = ref(false);
const vaCommitLoading = ref(false);
const vaImportError = ref('');

const vaTemplateDownloadUrl = computed(() => {
    return route('spmb.admin.va-template', {
        unit_id: props.unit?.id,
        only_accepted: vaTemplateOnlyAccepted.value ? 1 : 0,
        include_existing: vaTemplateIncludeExisting.value ? 1 : 0,
        search: search.value || undefined,
        academic_year: academicYear.value !== 'all' ? academicYear.value : undefined,
        category: category.value !== 'all' ? category.value : undefined,
        status: !vaTemplateOnlyAccepted.value && status.value !== 'all' ? status.value : undefined,
    });
});

const openVaImportModal = () => {
    vaImportStep.value = 'upload';
    vaImportFile.value = null;
    vaGlobalDpDeadline.value = '';
    vaGlobalFullDeadline.value = '';
    vaPreviewData.value = null;
    vaSkipExisting.value = false;
    vaImportError.value = '';
    showVaImportModal.value = true;
};

const handleVaFileChange = (event) => {
    const file = event?.target?.files?.[0] || null;
    vaImportFile.value = file;
    vaImportError.value = '';
};

const submitVaPreview = async () => {
    if (!vaImportFile.value) {
        vaImportError.value = 'Silakan pilih file Excel (.xlsx / .xls) atau CSV terlebih dahulu.';
        return;
    }

    vaPreviewLoading.value = true;
    vaImportError.value = '';

    try {
        const formData = new FormData();
        formData.append('unit_id', props.unit?.id || '');
        formData.append('file', vaImportFile.value);
        if (!isFullPaymentOnly.value && vaGlobalDpDeadline.value) {
            formData.append('global_dp_deadline', vaGlobalDpDeadline.value);
        }
        if (vaGlobalFullDeadline.value) {
            formData.append('global_full_deadline', vaGlobalFullDeadline.value);
        }

        const { data } = await window.axios.post(route('spmb.admin.va-import.preview'), formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        vaPreviewData.value = data;
        vaImportStep.value = 'preview';
    } catch (err) {
        vaImportError.value = err?.response?.data?.message || 'Gagal membaca file template VA. Pastikan format file valid.';
    } finally {
        vaPreviewLoading.value = false;
    }
};

const vaRowsToCommit = computed(() => {
    const rows = vaPreviewData.value?.rows || [];
    return rows.filter((row) => {
        if (row.action === 'new') return true;
        if (row.action === 'overwrite') return !vaSkipExisting.value;
        return false;
    });
});

const submitVaCommit = async () => {
    if (vaRowsToCommit.value.length === 0) {
        vaImportError.value = 'Tidak ada baris valid yang siap disimpan.';
        return;
    }

    vaCommitLoading.value = true;
    vaImportError.value = '';

    try {
        await window.axios.post(route('spmb.admin.va-import.commit'), {
            unit_id: props.unit?.id,
            skip_existing: vaSkipExisting.value,
            rows: vaRowsToCommit.value.map((row) => ({
                registration_number: row.registration_number,
                new_va: row.new_va,
                total_admission_fee: row.total_admission_fee ?? 0,
                down_payment_deadline: row.down_payment_deadline || null,
                full_payment_deadline: row.full_payment_deadline || null,
            })),
        });

        showVaImportModal.value = false;
        router.reload({ preserveScroll: true });
    } catch (err) {
        vaImportError.value = err?.response?.data?.message || 'Terjadi kesalahan saat menyimpan data VA.';
    } finally {
        vaCommitLoading.value = false;
    }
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

const deleteApplicant = (app) => {
    if (confirm(`PERINGATAN: Apakah Anda yakin ingin MENGHAPUS PERMANEN data calon siswa ${app.full_name} (${app.registration_number})?\n\nTindakan ini akan menghapus data pendaftar dan seluruh berkas/bukti transfer yang tersimpan.`)) {
        router.delete(route('spmb.admin.destroy', app.id), {
            preserveScroll: true,
        });
    }
};

const normalizeCategoryValue = (cat) => {
    if (cat === 'external_umum' || cat === 'external' || !cat) {
        return 'eksternal_umum';
    }
    return cat;
};

// Quick Edit Biodata Modal from Table
const showEditBiodataModal = ref(false);
const activeEditApp = ref(null);
const editBiodataForm = useForm({
    full_name: '',
    nickname: '',
    gender: 'L',
    nik: '',
    nisn: '',
    birth_place: '',
    birth_date: '',
    religion: 'Islam',
    child_order: 1,
    total_siblings: 1,
    academic_year: '',
    is_inden: false,
    category: 'eksternal_umum',
    previous_school: '',
    special_notes: '',
    father_name: '',
    father_job: '',
    mother_name: '',
    mother_job: '',
    parent_phone: '',
    address: '',
    photo: null,
});

const openEditBiodataModal = (app) => {
    activeEditApp.value = app;
    editBiodataForm.full_name = app.full_name || '';
    editBiodataForm.nickname = app.nickname || '';
    editBiodataForm.gender = app.gender || 'L';
    editBiodataForm.nik = app.nik || '';
    editBiodataForm.nisn = app.nisn || '';
    editBiodataForm.birth_place = app.birth_place || '';
    editBiodataForm.birth_date = toDateInputValue(app.birth_date);
    editBiodataForm.religion = app.religion || 'Islam';
    editBiodataForm.child_order = app.child_order || 1;
    editBiodataForm.total_siblings = app.total_siblings || 1;
    editBiodataForm.academic_year = app.academic_year || props.setting?.academic_year || '2027/2028';
    editBiodataForm.is_inden = Boolean(app.is_inden);
    editBiodataForm.category = normalizeCategoryValue(app.category);
    editBiodataForm.previous_school = app.previous_school || '';
    editBiodataForm.special_notes = app.special_notes || '';
    editBiodataForm.father_name = app.father_name || '';
    editBiodataForm.father_job = app.father_job || '';
    editBiodataForm.mother_name = app.mother_name || '';
    editBiodataForm.mother_job = app.mother_job || '';
    editBiodataForm.parent_phone = app.parent_phone || '';
    editBiodataForm.address = app.address || '';
    editBiodataForm.photo = null;
    editBiodataForm.clearErrors();
    showEditBiodataModal.value = true;
};

const submitEditBiodata = () => {
    if (!activeEditApp.value) return;
    if (!editBiodataForm.father_name && !editBiodataForm.mother_name) {
        alert('Mohon isi setidaknya salah satu nama orang tua (Ayah atau Ibu).');
        return;
    }
    editBiodataForm.post(route('spmb.admin.update-biodata', activeEditApp.value.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            showEditBiodataModal.value = false;
            editBiodataForm.photo = null;
        },
    });
};

const formatRupiah = (amount) => {
    if (!amount) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount);
};

const formatScheduleDate = (dateStr) => {
    if (!dateStr) return '-';
    return formatIndonesianDate(dateStr, { day: 'numeric', month: 'short', year: 'numeric' }) || String(dateStr);
};

let searchTimeout = null;

const applyFilters = () => {
    router.get(route('spmb.admin.index'), {
        unit_id: props.unit?.id || undefined,
        search: search.value || undefined,
        academic_year: academicYear.value !== 'all' ? academicYear.value : undefined,
        category: category.value !== 'all' ? category.value : undefined,
        status: status.value !== 'all' ? status.value : undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

watch(search, () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(applyFilters, 400);
});

watch([academicYear, category, status], () => {
    applyFilters();
});

// Quick Withdraw / Restore Applicant
const showWithdrawModal = ref(false);
const withdrawTargetApp = ref(null);
const withdrawPreset = ref('Diterima di sekolah lain');
const withdrawCustomReason = ref('');
const withdrawForm = useForm({
    withdrawal_reason: 'Diterima di sekolah lain',
    withdrawal_notes: '',
});

const canWithdrawApp = (app) => !['enrolled', 'withdrawn', 'cancelled'].includes(app?.status);

const openWithdrawModal = (app) => {
    withdrawTargetApp.value = app;
    withdrawPreset.value = props.withdrawalReasonPresets?.[0] || 'Diterima di sekolah lain';
    withdrawCustomReason.value = '';
    withdrawForm.withdrawal_reason = withdrawPreset.value;
    withdrawForm.withdrawal_notes = '';
    withdrawForm.clearErrors();
    showWithdrawModal.value = true;
};

const submitWithdraw = () => {
    if (!withdrawTargetApp.value) return;
    const resolvedReason = withdrawPreset.value === 'Lainnya'
        ? withdrawCustomReason.value.trim()
        : withdrawPreset.value;

    if (!resolvedReason) {
        withdrawForm.setError('withdrawal_reason', 'Mohon tuliskan alasan mengundurkan diri.');
        return;
    }

    withdrawForm.withdrawal_reason = resolvedReason;
    withdrawForm.post(route('spmb.admin.withdraw', withdrawTargetApp.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showWithdrawModal.value = false;
            withdrawTargetApp.value = null;
        },
    });
};

const quickRestore = (app) => {
    if (confirm(`Aktifkan kembali pendaftaran ${app.full_name} (${app.registration_number}) ke status sebelumnya?`)) {
        router.post(route('spmb.admin.restore', app.id), {}, {
            preserveScroll: true,
        });
    }
};

const getStatusBadgeClass = (s) => {
    return {
        'submitted': 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 border-amber-300 dark:border-amber-700',
        'verified': 'bg-blue-100 text-blue-800 dark:bg-blue-950/60 dark:text-blue-300 border-blue-300 dark:border-blue-700',
        'scheduled': 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300 border-indigo-300 dark:border-indigo-700',
        'evaluated': 'bg-purple-100 text-purple-800 dark:bg-purple-950/60 dark:text-purple-300 border-purple-300 dark:border-purple-700',
        'accepted': 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border-emerald-300 dark:border-emerald-700',
        'reserve': 'bg-yellow-100 text-yellow-800 dark:bg-yellow-950/60 dark:text-yellow-300 border-yellow-300 dark:border-yellow-700',
        'rejected': 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border-rose-300 dark:border-rose-700',
        'partial_paid': 'bg-teal-100 text-teal-800 dark:bg-teal-950/60 dark:text-teal-300 border-teal-300 dark:border-teal-700',
        'fully_paid': 'bg-green-100 text-green-800 dark:bg-green-950/60 dark:text-green-300 border-green-300 dark:border-green-700',
        'enrolled': 'bg-emerald-200 text-emerald-900 dark:bg-emerald-900/80 dark:text-emerald-200 border-emerald-400 font-bold',
        'withdrawn': 'bg-orange-100 text-orange-800 dark:bg-orange-950/60 dark:text-orange-300 border-orange-300 dark:border-orange-700',
        'cancelled': 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border-slate-300 dark:border-slate-700',
    }[s] || 'bg-slate-100 text-slate-800 border-slate-300';
};
</script>

<template>
    <Head :title="`Data Pendaftar SPMB Inden ${unit?.name || 'Namira'}`" />

    <div>
        <div class="space-y-3 md:space-y-6">
            
            <!-- 📱 MOBILE COMPACT TOP BAR (md:hidden) -->
            <div class="flex md:hidden items-center justify-between gap-2 bg-white dark:bg-slate-900 px-3 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 shadow-2xs">
                <div class="flex items-center gap-2 min-w-0">
                    <div class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0 border border-emerald-200">
                        <UserGroupIcon class="w-4 h-4 stroke-[2.2]" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <h1 class="text-xs font-black text-slate-900 dark:text-white tracking-tight truncate">
                                SPMB Inden {{ unit?.code || '' }}
                            </h1>
                            <span class="px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[9px] font-black">
                                {{ stats.total }}
                            </span>
                        </div>
                        <p class="text-[10px] text-slate-400 truncate leading-none mt-0.5">
                            Seleksi, QRIS & jadwal observasi
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <button
                        type="button"
                        @click="openVaImportModal"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-[10px] font-extrabold transition shadow-2xs"
                    >
                        <ArrowUpTrayIcon class="w-3.5 h-3.5 text-white" />
                        <span>Import VA</span>
                    </button>

                    <a 
                        :href="route('spmb.admin.export', {
                            unit_id: unit?.id,
                            search: search || undefined,
                            academic_year: academicYear !== 'all' ? academicYear : undefined,
                            category: category !== 'all' ? category : undefined,
                            status: status !== 'all' ? status : undefined,
                        })"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[10px] font-extrabold transition shadow-2xs"
                    >
                        <ArrowDownTrayIcon class="w-3.5 h-3.5 text-white" />
                        <span>CSV</span>
                    </a>

                    <Link 
                        :href="route('spmb.admin.settings', { unit_id: unit?.id })"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-[10px] font-extrabold border border-slate-200 dark:border-slate-700"
                    >
                        <Cog6ToothIcon class="w-3.5 h-3.5 text-emerald-700" />
                        <span>Atur</span>
                    </Link>
                </div>
            </div>

            <!-- 🖥️ DESKTOP Top Header & Action Buttons (hidden md:flex) -->
            <div class="hidden md:flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight flex items-center gap-2.5">
                        <UserGroupIcon class="w-7 h-7 text-[#064e3b] dark:text-[#fbbf24]" />
                        <span>Penerimaan Siswa Baru (SPMB — {{ unit?.name || 'Namira' }})</span>
                    </h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                        Kelola seleksi pendaftar, verifikasi pembayaran, jadwal observasi & psikotes, serta penetapan siswa aktif.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <button
                        type="button"
                        @click="openVaImportModal"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold transition shadow-xs"
                    >
                        <ArrowUpTrayIcon class="w-4 h-4 text-white" />
                        <span>Import VA Massal</span>
                    </button>

                    <a 
                        :href="route('spmb.admin.export', {
                            unit_id: unit?.id,
                            search: search || undefined,
                            academic_year: academicYear !== 'all' ? academicYear : undefined,
                            category: category !== 'all' ? category : undefined,
                            status: status !== 'all' ? status : undefined,
                        })"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition shadow-xs"
                    >
                        <ArrowDownTrayIcon class="w-4 h-4 text-white" />
                        <span>Export Excel / CSV</span>
                    </a>

                    <Link 
                        :href="route('spmb.admin.settings', { unit_id: unit?.id })"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 text-xs font-bold transition border border-slate-300 dark:border-slate-700"
                    >
                        <Cog6ToothIcon class="w-4 h-4 text-[#064e3b] dark:text-[#fbbf24]" />
                        <span>Pengaturan & Panitia</span>
                    </Link>
                </div>
            </div>

            <!-- Unit Switcher Pills (SD Kraksaan | SD Kota | SMP | TK/KB) -->
            <div v-if="spmbUnits.length > 1" class="flex flex-wrap items-center gap-2 bg-white dark:bg-slate-900 p-2 rounded-xl border border-slate-200 dark:border-slate-800 shadow-2xs">
                <span class="text-[11px] font-bold text-slate-400 px-2 uppercase tracking-wider">Pilih Unit SPMB:</span>
                <Link
                    v-for="u in spmbUnits"
                    :key="u.id"
                    :href="route('spmb.admin.index', { unit_id: u.id })"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition border inline-flex items-center gap-1.5"
                    :class="unit?.id === u.id
                        ? 'bg-[#064e3b] text-white border-[#064e3b] shadow-2xs'
                        : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100'"
                >
                    <span>{{ u.code === 'SD' ? 'SD Namira Kraksaan' : u.name }} ({{ u.code }})</span>
                    <span
                        v-if="u.is_active === false"
                        class="px-1.5 py-0.5 rounded text-[9px] font-extrabold uppercase"
                        :class="unit?.id === u.id ? 'bg-amber-400 text-slate-950' : 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300'"
                    >
                        Terkunci
                    </span>
                </Link>
            </div>

            <!-- Banner Status TK/KB (Sistem Siap, Terkunci Publik sampai di-Unlock di Pengaturan) -->
            <div v-if="isTkKb" class="bg-amber-50/90 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/70 rounded-xl md:rounded-2xl p-3.5 md:p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 shadow-2xs">
                <div class="flex items-start sm:items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-amber-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                        <LinkIcon class="w-5 h-5" />
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs md:text-sm font-extrabold text-amber-950 dark:text-amber-200 leading-tight flex flex-wrap items-center gap-2">
                            <span>Formulir SPMB {{ unit?.name }}</span>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase"
                                :class="setting?.is_active ? 'bg-emerald-600 text-white' : 'bg-amber-200 text-amber-950'"
                            >
                                {{ setting?.is_active ? 'Terbuka Publik' : 'Terkunci (Siap Di-Unlock)' }}
                            </span>
                        </h3>
                        <p class="text-[11px] text-amber-900/80 dark:text-amber-300/80 mt-0.5 truncate font-mono">
                            {{ registrationUrl }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto shrink-0">
                    <a
                        :href="registrationUrl"
                        target="_blank"
                        class="px-3 py-2 rounded-xl bg-white dark:bg-slate-800 hover:bg-slate-50 text-amber-950 dark:text-amber-200 border border-amber-300 dark:border-amber-700 text-xs font-bold transition"
                    >
                        Pratinjau Form
                    </a>
                    <Link
                        :href="route('spmb.admin.settings', { unit_id: unit?.id })"
                        class="px-3.5 py-2 rounded-xl bg-amber-700 hover:bg-amber-800 text-white text-xs font-bold transition shadow-2xs"
                    >
                        {{ setting?.is_active ? 'Atur Pengaturan' : 'Unlock di Pengaturan' }}
                    </Link>
                </div>
            </div>

            <!-- Banner Link Khusus SD Namira Kota Probolinggo (SD-02) -->
            <div v-if="privateRegistrationUrl" class="bg-emerald-50/90 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/70 rounded-xl md:rounded-2xl p-3.5 md:p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 shadow-2xs">
                <div class="flex items-start sm:items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-[#064e3b] text-amber-300 flex items-center justify-center shrink-0 shadow-xs">
                        <LinkIcon class="w-5 h-5" />
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs md:text-sm font-extrabold text-emerald-950 dark:text-emerald-200 leading-tight">
                            Link Formulir Inden — SD Namira Kota Probolinggo (SD-02)
                        </h3>
                        <p class="text-[11px] text-emerald-800/90 dark:text-emerald-300/80 mt-0.5 truncate font-mono">
                            {{ privateRegistrationUrl }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 w-full sm:w-auto shrink-0">
                    <button
                        type="button"
                        @click="copyPrivateLink(privateRegistrationUrl)"
                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold transition shadow-2xs"
                        :class="isLinkCopied ? 'bg-emerald-600 text-white' : 'bg-[#064e3b] hover:bg-emerald-800 text-white'"
                    >
                        <ClipboardDocumentCheckIcon v-if="isLinkCopied" class="w-4 h-4 text-amber-300" />
                        <ClipboardIcon v-else class="w-4 h-4 text-amber-300" />
                        <span>{{ isLinkCopied ? 'Link Tersalin!' : 'Salin Link' }}</span>
                    </button>
                    <a
                        :href="privateRegistrationUrl"
                        target="_blank"
                        class="px-3 py-2 rounded-xl bg-white dark:bg-slate-800 hover:bg-slate-50 text-emerald-900 dark:text-emerald-200 border border-emerald-300 dark:border-emerald-700 text-xs font-bold transition"
                    >
                        Buka Form
                    </a>
                </div>
            </div>

            <!-- Academic Year Quick Switcher Strip (Multi-TA & Inden Tahun Mendatang) -->
            <div v-if="academicYearBreakdown && academicYearBreakdown.length > 0" class="flex flex-wrap items-center gap-1.5 md:gap-2 bg-white dark:bg-slate-900 p-2 rounded-xl border border-slate-200 dark:border-slate-800 shadow-2xs">
                <span class="text-[10px] md:text-[11px] font-bold text-slate-400 px-2 uppercase tracking-wider">Tahun Ajaran:</span>
                <button
                    type="button"
                    @click="academicYear = 'all'"
                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition border"
                    :class="academicYear === 'all'
                        ? 'bg-slate-900 text-white border-slate-900 dark:bg-white dark:text-slate-900'
                        : 'bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100'"
                >
                    Semua TA
                </button>
                <button
                    v-for="item in academicYearBreakdown"
                    :key="item.year"
                    type="button"
                    @click="academicYear = item.year"
                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition border inline-flex items-center gap-1.5"
                    :class="academicYear === item.year
                        ? (item.is_future_inden ? 'bg-purple-700 text-white border-purple-700' : 'bg-emerald-700 text-white border-emerald-700')
                        : (item.is_future_inden
                            ? 'bg-purple-50/70 dark:bg-purple-950/30 text-purple-800 dark:text-purple-300 border-purple-200 dark:border-purple-800 hover:bg-purple-100'
                            : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100')"
                >
                    <span>{{ item.is_future_inden ? `Inden ${item.year}` : `TA ${item.year}` }}</span>
                    <span
                        class="px-1.5 py-0.2 rounded-full text-[10px] font-black"
                        :class="academicYear === item.year ? 'bg-white/20 text-white' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200'"
                    >
                        {{ item.count }}
                    </span>
                </button>
            </div>

            <!-- MOBILE ULTRA-COMPACT STATS STRIP (7 Kolom Klik-Filter dalam 1 Baris, md:hidden) -->
            <div class="grid md:hidden grid-cols-7 gap-1 bg-white dark:bg-slate-900 p-1.5 rounded-xl border border-slate-200 dark:border-slate-800 shadow-2xs text-center">
                <button 
                    type="button"
                    @click="category = 'all'; status = 'all'"
                    class="py-1 px-0.5 rounded-lg transition"
                    :class="category === 'all' && status === 'all' ? 'bg-slate-900 text-white' : 'hover:bg-slate-50 text-slate-700'"
                >
                    <span class="text-xs font-black block leading-none">{{ stats.total }}</span>
                    <span class="text-[8px] font-bold uppercase tracking-tighter block mt-0.5 opacity-80">Aktif</span>
                </button>

                <button 
                    type="button"
                    @click="category = category === 'internal' ? 'all' : 'internal'"
                    class="py-1 px-0.5 rounded-lg transition"
                    :class="category === 'internal' ? 'bg-emerald-600 text-white' : 'hover:bg-emerald-50 text-emerald-700'"
                >
                    <span class="text-xs font-black block leading-none">{{ stats.internal_tk || stats.internal }}</span>
                    <span class="text-[8px] font-bold uppercase tracking-tighter block mt-0.5">{{ isSmp ? 'Alumni' : 'TK' }}</span>
                </button>

                <button 
                    type="button"
                    @click="category = category === 'eksternal_umum' ? 'all' : 'eksternal_umum'"
                    class="py-1 px-0.5 rounded-lg transition"
                    :class="category === 'eksternal_umum' ? 'bg-blue-600 text-white' : 'hover:bg-blue-50 text-blue-700'"
                >
                    <span class="text-xs font-black block leading-none">{{ stats.external_umum }}</span>
                    <span class="text-[8px] font-bold uppercase tracking-tighter block mt-0.5">Umum</span>
                </button>

                <button 
                    type="button"
                    @click="status = status === 'submitted' ? 'all' : 'submitted'"
                    class="py-1 px-0.5 rounded-lg transition"
                    :class="status === 'submitted' ? 'bg-amber-500 text-white' : 'hover:bg-amber-50 text-amber-700'"
                >
                    <span class="text-xs font-black block leading-none">{{ stats.submitted }}</span>
                    <span class="text-[8px] font-bold uppercase tracking-tighter block mt-0.5">QRIS</span>
                </button>

                <button 
                    type="button"
                    @click="status = status === 'accepted' ? 'all' : 'accepted'"
                    class="py-1 px-0.5 rounded-lg transition"
                    :class="status === 'accepted' ? 'bg-purple-600 text-white' : 'hover:bg-purple-50 text-purple-700'"
                >
                    <span class="text-xs font-black block leading-none">{{ stats.accepted }}</span>
                    <span class="text-[8px] font-bold uppercase tracking-tighter block mt-0.5">Lolos</span>
                </button>

                <button 
                    type="button"
                    @click="status = status === 'enrolled' ? 'all' : 'enrolled'"
                    class="py-1 px-0.5 rounded-lg transition"
                    :class="status === 'enrolled' ? 'bg-emerald-700 text-white' : 'hover:bg-emerald-50 text-emerald-700'"
                >
                    <span class="text-xs font-black block leading-none">{{ stats.enrolled }}</span>
                    <span class="text-[8px] font-bold uppercase tracking-tighter block mt-0.5">Siswa</span>
                </button>

                <button
                    type="button"
                    @click="status = status === 'withdrawn' ? 'all' : 'withdrawn'"
                    class="py-1 px-0.5 rounded-lg transition"
                    :class="status === 'withdrawn' ? 'bg-orange-600 text-white' : 'hover:bg-orange-50 text-orange-700'"
                >
                    <span class="text-xs font-black block leading-none">{{ stats.withdrawn || 0 }}</span>
                    <span class="text-[8px] font-bold uppercase tracking-tighter block mt-0.5">Mundur</span>
                </button>
            </div>

            <!-- DESKTOP Stats Bar (hidden md:grid) -->
            <div class="hidden md:grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3">
                <button
                    type="button"
                    @click="category = 'all'; status = 'all'"
                    class="text-left bg-white dark:bg-slate-900 p-4 rounded-2xl border shadow-sm transition hover:border-slate-400"
                    :class="category === 'all' && status === 'all' ? 'border-slate-900 dark:border-white ring-1 ring-slate-900/10' : 'border-slate-200 dark:border-slate-800'"
                >
                    <span class="text-[11px] font-semibold text-slate-500 block uppercase">Pendaftar Aktif</span>
                    <span class="text-2xl font-black text-slate-900 dark:text-white block mt-1">{{ stats.total }}</span>
                    <span v-if="stats.quota > 0" class="text-[10px] font-semibold text-slate-400 block mt-0.5">
                        Kuota {{ stats.total }}/{{ stats.quota }} (Sisa {{ stats.remaining_quota }})
                    </span>
                </button>

                <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                    <span class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 block uppercase">{{ isSmp ? 'Alumni SD Namira' : 'Alumni TK Namira' }}</span>
                    <span class="text-2xl font-black text-emerald-700 dark:text-emerald-300 block mt-1">{{ stats.internal_tk || stats.internal }}</span>
                </div>

                <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                    <span class="text-[11px] font-semibold text-blue-600 dark:text-blue-400 block uppercase">Pendaftar Umum</span>
                    <span class="text-2xl font-black text-blue-700 dark:text-blue-300 block mt-1">{{ stats.external_umum }}</span>
                </div>

                <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                    <span class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 block uppercase">Menunggu Cek QRIS</span>
                    <span class="text-2xl font-black text-amber-700 dark:text-amber-300 block mt-1">{{ stats.submitted }}</span>
                </div>

                <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                    <span class="text-[11px] font-semibold text-purple-600 dark:text-purple-400 block uppercase">Lolos Seleksi</span>
                    <span class="text-2xl font-black text-purple-700 dark:text-purple-300 block mt-1">{{ stats.accepted }}</span>
                </div>

                <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                    <span class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 block uppercase">Resmi Siswa Aktif</span>
                    <span class="text-2xl font-black text-emerald-700 dark:text-emerald-300 block mt-1">{{ stats.enrolled }}</span>
                </div>

                <button
                    type="button"
                    @click="status = status === 'withdrawn' ? 'all' : 'withdrawn'"
                    class="text-left bg-white dark:bg-slate-900 p-4 rounded-2xl border shadow-sm transition hover:border-orange-400"
                    :class="status === 'withdrawn' ? 'border-orange-500 ring-1 ring-orange-500/20 bg-orange-50/40 dark:bg-orange-950/20' : 'border-orange-200/80 dark:border-orange-900/60'"
                >
                    <span class="text-[11px] font-semibold text-orange-600 dark:text-orange-400 block uppercase">Mengundurkan Diri</span>
                    <span class="text-2xl font-black text-orange-700 dark:text-orange-300 block mt-1">{{ stats.withdrawn || 0 }}</span>
                    <span class="text-[10px] font-semibold text-orange-600/80 dark:text-orange-400/80 block mt-0.5">
                        Klik untuk filter arsip
                    </span>
                </button>
            </div>

            <!-- Filters & Search Toolbar (Compact di Mobile, Normal di Desktop) -->
            <div v-if="indenMasterStats" class="bg-purple-50/80 dark:bg-purple-950/30 border border-purple-200 dark:border-purple-800/70 rounded-xl md:rounded-2xl p-3 md:p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2.5 shadow-2xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-purple-600 text-white flex items-center justify-center shrink-0 font-black text-xs shadow-xs">
                        {{ indenMasterStats.total }}
                    </div>
                    <div>
                        <h3 class="text-xs md:text-sm font-extrabold text-purple-950 dark:text-purple-200 leading-tight">
                            Pantauan Master Data Angket &amp; Inden SD Namira
                        </h3>
                        <p class="text-[11px] text-purple-800/80 dark:text-purple-300/80 mt-0.5">
                            Sudah Daftar Online: <strong class="text-emerald-700 dark:text-emerald-400">{{ indenMasterStats.registered }} anak</strong> &bull;
                            Belum Daftar / Bayar: <strong class="text-rose-600 dark:text-rose-400">{{ indenMasterStats.unregistered }} anak</strong>
                            <template v-if="indenMasterStats.withdrawn > 0">
                                &bull; Mengundurkan Diri: <strong class="text-orange-700 dark:text-orange-400">{{ indenMasterStats.withdrawn }} anak</strong>
                            </template>
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 w-full sm:w-auto">
                    <button
                        type="button"
                        @click="category = category === 'inden' ? 'all' : 'inden'"
                        class="flex-1 sm:flex-initial px-3 py-1.5 rounded-xl text-[11px] font-bold border transition"
                        :class="category === 'inden' ? 'bg-purple-700 text-white border-purple-700' : 'bg-white dark:bg-slate-800 text-purple-800 dark:text-purple-300 border-purple-300 hover:bg-purple-100'"
                    >
                        {{ category === 'inden' ? 'Tampilkan Semua' : 'Filter Pendaftar Inden' }}
                    </button>
                    <button
                        type="button"
                        @click="showIndenModal = true"
                        class="flex-1 sm:flex-initial px-3.5 py-1.5 rounded-xl bg-purple-700 hover:bg-purple-800 text-white text-[11px] font-bold transition shadow-2xs"
                    >
                        Cek 72 Data Inden &amp; Follow-Up WA
                    </button>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 p-2.5 md:p-4 rounded-xl md:rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs md:shadow-sm flex flex-col md:flex-row items-center justify-between gap-2 md:gap-3">
                <div class="relative w-full md:w-80">
                    <MagnifyingGlassIcon class="w-3.5 h-3.5 md:w-4 md:h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input 
                        v-model="search"
                        type="text" 
                        placeholder="Cari nama siswa, no. reg, no WA..."
                        class="w-full pl-8 pr-3 py-1.5 md:py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg md:rounded-xl text-[11px] md:text-xs text-slate-900 dark:text-white placeholder-slate-400 focus:ring-emerald-500 focus:border-emerald-500"
                    >
                </div>

                <div class="grid grid-cols-2 md:flex items-center gap-1.5 md:gap-2.5 w-full md:w-auto">
                    <!-- Filter Kategori Asal -->
                    <select 
                        v-model="category"
                        class="w-full min-w-0 truncate bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg md:rounded-xl px-2.5 md:px-3 py-1.5 md:py-2 text-[11px] md:text-xs text-slate-800 dark:text-slate-200 focus:ring-emerald-500"
                    >
                        <option value="all">Semua Kategori &amp; Jalur</option>
                        <option value="inden">Jalur Inden</option>
                        <option value="umum_reguler">Jalur Umum (Reguler)</option>
                        <option value="internal">{{ isSmp ? 'Alumni SD Namira' : 'Alumni TK Namira' }}</option>
                        <option value="eksternal_umum">Asal Sekolah Luar</option>
                    </select>

                    <!-- Filter Status -->
                    <select 
                        v-model="status"
                        class="w-full min-w-0 truncate bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg md:rounded-xl px-2.5 md:px-3 py-1.5 md:py-2 text-[11px] md:text-xs text-slate-800 dark:text-slate-200 focus:ring-emerald-500"
                    >
                        <option value="all">Semua Status</option>
                        <option value="submitted">Cek QRIS</option>
                        <option value="verified">Terverifikasi</option>
                        <option value="scheduled">Terjadwal</option>
                        <option value="accepted">Diterima (Lulus)</option>
                        <option value="reserve">Cadangan</option>
                        <option value="rejected">Belum Diterima</option>
                        <option v-if="!isFullPaymentOnly" value="partial_paid">Termin {{ dpPercentage }}%</option>
                        <option value="fully_paid">Lunas 100%</option>
                        <option value="enrolled">Resmi Siswa</option>
                        <option value="withdrawn">Mengundurkan Diri</option>
                    </select>
                </div>
            </div>

            <!-- 📱 MOBILE PWA ULTRA-COMPACT LIST (block md:hidden) -->
            <div v-if="!isDesktop" class="space-y-2">
                <div 
                    v-for="app in applicants.data" 
                    :key="`mobile-${app.id}`"
                    class="rounded-xl p-2.5 border shadow-2xs space-y-1.5"
                    :class="app.status === 'withdrawn'
                        ? 'bg-orange-50/40 dark:bg-orange-950/15 border-orange-200 dark:border-orange-900/60 opacity-90'
                        : 'bg-white dark:bg-slate-900 border-slate-200/90 dark:border-slate-800'"
                >
                    <!-- Baris 1: Avatar Kecil + Identitas Ringkas + Status Badge -->
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0 flex-1">
                            <div class="w-8 h-9 rounded-lg bg-emerald-50 dark:bg-slate-800 overflow-hidden shrink-0 border border-emerald-200/70 dark:border-slate-700 flex items-center justify-center">
                                <img v-if="app.photo_url" :src="app.photo_url" class="w-full h-full object-cover">
                                <span v-else class="text-[10px] font-black text-emerald-700 dark:text-emerald-400">
                                    {{ (app.full_name || 'S').charAt(0).toUpperCase() }}
                                </span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-1">
                                    <span class="text-[9px] font-mono font-bold text-emerald-700 dark:text-emerald-400">
                                        {{ app.registration_number }}
                                    </span>
                                    <span
                                        v-if="app.academic_year"
                                        class="px-1.5 py-0.2 rounded text-[8px] font-extrabold font-mono border"
                                        :class="isFutureApplicantYear(app.academic_year)
                                            ? 'bg-indigo-100 text-indigo-800 border-indigo-200'
                                            : 'bg-slate-100 text-slate-700 border-slate-200'"
                                    >
                                        TA {{ app.academic_year }}
                                    </span>
                                    <span 
                                        v-if="app.is_inden"
                                        class="px-1.5 py-0.2 rounded text-[8px] font-extrabold uppercase bg-purple-100 text-purple-800 border border-purple-200"
                                    >
                                        INDEN
                                    </span>
                                    <span 
                                        class="px-1.5 py-0.2 rounded text-[8px] font-extrabold uppercase"
                                        :class="['internal_tk', 'internal_sd', 'internal_kb', 'internal'].includes(app.category) ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'"
                                    >
                                        {{ ['internal_tk', 'internal_sd', 'internal_kb', 'internal'].includes(app.category) ? (isSmp ? 'SD Namira' : (isTkKb ? 'KB Namira' : 'TK Namira')) : 'Umum' }}
                                    </span>
                                </div>
                                <h4 class="font-extrabold text-xs text-slate-900 dark:text-white leading-tight truncate mt-0.5">
                                    {{ app.full_name }}
                                </h4>
                                <p class="text-[10px] text-slate-500 truncate leading-tight">
                                    {{ app.gender === 'L' ? 'L' : 'P' }} • {{ app.previous_school || '-' }}
                                </p>
                            </div>
                        </div>

                        <span 
                            class="shrink-0 inline-flex items-center px-1.5 py-0.5 rounded-md text-[9px] font-bold border leading-none"
                            :class="getStatusBadgeClass(app.status)"
                        >
                            {{ app.status_label }}
                        </span>
                    </div>

                    <!-- Baris 2: Info Ortu/Jadwal di Kiri + 1 Baris Action Buttons di Kanan (Tanpa Turun Baris!) -->
                    <div class="flex items-center justify-between gap-1.5 pt-1.5 border-t border-slate-100 dark:border-slate-800">
                        <div class="min-w-0 flex-1 leading-tight">
                            <p class="text-[10px] font-bold text-slate-700 dark:text-slate-300 truncate">
                                {{ app.father_name || app.mother_name || '-' }}
                                <span class="font-mono font-normal text-slate-400">• {{ app.parent_phone }}</span>
                            </p>
                            <p class="text-[9px] text-slate-400 truncate mt-0.5">
                                <template v-if="app.status === 'withdrawn'">
                                    <span class="text-orange-700 dark:text-orange-400 font-semibold">Alasan: {{ app.withdrawal_reason || 'Mengundurkan diri' }}</span>
                                </template>
                                <template v-else-if="app.observation_date">
                                    Obs: <span class="text-slate-600 font-semibold">{{ formatScheduleDate(app.observation_date) }}</span>
                                    <template v-if="app.psychotest_date"> • Psi: <span class="text-amber-600 font-semibold">{{ formatScheduleDate(app.psychotest_date) }}</span></template>
                                </template>
                                <template v-else>Belum dijadwalkan</template>
                            </p>
                        </div>

                        <div class="flex items-center gap-1 shrink-0">
                            <!-- Detail -->
                            <Link 
                                :href="route('spmb.admin.show', app.id)"
                                class="h-7 px-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[10px] font-bold inline-flex items-center gap-1 shadow-2xs"
                            >
                                <EyeIcon class="w-3.5 h-3.5" />
                                <span>Detail</span>
                            </Link>

                            <!-- Edit Biodata -->
                            <button 
                                @click="openEditBiodataModal(app)"
                                type="button"
                                title="Edit Biodata"
                                class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 border border-blue-200 flex items-center justify-center"
                            >
                                <PencilSquareIcon class="w-3.5 h-3.5" />
                            </button>

                            <!-- Bukti Transfer -->
                            <button 
                                v-if="app.registration_payment_proof_url || app.re_registration_payment_proof_url || app.settlement_payment_proof_url"
                                @click="openProofModal(app)"
                                type="button"
                                title="Cek Bukti Transfer"
                                class="w-7 h-7 rounded-lg border flex items-center justify-center relative"
                                :class="!app.registration_payment_verified_at || (app.re_registration_payment_proof_url && !app.admission_payment_verified_at) || (app.settlement_payment_proof_url && !app.settlement_payment_verified_at)
                                    ? 'bg-amber-50 text-amber-700 border-amber-300'
                                    : 'bg-emerald-50 text-emerald-700 border-emerald-200'"
                            >
                                <DocumentCheckIcon class="w-3.5 h-3.5" />
                                <span 
                                    v-if="!app.registration_payment_verified_at || (app.re_registration_payment_proof_url && !app.admission_payment_verified_at) || (app.settlement_payment_proof_url && !app.settlement_payment_verified_at)"
                                    class="absolute -top-0.5 -right-0.5 w-2 h-2 rounded-full bg-amber-500 animate-pulse"
                                ></span>
                            </button>

                            <!-- WA Ortu -->
                            <a 
                                :href="app.wa_link"
                                target="_blank"
                                title="WA Orang Tua"
                                class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center"
                            >
                                <ChatBubbleLeftRightIcon class="w-3.5 h-3.5" />
                            </a>

                            <!-- Kartu PDF -->
                            <a 
                                :href="route('spmb.applicant.print-card', app.id)"
                                target="_blank"
                                title="Kartu Peserta PDF"
                                class="w-7 h-7 rounded-lg bg-slate-100 text-slate-700 border border-slate-300 flex items-center justify-center"
                            >
                                <ArrowDownTrayIcon class="w-3.5 h-3.5" />
                            </a>

                            <!-- Tandai Mundur / Aktifkan Kembali -->
                            <button
                                v-if="canWithdrawApp(app)"
                                @click="openWithdrawModal(app)"
                                type="button"
                                title="Tandai Mengundurkan Diri"
                                class="w-7 h-7 rounded-lg bg-orange-50 text-orange-700 border border-orange-200 flex items-center justify-center"
                            >
                                <ArrowRightOnRectangleIcon class="w-3.5 h-3.5" />
                            </button>
                            <button
                                v-else-if="app.status === 'withdrawn'"
                                @click="quickRestore(app)"
                                type="button"
                                title="Aktifkan Kembali"
                                class="w-7 h-7 rounded-lg bg-emerald-600 text-white border border-emerald-700 flex items-center justify-center"
                            >
                                <ArrowUturnLeftIcon class="w-3.5 h-3.5" />
                            </button>

                            <!-- Hapus -->
                            <button 
                                v-if="canDelete"
                                @click="deleteApplicant(app)"
                                type="button"
                                title="Hapus"
                                class="w-7 h-7 rounded-lg bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center"
                            >
                                <TrashIcon class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="applicants.data.length === 0" class="bg-white rounded-xl p-4 text-center text-slate-400 text-xs border border-slate-200">
                    Tidak ada data calon siswa yang sesuai dengan filter pencarian.
                </div>

                <div v-if="applicants.total > applicants.per_page" class="pt-1 flex justify-center">
                    <Pagination :links="applicants.links" />
                </div>
            </div>

            <!-- 🖥️ DESKTOP APPLICANTS TABLE (hidden md:block) -->
            <div v-else class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 overflow-hidden shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/80 text-slate-600 dark:text-slate-400 font-bold border-b border-slate-200 dark:border-slate-800 uppercase tracking-wider">
                            <tr>
                                <th class="py-3.5 px-4">Calon Siswa</th>
                                <th class="py-3.5 px-4">No. Registrasi</th>
                                <th class="py-3.5 px-4">Asal Sekolah</th>
                                <th class="py-3.5 px-4">Orang Tua / Kontak</th>
                                <th class="py-3.5 px-4">Status</th>
                                <th class="py-3.5 px-4">Jadwal Observasi & Psikotes</th>
                                <th class="py-3.5 px-4 text-center">Aksi Cepat</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                            <tr 
                                v-for="app in applicants.data" 
                                :key="app.id"
                                class="transition"
                                :class="app.status === 'withdrawn'
                                    ? 'bg-orange-50/35 dark:bg-orange-950/15 hover:bg-orange-50/60 dark:hover:bg-orange-950/25'
                                    : 'hover:bg-slate-50/70 dark:hover:bg-slate-800/40'"
                            >
                                <!-- Siswa -->
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-11 rounded-lg bg-slate-100 dark:bg-slate-800 overflow-hidden shrink-0 border border-slate-200 dark:border-slate-700">
                                            <img v-if="app.photo_url" :src="app.photo_url" class="w-full h-full object-cover">
                                            <div v-else class="w-full h-full flex items-center justify-center text-[10px] text-slate-400">Foto</div>
                                        </div>
                                        <div>
                                            <span class="font-bold text-slate-900 dark:text-white block">{{ app.full_name }}</span>
                                            <span class="text-[11px] text-slate-400 block">
                                                {{ app.gender === 'L' ? 'Laki-laki' : 'Perempuan' }}, {{ app.birth_place }}
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <!-- Reg Number -->
                                <td class="py-3.5 px-4">
                                    <span class="font-mono font-bold text-emerald-700 dark:text-emerald-400 block">
                                        {{ app.registration_number }}
                                    </span>
                                    <div class="flex flex-wrap items-center gap-1 mt-0.5">
                                        <span
                                            v-if="app.academic_year"
                                            class="inline-block px-1.5 py-0.5 rounded text-[9px] font-extrabold font-mono border"
                                            :class="isFutureApplicantYear(app.academic_year)
                                                ? 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-700'
                                                : 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'"
                                        >
                                            TA {{ app.academic_year }}
                                        </span>
                                        <span 
                                            v-if="app.is_inden"
                                            class="inline-block px-1.5 py-0.5 rounded text-[9px] font-extrabold uppercase bg-purple-100 text-purple-800 border border-purple-200"
                                        >
                                            Jalur Inden
                                        </span>
                                        <span 
                                            v-else
                                            class="inline-block px-1.5 py-0.5 rounded text-[9px] font-bold uppercase bg-slate-100 text-slate-600"
                                        >
                                            Jalur Umum
                                        </span>
                                    </div>
                                </td>

                                <!-- Asal Sekolah -->
                                <td class="py-3.5 px-4">
                                    <span class="font-semibold text-slate-800 dark:text-slate-200 block">
                                        {{ app.previous_school || '-' }}
                                    </span>
                                    <span 
                                        class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold mt-0.5"
                                        :class="['internal_tk', 'internal_sd', 'internal'].includes(app.category) ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'"
                                    >
                                        {{ ['internal_tk', 'internal_sd', 'internal'].includes(app.category) ? (isSmp ? 'SD Namira' : 'TK Namira') : 'Umum' }}
                                    </span>
                                </td>

                                <!-- Ortu & Kontak -->
                                <td class="py-3.5 px-4">
                                    <span class="text-slate-900 dark:text-white font-medium block">
                                        {{ app.father_name || app.mother_name }}
                                    </span>
                                    <span class="text-[11px] text-slate-500 font-mono block">
                                        {{ app.parent_phone }}
                                    </span>
                                </td>

                                <!-- Status -->
                                <td class="py-3.5 px-4">
                                    <span 
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold border"
                                        :class="getStatusBadgeClass(app.status)"
                                    >
                                        {{ app.status_label }}
                                    </span>
                                    <span
                                        v-if="app.status === 'withdrawn' && app.withdrawal_reason"
                                        class="block text-[10px] text-orange-700 dark:text-orange-400 mt-1 max-w-[180px] truncate"
                                        :title="app.withdrawal_reason"
                                    >
                                        {{ app.withdrawal_reason }}
                                    </span>
                                </td>

                                <!-- Jadwal -->
                                <td class="py-3.5 px-4">
                                    <div v-if="app.observation_date" class="text-[11px] space-y-0.5">
                                        <div class="text-slate-700 dark:text-slate-300 font-medium">
                                            Obs: {{ formatScheduleDate(app.observation_date) }} ({{ app.observation_time || '-' }})
                                        </div>
                                        <div v-if="app.psychotest_date" class="text-amber-600 dark:text-amber-400 font-medium">
                                            Psi: {{ formatScheduleDate(app.psychotest_date) }} ({{ app.psychotest_time || '-' }})
                                        </div>
                                    </div>
                                    <span v-else class="text-[11px] text-slate-400 italic">Belum dijadwalkan</span>
                                </td>

                                <!-- Aksi -->
                                <td class="py-3.5 px-4 text-center">
                                    <div class="inline-flex items-center justify-center gap-1.5 whitespace-nowrap">
                                        <!-- 1. Detail Button (Periksa) -->
                                        <Link 
                                            :href="route('spmb.admin.show', app.id)"
                                            title="Buka Lembar Detail Calon Siswa"
                                            class="w-8.5 h-8.5 rounded-xl bg-slate-900 hover:bg-slate-800 dark:bg-white dark:hover:bg-slate-100 text-white dark:text-slate-900 flex items-center justify-center transition shadow-xs"
                                        >
                                            <EyeIcon class="w-4 h-4" />
                                        </Link>

                                        <!-- 1b. Quick Edit Biodata Button -->
                                        <button 
                                            @click="openEditBiodataModal(app)"
                                            type="button"
                                            title="Edit Biodata Calon Siswa & Orang Tua"
                                            class="w-8.5 h-8.5 rounded-xl bg-blue-50 dark:bg-blue-950/60 hover:bg-blue-100 dark:hover:bg-blue-900/50 text-blue-600 dark:text-blue-400 border border-blue-200 dark:border-blue-800 flex items-center justify-center transition shadow-xs"
                                        >
                                            <PencilSquareIcon class="w-4 h-4" />
                                        </button>

                                        <!-- 2. Bukti Transfer Modal -->
                                        <button 
                                            v-if="app.registration_payment_proof_url || app.re_registration_payment_proof_url || app.settlement_payment_proof_url"
                                            @click="openProofModal(app)"
                                            type="button"
                                            title="Periksa Seluruh Bukti Transfer (Pendaftaran, Termin 1, Pelunasan)"
                                            class="w-8.5 h-8.5 rounded-xl border flex items-center justify-center transition shadow-xs relative"
                                            :class="!app.registration_payment_verified_at || (app.re_registration_payment_proof_url && !app.admission_payment_verified_at) || (app.settlement_payment_proof_url && !app.settlement_payment_verified_at)
                                                ? 'bg-amber-50 hover:bg-amber-100 text-amber-700 border-amber-300 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-700'
                                                : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800'"
                                        >
                                            <DocumentCheckIcon class="w-4 h-4" />
                                            <span 
                                                v-if="!app.registration_payment_verified_at || (app.re_registration_payment_proof_url && !app.admission_payment_verified_at) || (app.settlement_payment_proof_url && !app.settlement_payment_verified_at)"
                                                class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-amber-500 animate-pulse"
                                            ></span>
                                        </button>

                                        <!-- 3. WhatsApp Orang Tua -->
                                        <a 
                                            :href="app.wa_link"
                                            target="_blank"
                                            title="Hubungi WhatsApp Orang Tua"
                                            class="w-8.5 h-8.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 flex items-center justify-center transition shadow-xs"
                                        >
                                            <ChatBubbleLeftRightIcon class="w-4 h-4" />
                                        </a>

                                        <!-- 4. Cetak Kartu Peserta (PDF) -->
                                        <a 
                                            :href="route('spmb.applicant.print-card', app.id)"
                                            target="_blank"
                                            title="Cetak Kartu Tanda Peserta (PDF)"
                                            class="w-8.5 h-8.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-700 dark:text-slate-300 border border-slate-300 dark:border-slate-700 flex items-center justify-center transition shadow-xs"
                                        >
                                            <ArrowDownTrayIcon class="w-4 h-4" />
                                        </a>

                                        <!-- 5. Resmikan Menjadi Siswa Aktif (Quick Action jika Lunas 100%) -->
                                        <button 
                                            v-if="app.status === 'fully_paid'"
                                            @click="quickEnroll(app)"
                                            type="button"
                                            title="Pindahkan & Resmikan Calon Siswa Ini Menjadi Siswa Aktif"
                                            class="w-8.5 h-8.5 rounded-xl bg-emerald-700 hover:bg-emerald-600 text-white flex items-center justify-center transition shadow-xs"
                                        >
                                            <AcademicCapIcon class="w-4 h-4 text-amber-300" />
                                        </button>
                                        <span 
                                            v-else-if="app.status === 'enrolled'"
                                            title="Sudah Diresmikan Sebagai Siswa Aktif"
                                            class="w-8.5 h-8.5 rounded-xl bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 flex items-center justify-center cursor-default"
                                        >
                                            <AcademicCapIcon class="w-4 h-4" />
                                        </span>

                                        <!-- 5b. Tandai Mengundurkan Diri / Aktifkan Kembali -->
                                        <button
                                            v-if="canWithdrawApp(app)"
                                            @click="openWithdrawModal(app)"
                                            type="button"
                                            title="Tandai Pendaftar Mengundurkan Diri (Bebaskan Kuota)"
                                            class="w-8.5 h-8.5 rounded-xl bg-orange-50 dark:bg-orange-950/60 hover:bg-orange-100 dark:hover:bg-orange-900/50 text-orange-700 dark:text-orange-400 border border-orange-200 dark:border-orange-800 flex items-center justify-center transition shadow-xs"
                                        >
                                            <ArrowRightOnRectangleIcon class="w-4 h-4" />
                                        </button>
                                        <button
                                            v-else-if="app.status === 'withdrawn'"
                                            @click="quickRestore(app)"
                                            type="button"
                                            title="Aktifkan Kembali Pendaftar Ini"
                                            class="w-8.5 h-8.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white flex items-center justify-center transition shadow-xs"
                                        >
                                            <ArrowUturnLeftIcon class="w-4 h-4" />
                                        </button>

                                        <!-- 6. Hapus Data Calon Siswa (Super Admin & Admin) -->
                                        <button 
                                            v-if="canDelete"
                                            @click="deleteApplicant(app)"
                                            type="button"
                                            title="Hapus Data Calon Siswa (Permanen)"
                                            class="w-8.5 h-8.5 rounded-xl bg-rose-50 dark:bg-rose-950/60 hover:bg-rose-100 dark:hover:bg-rose-900/50 text-rose-600 dark:text-rose-400 border border-rose-200 dark:border-rose-800 flex items-center justify-center transition shadow-xs"
                                        >
                                            <TrashIcon class="w-4 h-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="applicants.data.length === 0">
                                <td colspan="7" class="py-8 text-center text-slate-400 text-xs">
                                    Tidak ada data calon siswa yang sesuai dengan filter pencarian.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="applicants.total > applicants.per_page" class="p-4 border-t border-slate-200 dark:border-slate-800">
                    <Pagination :links="applicants.links" />
                </div>
            </div>

            <!-- ================= MODAL QUICK: BUKTI PEMBAYARAN ================= -->
            <div v-if="showProofModal && activeProofApplicant" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
                <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-start justify-between">
                        <div>
                            <span class="text-[10px] font-bold text-emerald-700 dark:text-emerald-400 font-mono">{{ activeProofApplicant.registration_number }}</span>
                            <h3 class="text-base font-extrabold text-slate-900 dark:text-white">{{ activeProofApplicant.full_name }}</h3>
                            <p class="text-xs text-slate-500">Kumpulan berkas bukti transfer pendaftaran & daftar ulang.</p>
                        </div>
                        <button type="button" @click="showProofModal = false" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            <XMarkIcon class="w-5 h-5" />
                        </button>
                    </div>

                    <div class="space-y-3 text-xs">
                        <!-- 1. Bukti Pendaftaran QRIS -->
                        <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                            <div class="flex items-center justify-between mb-1">
                                <strong class="text-slate-800 dark:text-slate-200">1. Bukti Pembayaran Pendaftaran (Awal)</strong>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="activeProofApplicant.registration_payment_verified_at ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'">
                                    {{ activeProofApplicant.registration_payment_verified_at ? 'Valid' : 'Menunggu Cek' }}
                                </span>
                            </div>
                            <div class="flex items-center justify-between pt-2">
                                <a v-if="activeProofApplicant.registration_payment_proof_url" :href="activeProofApplicant.registration_payment_proof_url" target="_blank" class="font-bold text-teal-700 dark:text-teal-400 hover:underline">
                                    Lihat File Bukti Registrasi &rarr;
                                </a>
                                <span v-else class="text-slate-400 italic">Belum ada</span>

                                <button 
                                    v-if="!activeProofApplicant.registration_payment_verified_at && !['withdrawn', 'cancelled'].includes(activeProofApplicant.status)"
                                    type="button"
                                    @click="quickVerifyQris(activeProofApplicant)"
                                    class="px-3 py-1 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-[11px] font-bold shadow-xs"
                                >
                                    Verifikasi Sekarang
                                </button>
                            </div>
                        </div>

                        <!-- Mode 100% Langsung -->
                        <div v-if="isFullPaymentOnly" class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                            <div class="flex items-center justify-between mb-1">
                                <strong class="text-slate-800 dark:text-slate-200">2. Bukti Daftar Ulang (Lunas 100%)</strong>
                                <span
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                    :class="activeProofApplicant.settlement_payment_verified_at || activeProofApplicant.admission_payment_verified_at || ['fully_paid', 'enrolled'].includes(activeProofApplicant.status) ? 'bg-emerald-100 text-emerald-800' : ((activeProofApplicant.settlement_payment_proof_url || activeProofApplicant.re_registration_payment_proof_url) ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600')"
                                >
                                    {{ activeProofApplicant.settlement_payment_verified_at || activeProofApplicant.admission_payment_verified_at || ['fully_paid', 'enrolled'].includes(activeProofApplicant.status) ? 'Lunas 100%' : ((activeProofApplicant.settlement_payment_proof_url || activeProofApplicant.re_registration_payment_proof_url) ? 'Menunggu Cek' : 'Belum Ada') }}
                                </span>
                            </div>
                            <div class="flex items-center justify-between pt-2">
                                <a
                                    v-if="activeProofApplicant.settlement_payment_proof_url || activeProofApplicant.re_registration_payment_proof_url"
                                    :href="activeProofApplicant.settlement_payment_proof_url || activeProofApplicant.re_registration_payment_proof_url"
                                    target="_blank"
                                    class="font-bold text-emerald-700 dark:text-emerald-400 hover:underline"
                                >
                                    Lihat Bukti Daftar Ulang (100%) &rarr;
                                </a>
                                <span v-else class="text-slate-400 italic">Belum diunggah ortu</span>

                                <button 
                                    v-if="(activeProofApplicant.settlement_payment_proof_url || activeProofApplicant.re_registration_payment_proof_url) && !['fully_paid', 'enrolled'].includes(activeProofApplicant.status)"
                                    type="button"
                                    @click="openQuickPaymentModal(activeProofApplicant, 'paid')"
                                    class="px-3 py-1 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-white text-[11px] font-bold shadow-xs"
                                >
                                    Verifikasi Lunas 100%
                                </button>
                            </div>
                        </div>

                        <!-- Mode Termin (< 100%) -->
                        <template v-else>
                            <!-- 2. Bukti Daftar Ulang Termin 1 -->
                            <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                                <div class="flex items-center justify-between mb-1">
                                    <strong class="text-slate-800 dark:text-slate-200">2. Bukti Daftar Ulang: Termin 1 (DP {{ dpPercentage }}%)</strong>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="activeProofApplicant.admission_payment_verified_at ? 'bg-emerald-100 text-emerald-800' : (activeProofApplicant.re_registration_payment_proof_url ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600')">
                                        {{ activeProofApplicant.admission_payment_verified_at ? 'Terverifikasi' : (activeProofApplicant.re_registration_payment_proof_url ? 'Menunggu Cek' : 'Belum Ada') }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between pt-2">
                                    <a v-if="activeProofApplicant.re_registration_payment_proof_url" :href="activeProofApplicant.re_registration_payment_proof_url" target="_blank" class="font-bold text-teal-700 dark:text-teal-400 hover:underline">
                                        Lihat File Termin 1 &rarr;
                                    </a>
                                    <span v-else class="text-slate-400 italic">Belum diunggah ortu</span>

                                    <button 
                                        v-if="activeProofApplicant.re_registration_payment_proof_url && !activeProofApplicant.admission_payment_verified_at"
                                        type="button"
                                        @click="openQuickPaymentModal(activeProofApplicant, 'partial')"
                                        class="px-3 py-1 rounded-lg bg-teal-700 hover:bg-teal-600 text-white text-[11px] font-bold shadow-xs"
                                    >
                                        Verifikasi VA
                                    </button>
                                </div>
                            </div>

                            <!-- 3. Bukti Daftar Ulang Termin 2 Pelunasan -->
                            <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                                <div class="flex items-center justify-between mb-1">
                                    <strong class="text-slate-800 dark:text-slate-200">3. Bukti Daftar Ulang: Termin 2 (Pelunasan 100%)</strong>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="activeProofApplicant.settlement_payment_verified_at || activeProofApplicant.status === 'fully_paid' ? 'bg-emerald-100 text-emerald-800' : (activeProofApplicant.settlement_payment_proof_url ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600')">
                                        {{ activeProofApplicant.settlement_payment_verified_at || activeProofApplicant.status === 'fully_paid' ? 'Lunas 100%' : (activeProofApplicant.settlement_payment_proof_url ? 'Menunggu Cek' : 'Belum Ada') }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between pt-2">
                                    <a v-if="activeProofApplicant.settlement_payment_proof_url" :href="activeProofApplicant.settlement_payment_proof_url" target="_blank" class="font-bold text-indigo-700 dark:text-indigo-400 hover:underline">
                                        Lihat File Pelunasan &rarr;
                                    </a>
                                    <span v-else class="text-slate-400 italic">{{ activeProofApplicant.status === 'partial_paid' ? 'Menunggu ortu transfer sisa' : 'Belum tahap pelunasan' }}</span>

                                    <button 
                                        v-if="activeProofApplicant.settlement_payment_proof_url && activeProofApplicant.status !== 'fully_paid'"
                                        type="button"
                                        @click="openQuickPaymentModal(activeProofApplicant, 'paid')"
                                        class="px-3 py-1 rounded-lg bg-indigo-700 hover:bg-indigo-600 text-white text-[11px] font-bold shadow-xs"
                                    >
                                        Verifikasi Pelunasan
                                    </button>
                                </div>
                            </div>
                        </template>

                        <!-- 4. Resmikan Jadi Siswa jika Lunas 100% -->
                        <div v-if="activeProofApplicant.status === 'fully_paid'" class="p-3.5 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 flex items-center justify-between">
                            <div>
                                <strong class="text-emerald-900 dark:text-emerald-200 block text-xs">Biaya Daftar Ulang Lunas (100%)</strong>
                                <span class="text-[11px] text-emerald-700 dark:text-emerald-400">Calon santri siap diresmikan ke data siswa aktif.</span>
                            </div>
                            <button 
                                type="button" 
                                @click="quickEnroll(activeProofApplicant)" 
                                class="px-3.5 py-1.5 rounded-xl bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-bold shadow-xs inline-flex items-center gap-1.5"
                            >
                                <AcademicCapIcon class="w-3.5 h-3.5" />
                                <span>Resmikan Jadi Siswa</span>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <a
                            v-if="['partial_paid', 'fully_paid', 'enrolled'].includes(activeProofApplicant.status) || activeProofApplicant.admission_payment_verified_at || activeProofApplicant.settlement_payment_verified_at"
                            :href="route('spmb.applicant.print-receipt', activeProofApplicant.id)"
                            target="_blank"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-teal-700 hover:bg-teal-600 text-white text-xs font-bold transition shadow-xs"
                        >
                            <ArrowDownTrayIcon class="w-3.5 h-3.5 text-amber-300" />
                            <span>Cetak Kwitansi (PDF)</span>
                        </a>
                        <span v-else></span>

                        <button type="button" @click="showProofModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-400 hover:text-slate-800">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>

            <!-- ================= MODAL QUICK: VERIFIKASI VA ================= -->
            <div v-if="showQuickPaymentModal && quickPaymentApp" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm overflow-y-auto">
                <div class="bg-white dark:bg-slate-900 rounded-3xl w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4 my-6" :class="isSmp ? 'max-w-xl' : 'max-w-md'">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Verifikasi Cepat Daftar Ulang VA</h3>
                    <p class="text-xs text-slate-500">Calon Siswa: <strong class="text-slate-800 dark:text-slate-200">{{ quickPaymentApp.full_name }}</strong> ({{ quickPaymentApp.registration_number }})</p>

                    <div class="space-y-3 text-xs">
                        <div>
                            <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1">Status Pembayaran</label>
                            <select v-model="quickPaymentForm.admission_payment_status" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs">
                                <option v-if="!isFullPaymentOnly" value="partial">Pembayaran Termin 1 (Minimal {{ dpPercentage }}%)</option>
                                <option value="paid">Lunas 100% (Tuntas)</option>
                            </select>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="font-medium text-slate-700 dark:text-slate-300">Nominal Masuk (Rp)</label>
                                <div class="flex items-center gap-1.5 text-[10px]">
                                    <template v-if="!isFullPaymentOnly">
                                        <button type="button" @click="setPresetQuickAmount('partial')" class="text-teal-700 dark:text-teal-400 font-bold hover:underline">Preset DP {{ dpPercentage }}%</button>
                                        <span class="text-slate-300">|</span>
                                    </template>
                                    <button type="button" @click="setPresetQuickAmount('paid')" class="text-emerald-700 dark:text-emerald-400 font-bold hover:underline">Preset Lunas 100%</button>
                                </div>
                            </div>
                            <input v-model="quickPaymentForm.paid_admission_amount" type="number" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold text-emerald-600">
                        </div>

                        <SmpBreakdownEditor
                            v-if="isSmp && quickSmpBreakdownState"
                            v-model="quickSmpBreakdownState"
                            :applicant="quickPaymentApp"
                            :setting="setting"
                            @update:total="handleQuickSmpBreakdownTotal"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" @click="showQuickPaymentModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:text-slate-700">
                            Batal
                        </button>
                        <button type="button" @click="submitQuickPayment" class="px-5 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-500 shadow">
                            Konfirmasi Pembayaran
                        </button>
                    </div>
                </div>
            </div>

            <!-- ================= MODAL QUICK: EDIT BIODATA CALON SISWA ================= -->
            <div v-if="showEditBiodataModal && activeEditApp" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm overflow-y-auto">
                <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-2xl w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 my-8 max-h-[90vh] overflow-y-auto space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                        <div>
                            <span class="text-[10px] font-bold text-emerald-700 dark:text-emerald-400 font-mono">{{ activeEditApp.registration_number }}</span>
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

            <!-- ================= MODAL PANTAUAN 72 DATA INDEN & ANGKET SD ================= -->
            <div v-if="showIndenModal && indenMasterStats" class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-950/75 backdrop-blur-xs overflow-y-auto" @click.self="showIndenModal = false">
                <div class="bg-white dark:bg-slate-900 rounded-2xl sm:rounded-3xl max-w-4xl w-full p-4 sm:p-6 shadow-2xl border border-slate-200 dark:border-slate-800 my-6 max-h-[90vh] flex flex-col space-y-4">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-3">
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-purple-700 dark:text-purple-400 block">Rekonsiliasi Otomatis Nomor WA &amp; Nama</span>
                            <h3 class="text-sm sm:text-base font-black text-slate-900 dark:text-white">
                                Master Data Angket &amp; Inden SD Namira ({{ indenMasterStats.total }} Calon Siswa)
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Sistem otomatis menandai pendaftar sebagai <strong>Jalur Inden</strong> apabila Nomor WA atau Nama Lengkap cocok dengan daftar ini.
                            </p>
                        </div>
                        <button type="button" @click="showIndenModal = false" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700">
                            <XMarkIcon class="w-5 h-5" />
                        </button>
                    </div>

                    <!-- Filter Tabs & Search -->
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5">
                        <div class="grid grid-cols-3 gap-1.5 bg-slate-100 dark:bg-slate-800 p-1 rounded-xl text-[11px] font-bold">
                            <button
                                type="button"
                                @click="indenFilter = 'all'"
                                class="py-1.5 px-2.5 rounded-lg transition text-center"
                                :class="indenFilter === 'all' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-2xs' : 'text-slate-500'"
                            >
                                Semua ({{ indenMasterStats.total }})
                            </button>
                            <button
                                type="button"
                                @click="indenFilter = 'unregistered'"
                                class="py-1.5 px-2.5 rounded-lg transition text-center"
                                :class="indenFilter === 'unregistered' ? 'bg-rose-600 text-white shadow-2xs' : 'text-rose-600'"
                            >
                                Belum Daftar ({{ indenMasterStats.unregistered }})
                            </button>
                            <button
                                type="button"
                                @click="indenFilter = 'registered'"
                                class="py-1.5 px-2.5 rounded-lg transition text-center"
                                :class="indenFilter === 'registered' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-emerald-700'"
                            >
                                Sudah Daftar ({{ indenMasterStats.registered }})
                            </button>
                        </div>

                        <div class="relative flex-1 sm:max-w-xs">
                            <MagnifyingGlassIcon class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                v-model="indenSearch"
                                type="text"
                                placeholder="Cari nama anak, no WA, asal TK..."
                                class="w-full pl-9 pr-3 py-1.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs text-slate-900 dark:text-white"
                            />
                        </div>
                    </div>

                    <!-- Scrollable List -->
                    <div class="overflow-y-auto flex-1 border border-slate-200 dark:border-slate-800 rounded-xl divide-y divide-slate-100 dark:divide-slate-800">
                        <div v-if="isLoadingIndenList" class="p-8 text-center text-xs text-slate-400 animate-pulse">
                            Memuat daftar master inden...
                        </div>
                        <div
                            v-else
                            v-for="item in filteredIndenMaster"
                            :key="`inden-${item.no}`"
                            class="p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition text-xs"
                        >
                            <div class="flex items-start gap-2.5 min-w-0">
                                <span class="w-6 h-6 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 font-mono text-[10px] font-bold flex items-center justify-center shrink-0 mt-0.5">
                                    {{ item.no }}
                                </span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <strong class="font-bold text-slate-900 dark:text-white truncate">{{ item.full_name }}</strong>
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400">
                                            {{ item.previous_school }}
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-slate-500 font-mono mt-0.5">
                                        WA: {{ item.phone }} &bull; <span class="font-sans">{{ item.source_label }}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center justify-between sm:justify-end gap-2 shrink-0 pt-1 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                                <template v-if="item.is_registered">
                                    <span class="px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-800 font-bold text-[10px] inline-flex items-center gap-1">
                                        <CheckCircleIcon class="w-3.5 h-3.5" />
                                        <span>Sudah Daftar ({{ item.registration_number }})</span>
                                    </span>
                                    <Link
                                        v-if="item.applicant_id"
                                        :href="route('spmb.admin.show', item.applicant_id)"
                                        class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold text-[10px] hover:bg-slate-800"
                                    >
                                        Buka Detail
                                    </Link>
                                </template>
                                <template v-else>
                                    <span class="px-2 py-0.5 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 font-bold text-[10px]">
                                        Belum Isi Form
                                    </span>
                                    <a
                                        :href="item.wa_followup_link"
                                        target="_blank"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] transition shadow-2xs"
                                    >
                                        <ChatBubbleLeftRightIcon class="w-3.5 h-3.5" />
                                        <span>Follow-Up WA</span>
                                    </a>
                                </template>
                            </div>
                        </div>

                        <div v-if="filteredIndenMaster.length === 0" class="p-6 text-center text-xs text-slate-400">
                            Tidak ada data Inden yang cocok dengan pencarian.
                        </div>
                    </div>

                    <div class="flex items-center justify-end pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" @click="showIndenModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>

            <!-- Bulk VA Import Modal (2-Step: Template/Upload -> Preview/Commit) -->
            <div v-if="showVaImportModal" class="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
                <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 max-w-4xl w-full p-5 sm:p-6 shadow-2xl space-y-4 max-h-[90vh] flex flex-col">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h3 class="text-base sm:text-lg font-black text-slate-900 dark:text-white flex items-center gap-2">
                                <CreditCardIcon class="w-5 h-5 text-indigo-600" />
                                <span>Import Massal Nomor Virtual Account ({{ unit?.name || 'SPMB' }})</span>
                            </h3>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                Skema aktif unit:
                                <strong class="text-slate-700 dark:text-slate-200">
                                    {{ isFullPaymentOnly ? 'Langsung Lunas 100%' : `DP ${dpPercentage}% & Pelunasan 100%` }}
                                </strong>
                            </p>
                        </div>
                        <button type="button" @click="showVaImportModal = false" class="text-slate-400 hover:text-slate-600">
                            <XMarkIcon class="w-5 h-5" />
                        </button>
                    </div>

                    <!-- Error Banner -->
                    <div v-if="vaImportError" class="rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 px-3.5 py-2.5 text-xs text-rose-700 dark:text-rose-300 flex items-start gap-2">
                        <ExclamationTriangleIcon class="w-4 h-4 shrink-0 mt-0.5" />
                        <span>{{ vaImportError }}</span>
                    </div>

                    <!-- STEP 1: Download Template & Upload -->
                    <div v-if="vaImportStep === 'upload'" class="space-y-4 overflow-y-auto pr-1">
                        <!-- Template Download Box -->
                        <div class="rounded-xl bg-emerald-50/70 dark:bg-emerald-950/25 border border-emerald-200 dark:border-emerald-800/60 p-4 space-y-3">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <h4 class="text-xs font-black text-emerald-900 dark:text-emerald-200 uppercase tracking-wider">
                                        1. Download Template Excel (.xlsx)
                                    </h4>
                                    <p class="text-[11px] text-emerald-800/80 dark:text-emerald-300/80 mt-0.5">
                                        File otomatis terisi No. Registrasi, Nama Siswa, & Total Biaya default unit. Kolom No. VA sudah dikunci format Text agar 16 digit tidak rusak menjadi E+.
                                    </p>
                                </div>
                                <a
                                    :href="vaTemplateDownloadUrl"
                                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition shadow-xs shrink-0"
                                >
                                    <ArrowDownTrayIcon class="w-4 h-4" />
                                    <span>Download Template VA</span>
                                </a>
                            </div>

                            <div class="flex flex-wrap gap-4 pt-1 border-t border-emerald-200/70 dark:border-emerald-800/40 text-xs">
                                <label class="inline-flex items-center gap-2 cursor-pointer text-slate-700 dark:text-slate-300">
                                    <input v-model="vaTemplateOnlyAccepted" type="checkbox" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" />
                                    <span>Hanya siswa sudah Lulus Seleksi (Accepted)</span>
                                </label>
                                <label class="inline-flex items-center gap-2 cursor-pointer text-slate-700 dark:text-slate-300">
                                    <input v-model="vaTemplateIncludeExisting" type="checkbox" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" />
                                    <span>Sertakan yang sudah memiliki No. VA</span>
                                </label>
                            </div>
                        </div>

                        <!-- Optional Global Deadlines -->
                        <div class="rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 p-4 space-y-3">
                            <div>
                                <h4 class="text-xs font-black text-slate-800 dark:text-slate-200 uppercase tracking-wider">
                                    2. Samakan Batas Bayar Global (Opsional)
                                </h4>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                    Isi di sini jika tanggal batas bayar semua siswa sama, supaya tidak perlu copy-paste berulang di Excel. Jika di Excel ada tanggal per anak, tanggal Excel tetap diprioritaskan.
                                </p>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div v-if="!isFullPaymentOnly">
                                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">
                                        Batas Bayar DP {{ dpPercentage }}% (Global)
                                    </label>
                                    <input v-model="vaGlobalDpDeadline" type="date" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs text-slate-900 dark:text-white" />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">
                                        Batas Bayar Lunas 100% (Global)
                                    </label>
                                    <input v-model="vaGlobalFullDeadline" type="date" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs text-slate-900 dark:text-white" />
                                </div>
                            </div>
                        </div>

                        <!-- File Upload Zone -->
                        <div class="space-y-1.5">
                            <label class="block text-xs font-black text-slate-800 dark:text-slate-200 uppercase tracking-wider">
                                3. Upload File Template yang Sudah Diisi (.xlsx / .xls / .csv)
                            </label>
                            <label class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed border-indigo-300 dark:border-indigo-700 bg-indigo-50/40 dark:bg-indigo-950/20 hover:bg-indigo-50/80 dark:hover:bg-indigo-950/35 p-5 cursor-pointer transition text-center">
                                <ArrowUpTrayIcon class="w-7 h-7 text-indigo-600 mb-1.5" />
                                <span v-if="vaImportFile" class="text-xs font-bold text-indigo-700 dark:text-indigo-300">
                                    {{ vaImportFile.name }}
                                </span>
                                <span v-else class="text-xs font-bold text-slate-700 dark:text-slate-300">
                                    Klik untuk memilih file Excel (.xlsx / .xls / .csv)
                                </span>
                                <span class="text-[11px] text-slate-400 mt-0.5">Maksimal 5 MB</span>
                                <input type="file" accept=".xlsx,.xls,.csv,.txt" class="hidden" @change="handleVaFileChange" />
                            </label>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                            <button type="button" @click="showVaImportModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
                                Batal
                            </button>
                            <button
                                type="button"
                                :disabled="!vaImportFile || vaPreviewLoading"
                                @click="submitVaPreview"
                                class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white text-xs font-bold transition shadow-xs"
                            >
                                <span>{{ vaPreviewLoading ? 'Memeriksa File...' : 'Cek & Preview Data' }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- STEP 2: Preview & Confirm Commit -->
                    <div v-else-if="vaPreviewData" class="flex flex-col gap-3 min-h-0 flex-1">
                        <!-- Summary Metrics -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs">
                            <div class="rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 p-2.5">
                                <div class="text-[10px] font-bold text-emerald-700 dark:text-emerald-400 uppercase">VA Baru</div>
                                <div class="text-lg font-black text-emerald-800 dark:text-emerald-300">{{ vaPreviewData.summary?.new_count || 0 }}</div>
                            </div>
                            <div class="rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 p-2.5">
                                <div class="text-[10px] font-bold text-amber-700 dark:text-amber-400 uppercase">Timpa VA Lama</div>
                                <div class="text-lg font-black text-amber-800 dark:text-amber-300">{{ vaPreviewData.summary?.overwrite_count || 0 }}</div>
                            </div>
                            <div class="rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-2.5">
                                <div class="text-[10px] font-bold text-slate-600 dark:text-slate-400 uppercase">Dilewati (Kosong)</div>
                                <div class="text-lg font-black text-slate-700 dark:text-slate-200">
                                    {{ (vaPreviewData.summary?.skipped_count || 0) + (vaPreviewData.summary?.unchanged_count || 0) }}
                                </div>
                            </div>
                            <div class="rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 p-2.5">
                                <div class="text-[10px] font-bold text-rose-700 dark:text-rose-400 uppercase">Baris Error</div>
                                <div class="text-lg font-black text-rose-800 dark:text-rose-300">{{ vaPreviewData.summary?.error_count || 0 }}</div>
                            </div>
                        </div>

                        <div v-if="(vaPreviewData.summary?.overwrite_count || 0) > 0" class="flex items-center justify-between rounded-xl bg-amber-50/70 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-800 px-3.5 py-2 text-xs">
                            <label class="inline-flex items-center gap-2 cursor-pointer text-amber-900 dark:text-amber-200 font-semibold">
                                <input v-model="vaSkipExisting" type="checkbox" class="rounded border-amber-400 text-amber-600 focus:ring-amber-500" />
                                <span>Lewati siswa yang sudah punya No. VA (jangan timpa VA lama)</span>
                            </label>
                        </div>

                        <!-- Scrollable Preview Table -->
                        <div class="overflow-auto flex-1 border border-slate-200 dark:border-slate-800 rounded-xl">
                            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-xs">
                                <thead class="bg-slate-50 dark:bg-slate-800/80 sticky top-0 text-[10px] uppercase font-bold text-slate-500">
                                    <tr>
                                        <th class="px-3 py-2 text-left">Baris</th>
                                        <th class="px-3 py-2 text-left">No. Reg & Nama</th>
                                        <th class="px-3 py-2 text-left">No. Virtual Account</th>
                                        <th class="px-3 py-2 text-right">Total Biaya</th>
                                        <th class="px-3 py-2 text-left">Batas Bayar</th>
                                        <th class="px-3 py-2 text-left">Status Cek</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    <tr v-for="row in vaPreviewData.rows" :key="`va-row-${row.row_number}-${row.registration_number}`" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                        <td class="px-3 py-2 font-mono text-slate-500">{{ row.row_number }}</td>
                                        <td class="px-3 py-2">
                                            <div class="font-bold text-slate-900 dark:text-white">{{ row.full_name }}</div>
                                            <div class="font-mono text-[10px] text-slate-500">{{ row.registration_number }}</div>
                                        </td>
                                        <td class="px-3 py-2 font-mono">
                                            <div v-if="row.existing_va && row.new_va && row.existing_va !== row.new_va" class="text-[10px] text-slate-400 line-through">
                                                {{ row.existing_va }}
                                            </div>
                                            <div class="font-bold text-slate-900 dark:text-slate-100">{{ row.new_va || '-' }}</div>
                                        </td>
                                        <td class="px-3 py-2 text-right font-semibold text-slate-700 dark:text-slate-300">
                                            {{ row.total_admission_fee !== null ? formatRupiah(row.total_admission_fee) : '-' }}
                                        </td>
                                        <td class="px-3 py-2 text-[11px] text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                            <div v-if="!vaPreviewData.is_full_payment_only && row.down_payment_deadline">
                                                DP: {{ row.down_payment_deadline }}
                                            </div>
                                            <div v-if="row.full_payment_deadline">
                                                Lunas: {{ row.full_payment_deadline }}
                                            </div>
                                            <span v-if="(!row.down_payment_deadline || vaPreviewData.is_full_payment_only) && !row.full_payment_deadline" class="text-slate-400">-</span>
                                        </td>
                                        <td class="px-3 py-2">
                                            <span
                                                class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold"
                                                :class="{
                                                    'bg-emerald-100 text-emerald-800': row.action === 'new',
                                                    'bg-amber-100 text-amber-800': row.action === 'overwrite' && !vaSkipExisting,
                                                    'bg-slate-200 text-slate-600': row.action === 'skip' || row.action === 'unchanged' || (row.action === 'overwrite' && vaSkipExisting),
                                                    'bg-rose-100 text-rose-800': row.action === 'error',
                                                }"
                                            >
                                                {{ row.action === 'overwrite' && vaSkipExisting ? 'Dilewati (Sudah punya VA)' : row.message }}
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                            <button
                                type="button"
                                @click="vaImportStep = 'upload'; vaImportError = '';"
                                class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold"
                            >
                                &larr; Upload Ulang File
                            </button>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="showVaImportModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    :disabled="vaRowsToCommit.length === 0 || vaCommitLoading"
                                    @click="submitVaCommit"
                                    class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white text-xs font-bold transition shadow-xs"
                                >
                                    <span>{{ vaCommitLoading ? 'Menyimpan...' : `Terapkan Simpan (${vaRowsToCommit.length} Siswa)` }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ================= MODAL QUICK: TANDAI MENGUNDURKAN DIRI ================= -->
            <div v-if="showWithdrawModal && withdrawTargetApp" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
                <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                <ArrowRightOnRectangleIcon class="w-5 h-5 text-orange-600" />
                                <span>Tandai Mengundurkan Diri</span>
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                {{ withdrawTargetApp.full_name }} &bull; <span class="font-mono">{{ withdrawTargetApp.registration_number }}</span>
                            </p>
                        </div>
                        <button type="button" @click="showWithdrawModal = false" class="p-1 rounded-lg text-slate-400 hover:text-slate-700">
                            <XMarkIcon class="w-5 h-5" />
                        </button>
                    </div>

                    <div class="p-3.5 rounded-xl bg-orange-50 dark:bg-orange-950/40 border border-orange-200 dark:border-orange-800 text-[11px] text-orange-900 dark:text-orange-200 space-y-1 leading-relaxed">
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
                                placeholder="Contoh: Memilih sekolah lain"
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
                                placeholder="Contoh: Orang tua mengonfirmasi via WhatsApp sudah diterima di sekolah lain"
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
