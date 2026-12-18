<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    AcademicCapIcon,
    ArrowDownTrayIcon,
    ArrowRightOnRectangleIcon,
    CalendarDaysIcon,
    CheckBadgeIcon,
    CheckCircleIcon,
    ChevronDownIcon,
    ClockIcon,
    CreditCardIcon,
    DocumentTextIcon,
    ExclamationTriangleIcon,
    HomeIcon,
    MapPinIcon,
    PencilSquareIcon,
    PhoneIcon,
    PhotoIcon,
    UserIcon,
    XMarkIcon,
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

// Mobile tab navigation (Beranda | Berkas | Profil) — Desktop shows full two-column workspace
const mobileTab = ref('home');

// Non-blocking inline feedback toast
const toastMessage = ref('');
const toastTone = ref('success');
let toastTimer = null;

const showToast = (msg, tone = 'success') => {
    toastMessage.value = msg;
    toastTone.value = tone;
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toastMessage.value = '';
    }, 4500);
};

onUnmounted(() => {
    if (toastTimer) clearTimeout(toastTimer);
});

const applicantAcademicYear = computed(
    () => props.applicant?.academic_year || props.setting?.academic_year || '2027/2028'
);
const isWithdrawn = computed(() => props.applicant?.status === 'withdrawn');
const isInactive = computed(() => ['withdrawn', 'cancelled'].includes(props.applicant?.status));

const unitCode = computed(() => (props.applicant?.unit?.code || '').toUpperCase());
const unitNameLower = computed(() => (props.applicant?.unit?.name || '').toLowerCase());

const isKb = computed(
    () =>
        ['KB-KRA', 'KB-DRI', 'KB'].includes(unitCode.value) ||
        unitNameLower.value.includes('kb ') ||
        unitNameLower.value.includes('kelompok bermain')
);
const isTk = computed(
    () =>
        !isKb.value &&
        (['TK-KRA', 'TK-DRI', 'TK'].includes(unitCode.value) || unitNameLower.value.includes('tk '))
);
const isTkKb = computed(() => isKb.value || isTk.value);
const isSmp = computed(() => unitCode.value === 'SMP' || unitNameLower.value.includes('smp'));

const unitLogoWebp = computed(() => {
    if (isSmp.value) return '/images/landing/logo-smp.webp';
    if (isKb.value) return '/images/landing/logo-kb.webp';
    if (isTk.value) return '/images/landing/logo-tk.webp';
    return '/images/landing/logo-sd.webp';
});

const unitLogoFallback = computed(() => unitLogoWebp.value.replace('.webp', '.png'));

const unitDisplayName = computed(() => {
    if (unitCode.value === 'SD') return 'SD Namira Kraksaan';
    if (unitCode.value === 'SD-02') return 'SD Namira Kota Probolinggo';
    if (props.applicant?.unit?.name) return props.applicant.unit.name;
    return isSmp.value ? 'SMP Namira Kota Probolinggo' : 'SD Namira Kraksaan';
});

const normalizeCategoryValue = (cat) => {
    if (cat === 'external_umum' || cat === 'external' || !cat) {
        return 'eksternal_umum';
    }
    return cat;
};

const categoryDisplayLabel = computed(() => {
    if (props.applicant?.category_label) return props.applicant.category_label;
    if (['internal_tk', 'internal_sd', 'internal_kb', 'internal'].includes(props.applicant?.category)) {
        if (isSmp.value) return 'Alumni SD Namira';
        if (isTkKb.value) return 'Internal KB / Daycare Namira';
        return 'Alumni TK Namira';
    }
    return 'Pendaftar Umum';
});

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

const dpPercentage = computed(() => Number(props.setting?.min_down_payment_percentage ?? 60));
const isFullPaymentOnly = computed(() => dpPercentage.value >= 100);
const isFreeAdmission = computed(() => {
    const fee = props.applicant?.total_admission_fee;
    return fee !== null && fee !== undefined && fee !== '' && Number(fee) <= 0;
});

const isAcceptedVisible = computed(
    () =>
        props.isAnnouncementReleased &&
        ['accepted', 'partial_paid', 'fully_paid', 'enrolled'].includes(props.applicant?.status)
);

const isReceiptAvailable = computed(
    () =>
        props.isAnnouncementReleased &&
        (['partial_paid', 'fully_paid', 'enrolled'].includes(props.applicant?.status) ||
            !!props.applicant?.admission_payment_verified_at ||
            !!props.applicant?.settlement_payment_verified_at)
);

const hasPendingProofUpload = computed(
    () =>
        !isReceiptAvailable.value &&
        !isFreeAdmission.value &&
        !!(props.applicant?.re_registration_payment_proof || props.applicant?.settlement_payment_proof)
);

// Schedule formatting & smart relative badges (Hari Ini / Besok)
const formatDate = (dateStr) => {
    if (!dateStr) return null;
    return formatIndonesianDate(dateStr, { dateStyle: 'full' }) || String(dateStr);
};

const effectiveObservationDate = computed(() => {
    const raw = props.applicant?.observation_date || (!props.isFutureInden ? props.setting?.selection_date : null);
    return toDateInputValue(raw) || null;
});

const effectivePsychotestDate = computed(() => {
    const raw =
        props.applicant?.psychotest_date ||
        (isTkKb.value ? null : effectiveObservationDate.value);
    return toDateInputValue(raw) || null;
});

const showSecondAgenda = computed(() => {
    if (isSmp.value) return true;
    if (isTkKb.value) {
        return Boolean(
            props.applicant?.psychotest_date &&
                toDateInputValue(props.applicant.psychotest_date) !== effectiveObservationDate.value
        );
    }
    return true;
});

const isSameSelectionDay = computed(() => {
    if (props.isFutureInden || isSmp.value || isTkKb.value) return false;
    return Boolean(
        effectiveObservationDate.value &&
            effectivePsychotestDate.value &&
            effectiveObservationDate.value === effectivePsychotestDate.value
    );
});

const getCalendarParts = (isoDate) => {
    if (!isoDate) return null;
    const m = String(isoDate).match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!m) return null;
    const months = ['JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN', 'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES'];
    const monthIdx = Math.max(0, Math.min(11, parseInt(m[2], 10) - 1));
    return { day: m[3], month: months[monthIdx], year: m[1] };
};

const observationCalendar = computed(() => getCalendarParts(effectiveObservationDate.value));

const observationRelativeTag = computed(() => {
    if (!effectiveObservationDate.value) return null;
    const now = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    const todayStr = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
    const tomorrow = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
    const tomorrowStr = `${tomorrow.getFullYear()}-${pad(tomorrow.getMonth() + 1)}-${pad(tomorrow.getDate())}`;
    if (effectiveObservationDate.value === todayStr) return 'Hari Ini';
    if (effectiveObservationDate.value === tomorrowStr) return 'Besok';
    return null;
});

// Concise, human status label tailored per unit
const conciseStatusLabel = computed(() => {
    const st = props.applicant?.status;
    if (isWithdrawn.value) return 'Mengundurkan Diri';
    if (st === 'cancelled') return 'Dibatalkan';
    if (!props.isAnnouncementReleased && ['accepted', 'reserve', 'rejected'].includes(st)) {
        return 'Menunggu Pengumuman';
    }
    if (st === 'submitted') return 'Verifikasi Biaya Formulir';
    if (st === 'verified') return 'Terverifikasi · Menunggu Jadwal';
    if (st === 'scheduled') return isTkKb.value ? 'Terjadwal Observasi' : 'Terjadwal Seleksi';
    if (st === 'accepted') return 'Diterima · Siap Daftar Ulang';
    if (st === 'reserve') return 'Cadangan';
    if (st === 'rejected') return 'Belum Diterima';
    if (st === 'partial_paid') return `Terbayar Termin ${dpPercentage.value}%`;
    if (st === 'fully_paid') return 'Daftar Ulang Lunas';
    if (st === 'enrolled') return 'Siswa Aktif';
    return props.applicant?.status_label || 'Terdaftar';
});

// Progress timeline steps computed cleanly
const timelineSteps = computed(() => {
    const st = props.applicant?.status;
    const paidForm = Boolean(props.applicant?.registration_payment_verified_at);
    const hasSchedule = Boolean(effectiveObservationDate.value);
    const decided =
        props.isAnnouncementReleased &&
        (['accepted', 'reserve', 'rejected', 'partial_paid', 'fully_paid', 'enrolled'].includes(st) ||
            Boolean(props.applicant?.evaluation_result));
    const isAccepted =
        props.isAnnouncementReleased &&
        (['accepted', 'partial_paid', 'fully_paid', 'enrolled'].includes(st) ||
            props.applicant?.evaluation_result === 'accepted');
    const isReserve =
        props.isAnnouncementReleased && (st === 'reserve' || props.applicant?.evaluation_result === 'reserve');
    const isRejected =
        props.isAnnouncementReleased && (st === 'rejected' || props.applicant?.evaluation_result === 'rejected');

    const steps = [
        {
            key: 'form',
            title: 'Formulir Pendaftaran',
            status: 'done',
            detail: 'Terkirim',
        },
        {
            key: 'fee',
            title: 'Verifikasi Biaya Formulir',
            status: paidForm ? 'done' : 'active',
            detail: paidForm ? 'Terverifikasi' : 'Menunggu cek panitia',
        },
        {
            key: 'schedule',
            title: isSmp.value ? 'Seleksi & Observasi' : isTkKb.value ? 'Jadwal Observasi' : 'Observasi & Psikotes',
            status: hasSchedule ? (decided ? 'done' : 'active') : 'pending',
            detail: effectiveObservationDate.value
                ? formatDate(effectiveObservationDate.value)
                : props.isFutureInden
                  ? `Menunggu TA ${applicantAcademicYear.value}`
                  : 'Menunggu jadwal',
        },
        {
            key: 'decision',
            title: 'Pengumuman Hasil',
            status: decided ? (isRejected ? 'danger' : isReserve ? 'warn' : 'done') : 'pending',
            detail: !props.isAnnouncementReleased
                ? props.setting?.announcement_date
                    ? formatDate(props.setting.announcement_date)
                    : 'Menunggu rilis'
                : isAccepted
                  ? 'Diterima'
                  : isReserve
                    ? 'Cadangan'
                    : isRejected
                      ? 'Belum diterima'
                      : 'Menunggu',
        },
    ];

    if (!isFullPaymentOnly.value) {
        const dpDone = ['partial_paid', 'fully_paid', 'enrolled'].includes(st);
        steps.push({
            key: 'dp',
            title: `Daftar Ulang Termin ${dpPercentage.value}%`,
            status: dpDone ? 'done' : isAccepted ? 'active' : 'pending',
            detail: dpDone ? `Lunas ${dpPercentage.value}%` : 'Menunggu',
        });
    }

    const fullDone = ['fully_paid', 'enrolled'].includes(st);
    steps.push({
        key: 'full',
        title: isFullPaymentOnly.value ? 'Daftar Ulang 100%' : 'Pelunasan 100%',
        status: fullDone ? 'done' : st === 'partial_paid' || (isFullPaymentOnly.value && isAccepted) ? 'active' : 'pending',
        detail: fullDone ? 'Lunas' : 'Menunggu',
    });

    steps.push({
        key: 'enrolled',
        title: 'Siswa Aktif',
        status: st === 'enrolled' ? 'done' : fullDone ? 'active' : 'pending',
        detail: st === 'enrolled' ? 'Resmi terdaftar' : fullDone ? 'Menunggu penetapan' : 'Tahap akhir',
    });

    return steps;
});

const completedStepsCount = computed(() => timelineSteps.value.filter((s) => s.status === 'done').length);
const progressPercent = computed(() =>
    Math.round((completedStepsCount.value / Math.max(1, timelineSteps.value.length)) * 100)
);

const formatRupiah = (amount) => {
    if (!amount) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(
        amount
    );
};

// Re-registration payment upload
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
                showToast('Bukti pembayaran daftar ulang (100%) berhasil diunggah.');
            } else {
                showToast(
                    type === 'termin_2'
                        ? 'Bukti transfer pelunasan berhasil diunggah.'
                        : 'Bukti transfer daftar ulang Termin 1 berhasil diunggah.'
                );
            }
        },
        onError: () => {
            showToast('Gagal mengunggah bukti pembayaran. Periksa format dan ukuran file.', 'error');
        },
    });
};

// Replace initial registration fee proof (before admin verification)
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
            showToast('Bukti transfer biaya formulir berhasil diperbarui.');
        },
        onError: () => {
            showToast('Gagal memperbarui bukti transfer. Pastikan file JPG, PNG, atau PDF.', 'error');
        },
    });
};

// Flexible Supporting Documents Upload (Pas Foto, KK, Akta, KTP)
const uploadingDocType = ref(null);
const docUploadForm = useForm({
    doc_type: '',
    file: null,
});

const supportingDocs = computed(() => [
    {
        key: 'photo',
        label: 'Pas Foto 3×4',
        hint: 'Latar merah/biru · JPG/PNG',
        accept: 'image/*',
        url: props.applicant?.photo_url,
    },
    {
        key: 'family_card',
        label: 'Kartu Keluarga (KK)',
        hint: 'Foto/scan jelas · JPG/PNG/PDF',
        accept: '.jpg,.jpeg,.png,.pdf',
        url: props.applicant?.family_card_url,
    },
    {
        key: 'birth_cert',
        label: 'Akta Kelahiran',
        hint: 'Foto/scan asli · JPG/PNG/PDF',
        accept: '.jpg,.jpeg,.png,.pdf',
        url: props.applicant?.birth_cert_url,
    },
    {
        key: 'parent_id_card',
        label: 'KTP Orang Tua',
        hint: 'KTP Ayah atau Ibu · JPG/PNG/PDF',
        accept: '.jpg,.jpeg,.png,.pdf',
        url: props.applicant?.parent_id_card_url,
    },
]);

const supportingDocsCompletedCount = computed(
    () => supportingDocs.value.filter((d) => Boolean(d.url)).length
);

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
        onSuccess: () => {
            showToast('Berkas berhasil diunggah.');
        },
        onError: () => {
            showToast('Gagal mengunggah berkas. Coba file JPG, PNG, atau PDF maks. 10MB.', 'error');
        },
        onFinish: () => {
            uploadingDocType.value = null;
            e.target.value = '';
        },
    });
};

// Native accessible <dialog> for Edit Biodata (Bottom sheet on mobile, centered modal on desktop)
const editDialogRef = ref(null);
const editValidationNote = ref('');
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
    editValidationNote.value = '';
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

    if (editDialogRef.value && !editDialogRef.value.open) {
        editDialogRef.value.showModal();
    }
};

const closeEditModal = () => {
    if (editDialogRef.value?.open) {
        editDialogRef.value.close();
        editDialogRef.value.returnValue = '';
    }
};

// Light-dismiss fallback for browsers without native closedby="any" (e.g. Safari)
let pressedOutsideDialog = false;
const isOutsideDialog = (e, dialog) => {
    const r = dialog.getBoundingClientRect();
    return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
};

const handleDialogPointerDown = (e) => {
    if (!editDialogRef.value || 'closedBy' in HTMLDialogElement.prototype) return;
    pressedOutsideDialog = isOutsideDialog(e, editDialogRef.value);
};

const handleDialogPointerUp = (e) => {
    if (!editDialogRef.value || 'closedBy' in HTMLDialogElement.prototype) return;
    if (pressedOutsideDialog && isOutsideDialog(e, editDialogRef.value)) {
        closeEditModal();
    }
    pressedOutsideDialog = false;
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
    editValidationNote.value = '';
    if (!editForm.father_name && !editForm.mother_name) {
        editValidationNote.value = 'Isi minimal satu nama orang tua (Ayah atau Ibu).';
        return;
    }
    editForm.post(route('spmb.applicant.update-profile', props.applicant.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            closeEditModal();
            editForm.photo = null;
            showToast('Perubahan biodata berhasil disimpan.');
        },
    });
};

// Keep desktop smooth when switching window size
onMounted(() => {
    if (editDialogRef.value) {
        editDialogRef.value.addEventListener('close', () => {
            editDialogRef.value.returnValue = '';
        });
    }
});
</script>

<template>
    <Head :title="`Portal SPMB — ${unitDisplayName}`" />

    <div class="portal-shell min-h-[100dvh] bg-[#F7F6F2] text-stone-900 font-sans flex flex-col selection:bg-emerald-100 selection:text-emerald-950">
        <!-- Compact Single-Row Sticky Header -->
        <header class="sticky top-0 z-30 bg-[#F7F6F2]/95 backdrop-blur-xs border-b border-[#E5E2DA]">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-lg bg-white border border-[#E5E2DA] p-1 flex items-center justify-center shrink-0">
                        <img
                            :src="unitLogoWebp"
                            :alt="`Logo ${unitDisplayName}`"
                            width="28"
                            height="28"
                            class="w-full h-full object-contain"
                            :onerror="`this.onerror=null; this.src='${unitLogoFallback}';`"
                        />
                    </div>
                    <div class="min-w-0">
                        <span class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-500 leading-none">
                            Portal Wali Murid · SPMB
                        </span>
                        <h1 class="text-sm font-bold text-[#0B2820] leading-tight truncate mt-0.5">
                            {{ unitDisplayName }}
                        </h1>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <a
                        :href="panitiaWaLink"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="hidden sm:inline-flex items-center gap-1.5 min-h-[40px] px-3.5 rounded-lg bg-white hover:bg-stone-50 active:scale-[0.98] text-[#0B2820] border border-[#D8D4C9] text-xs font-semibold transition"
                    >
                        <PhoneIcon class="w-4 h-4 text-[#0F766E]" aria-hidden="true" />
                        <span>Bantuan Panitia</span>
                    </a>

                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[44px] sm:min-h-[40px] px-3 rounded-lg bg-white hover:bg-rose-50 hover:text-rose-800 hover:border-rose-200 active:scale-[0.98] border border-[#D8D4C9] text-stone-700 text-xs font-semibold transition"
                    >
                        <ArrowRightOnRectangleIcon class="w-4 h-4" aria-hidden="true" />
                        <span>Keluar</span>
                    </Link>
                </div>
            </div>
        </header>

        <!-- Main Workspace (Extra bottom clearance on mobile for safe-area tab bar) -->
        <main class="max-w-6xl mx-auto w-full px-4 sm:px-6 pt-4 sm:pt-7 pb-28 lg:pb-12 flex-1">
            <!-- Sibling Switcher (Only when parent has multiple registered children) -->
            <div v-if="siblings && siblings.length > 1" class="mb-4 flex items-center gap-2 overflow-x-auto pb-1 -mx-1 px-1">
                <span class="text-[11px] font-semibold text-stone-500 shrink-0">Ananda:</span>
                <a
                    v-for="sib in siblings"
                    :key="sib.id"
                    :href="route('spmb.applicant.dashboard', { applicant_id: sib.id })"
                    class="min-h-[40px] inline-flex items-center px-3.5 rounded-lg text-xs font-semibold whitespace-nowrap border transition shrink-0"
                    :class="
                        sib.id === applicant.id
                            ? 'bg-[#0B2820] text-white border-[#0B2820]'
                            : 'bg-white hover:bg-stone-50 text-stone-700 border-[#DDD9CE]'
                    "
                >
                    {{ sib.full_name }}
                    <span class="ml-1.5 opacity-75 text-[11px]">· {{ sib.academic_year }}</span>
                </a>
            </div>

            <!-- Inline Feedback Toast / Flash Messages -->
            <div
                v-if="toastMessage || $page.props.flash?.success"
                role="status"
                aria-live="polite"
                class="mb-4 px-4 py-3 rounded-xl border text-xs sm:text-sm font-medium flex items-center justify-between gap-3"
                :class="
                    toastTone === 'error'
                        ? 'bg-rose-50 border-rose-200 text-rose-900'
                        : 'bg-emerald-50 border-emerald-200 text-emerald-950'
                "
            >
                <span>{{ toastMessage || $page.props.flash.success }}</span>
                <button
                    v-if="toastMessage"
                    type="button"
                    aria-label="Tutup pemberitahuan"
                    @click="toastMessage = ''"
                    class="min-w-[32px] min-h-[32px] inline-flex items-center justify-center rounded-lg hover:bg-black/5 shrink-0"
                >
                    <XMarkIcon class="w-4 h-4" aria-hidden="true" />
                </button>
            </div>

            <div
                v-if="$page.props.flash?.error"
                role="alert"
                class="mb-4 px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-xs sm:text-sm text-rose-900 font-medium"
            >
                {{ $page.props.flash.error }}
            </div>

            <!-- Two-Column Desktop Architecture / Focused Mobile Tabs -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 lg:gap-7 items-start">
                <!-- ================= LEFT COLUMN: SIGNATURE ADMISSIONS PASSBOOK ================= -->
                <aside
                    class="lg:col-span-4 lg:sticky lg:top-20 space-y-4"
                    :class="mobileTab !== 'home' ? 'hidden lg:block' : 'block'"
                >
                    <!-- SIGNATURE ELEMENT: Official Digital Kartu Pendaftaran Passbook -->
                    <section
                        aria-label="Kartu Pendaftaran Ananda"
                        class="bg-[#0B2820] text-white rounded-2xl overflow-hidden border border-[#163F33] shadow-[0_12px_32px_rgba(11,40,32,0.12)]"
                    >
                        <!-- Passbook Top Identity Band -->
                        <div class="p-5 pb-4">
                            <div class="flex items-center justify-between gap-2 mb-4">
                                <span class="font-mono text-[11px] font-semibold tracking-wider text-emerald-200/90 bg-white/10 px-2.5 py-1 rounded-md">
                                    {{ applicant.registration_number }}
                                </span>
                                <span class="text-[11px] font-semibold text-stone-300">
                                    TA {{ applicantAcademicYear }}
                                </span>
                            </div>

                            <div class="flex items-center gap-3.5">
                                <!-- Pas Foto 3x4 with reserved aspect ratio -->
                                <div class="w-16 aspect-[3/4] rounded-xl bg-white/10 border border-white/20 overflow-hidden shrink-0 flex items-center justify-center">
                                    <img
                                        v-if="applicant.photo_url"
                                        :src="applicant.photo_url"
                                        :alt="`Pas foto ${applicant.full_name}`"
                                        class="w-full h-full object-cover"
                                    />
                                    <span v-else class="text-[11px] font-mono text-white/60">3×4</span>
                                </div>

                                <div class="min-w-0 flex-1">
                                    <h2 class="text-lg sm:text-xl font-bold leading-snug tracking-tight text-white break-words">
                                        {{ applicant.full_name }}
                                    </h2>
                                    <p class="text-xs text-emerald-100/80 mt-1 truncate">
                                        {{ unitDisplayName }}
                                    </p>
                                    <div class="mt-2.5 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-semibold"
                                        :class="
                                            isWithdrawn
                                                ? 'bg-rose-500/20 text-rose-100 border border-rose-300/30'
                                                : 'bg-white/12 text-amber-200 border border-amber-300/25'
                                        "
                                    >
                                        <span
                                            class="w-1.5 h-1.5 rounded-full shrink-0"
                                            :class="isWithdrawn ? 'bg-rose-300' : 'bg-amber-300'"
                                            aria-hidden="true"
                                        />
                                        <span>{{ conciseStatusLabel }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Perforated Ticket Tear Line -->
                        <div class="relative flex items-center px-5">
                            <div class="w-full border-t border-dashed border-white/20" />
                        </div>

                        <!-- Passbook Bottom Summary & Primary Action -->
                        <div class="p-5 pt-4 bg-[#081F19] space-y-3.5">
                            <div v-if="!isInactive" class="grid grid-cols-2 gap-3 text-xs">
                                <div>
                                    <span class="block text-[10px] uppercase tracking-wider text-emerald-200/60">
                                        {{ isTkKb ? 'Observasi' : isSmp ? 'Seleksi' : 'Jadwal Tes' }}
                                    </span>
                                    <strong class="block font-semibold text-white mt-0.5 leading-snug">
                                        {{
                                            effectiveObservationDate
                                                ? formatIndonesianDate(effectiveObservationDate, { day: 'numeric', month: 'short', year: 'numeric' })
                                                : 'Menunggu'
                                        }}
                                    </strong>
                                </div>
                                <div>
                                    <span class="block text-[10px] uppercase tracking-wider text-emerald-200/60">
                                        Kelengkapan Berkas
                                    </span>
                                    <strong class="block font-mono font-semibold mt-0.5"
                                        :class="supportingDocsCompletedCount === 4 ? 'text-emerald-300' : 'text-amber-300'"
                                    >
                                        {{ supportingDocsCompletedCount }}/4 Lengkap
                                    </strong>
                                </div>
                            </div>

                            <!-- Single Primary Pass Action -->
                            <div v-if="!isInactive" class="flex gap-2">
                                <a
                                    :href="route('spmb.applicant.print-card', applicant.id)"
                                    target="_blank"
                                    class="flex-1 min-h-[44px] inline-flex items-center justify-center gap-2 px-4 rounded-xl bg-white hover:bg-stone-100 active:scale-[0.98] text-[#0B2820] font-bold text-xs sm:text-sm transition"
                                >
                                    <ArrowDownTrayIcon class="w-4 h-4 shrink-0" aria-hidden="true" />
                                    <span>Kartu Peserta (PDF)</span>
                                </a>
                                <button
                                    v-if="applicant.status !== 'enrolled'"
                                    type="button"
                                    @click="openEditModal"
                                    aria-label="Edit biodata ananda"
                                    class="min-h-[44px] min-w-[44px] px-3 inline-flex items-center justify-center rounded-xl bg-white/10 hover:bg-white/15 active:scale-[0.98] text-white border border-white/15 transition"
                                >
                                    <PencilSquareIcon class="w-4 h-4" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                    </section>

                    <!-- Desktop Quick Timeline Rail (Collapsible on mobile inside main flow) -->
                    <section v-if="!isInactive" class="hidden lg:block bg-white border border-[#E5E2DA] rounded-2xl p-5">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-stone-500">
                                Progres Pendaftaran
                            </h3>
                            <span class="font-mono text-xs font-bold text-[#0B2820]">
                                {{ progressPercent }}%
                            </span>
                        </div>
                        <div class="w-full h-1.5 bg-stone-100 rounded-full overflow-hidden mb-4">
                            <div
                                class="h-full bg-[#0F766E] rounded-full transition-all duration-300"
                                :style="{ width: `${progressPercent}%` }"
                            />
                        </div>
                        <ol class="space-y-3">
                            <li
                                v-for="(step, idx) in timelineSteps"
                                :key="step.key"
                                class="flex items-start gap-3 text-xs"
                            >
                                <span
                                    class="w-5 h-5 rounded-full flex items-center justify-center text-[10px] font-mono font-bold shrink-0 mt-0.5"
                                    :class="
                                        step.status === 'done'
                                            ? 'bg-[#0F766E] text-white'
                                            : step.status === 'active'
                                              ? 'bg-amber-100 text-amber-900 border border-amber-400'
                                              : step.status === 'danger'
                                                ? 'bg-rose-100 text-rose-800'
                                                : 'bg-stone-100 text-stone-400'
                                    "
                                >
                                    <CheckCircleIcon v-if="step.status === 'done'" class="w-3.5 h-3.5" aria-hidden="true" />
                                    <span v-else>{{ idx + 1 }}</span>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div
                                        class="font-semibold leading-tight"
                                        :class="step.status === 'pending' ? 'text-stone-400' : 'text-stone-900'"
                                    >
                                        {{ step.title }}
                                    </div>
                                    <div class="text-[11px] text-stone-500 mt-0.5">{{ step.detail }}</div>
                                </div>
                            </li>
                        </ol>
                    </section>
                </aside>

                <!-- ================= RIGHT COLUMN: ACTIONABLE WORKSPACE ================= -->
                <div class="lg:col-span-8 space-y-5">
                    <!-- TAB 1 (MOBILE: BERANDA) + ALWAYS SHOWN ON DESKTOP -->
                    <div :class="mobileTab !== 'home' ? 'hidden lg:block' : 'block'" class="space-y-4 sm:space-y-5">
                        <!-- Withdrawn Status Card -->
                        <section
                            v-if="isWithdrawn"
                            class="bg-white border border-rose-200 border-l-4 border-l-rose-700 rounded-2xl p-5 space-y-3"
                        >
                            <div class="flex items-start gap-3">
                                <ExclamationTriangleIcon class="w-5 h-5 text-rose-700 shrink-0 mt-0.5" aria-hidden="true" />
                                <div class="space-y-1.5 text-sm text-stone-700">
                                    <h3 class="font-bold text-stone-900">Pendaftaran Dicatat Mengundurkan Diri</h3>
                                    <p class="text-xs sm:text-sm leading-relaxed">
                                        Ananda <strong>{{ applicant.full_name }}</strong> ({{ unitDisplayName }} TA {{ applicantAcademicYear }})
                                        <span v-if="applicant.withdrawn_at"> per {{ formatIndonesianDate(applicant.withdrawn_at) }}</span>.
                                        <span v-if="applicant.withdrawal_reason"> Alasan: {{ applicant.withdrawal_reason }}.</span>
                                    </p>
                                    <p class="text-xs text-stone-500">
                                        Biaya formulir bersifat non-refundable. Hubungi panitia jika perlu aktivasi ulang.
                                    </p>
                                    <div class="pt-2 flex flex-wrap gap-2">
                                        <a
                                            v-if="applicant.registration_payment_proof_url"
                                            :href="applicant.registration_payment_proof_url"
                                            target="_blank"
                                            class="min-h-[44px] inline-flex items-center gap-1.5 px-3.5 rounded-xl bg-stone-100 hover:bg-stone-200 text-stone-800 text-xs font-semibold transition"
                                        >
                                            <DocumentTextIcon class="w-4 h-4" aria-hidden="true" />
                                            <span>Arsip Bukti Bayar</span>
                                        </a>
                                        <a
                                            :href="panitiaWaLink"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="min-h-[44px] inline-flex items-center gap-1.5 px-4 rounded-xl bg-[#0B2820] hover:bg-[#134034] text-white text-xs font-semibold transition"
                                        >
                                            <PhoneIcon class="w-4 h-4" aria-hidden="true" />
                                            <span>Hubungi Panitia</span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Single Calm Contextual Strip (Inden OR Pengumuman Date — Zero Gradient Slop) -->
                        <div
                            v-if="!isInactive && isFutureInden"
                            class="bg-white border border-[#E5E2DA] border-l-4 border-l-[#0B2820] rounded-xl px-4 py-3.5 flex items-start gap-3"
                        >
                            <CalendarDaysIcon class="w-5 h-5 text-[#0B2820] shrink-0 mt-0.5" aria-hidden="true" />
                            <div class="text-xs sm:text-sm">
                                <strong class="font-bold text-stone-900">Jalur Inden TA {{ applicantAcademicYear }}</strong>
                                <p class="text-stone-600 mt-0.5 leading-relaxed">
                                    Kursi prioritas ananda telah tercatat. Jadwal observasi diinfokan menjelang periode TA {{ applicantAcademicYear }}.
                                </p>
                            </div>
                        </div>

                        <!-- PRIMARY SCHEDULE CARD (Hero Action Block for Parents!) -->
                        <section
                            v-if="!isInactive"
                            aria-labelledby="schedule-heading"
                            class="bg-white border border-[#E5E2DA] rounded-2xl overflow-hidden"
                        >
                            <div class="px-5 py-4 border-b border-[#EFECE4] flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2">
                                    <CalendarDaysIcon class="w-4 h-4 text-[#0F766E] shrink-0" aria-hidden="true" />
                                    <h3 id="schedule-heading" class="text-sm font-bold text-stone-900">
                                        {{ isTkKb ? 'Jadwal Observasi Ananda' : isSmp ? 'Jadwal Seleksi & Observasi' : 'Jadwal Seleksi Tatap Muka' }}
                                    </h3>
                                </div>
                                <span
                                    v-if="observationRelativeTag"
                                    class="px-2.5 py-0.5 rounded-md text-[11px] font-bold uppercase tracking-wide"
                                    :class="
                                        observationRelativeTag === 'Hari Ini'
                                            ? 'bg-[#0B2820] text-amber-300'
                                            : 'bg-amber-100 text-amber-900'
                                    "
                                >
                                    {{ observationRelativeTag }}
                                </span>
                                <span
                                    v-else-if="isSameSelectionDay"
                                    class="text-[11px] font-semibold text-[#0F766E]"
                                >
                                    1 Hari Bersamaan
                                </span>
                            </div>

                            <div class="p-5">
                                <!-- Clean Single-Agenda Layout (TK/KB Kraksaan) OR 2-Column Split (SD/SMP) -->
                                <div
                                    class="grid grid-cols-1 gap-4"
                                    :class="showSecondAgenda ? 'sm:grid-cols-2' : ''"
                                >
                                    <!-- Agenda 1: Observasi -->
                                    <div class="flex items-start gap-4 p-4 rounded-xl bg-[#FAF9F6] border border-[#EAE7DF]">
                                        <!-- Calendar Tile -->
                                        <div
                                            v-if="observationCalendar"
                                            class="w-14 shrink-0 rounded-xl overflow-hidden border border-[#DDD9CE] bg-white text-center"
                                        >
                                            <div class="bg-[#0B2820] text-white text-[10px] font-bold tracking-wider py-1">
                                                {{ observationCalendar.month }}
                                            </div>
                                            <div class="py-1.5 font-mono text-xl font-bold text-stone-900 leading-none">
                                                {{ observationCalendar.day }}
                                            </div>
                                        </div>

                                        <div class="min-w-0 flex-1 space-y-1.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="text-xs font-bold text-[#0B2820]">
                                                    {{ isSmp ? 'Seleksi Akademik' : isTkKb ? 'Observasi Calon Murid' : 'Observasi Dasar' }}
                                                </span>
                                                <span class="text-[10px] font-semibold uppercase tracking-wide text-stone-500">
                                                    Tatap Muka
                                                </span>
                                            </div>

                                            <p class="text-sm font-bold text-stone-900 leading-snug">
                                                {{
                                                    effectiveObservationDate
                                                        ? formatDate(effectiveObservationDate)
                                                        : isFutureInden
                                                          ? `Menunggu Periode TA ${applicantAcademicYear}`
                                                          : 'Menunggu Penetapan Panitia'
                                                }}
                                            </p>

                                            <div class="flex flex-col gap-1 pt-0.5 text-xs text-stone-600">
                                                <div class="flex items-center gap-1.5">
                                                    <ClockIcon class="w-3.5 h-3.5 text-stone-400 shrink-0" aria-hidden="true" />
                                                    <span>{{ applicant.observation_time || (isSmp ? '08:00 – 10:00 WIB' : 'Jam menyusul via WhatsApp') }}</span>
                                                </div>
                                                <div class="flex items-center gap-1.5">
                                                    <MapPinIcon class="w-3.5 h-3.5 text-stone-400 shrink-0" aria-hidden="true" />
                                                    <span>{{ applicant.observation_location || `Gedung ${unitDisplayName}` }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Agenda 2: Psikotes / Wawancara (Only for SD/SMP or TK/KB if separate date set) -->
                                    <div
                                        v-if="showSecondAgenda"
                                        class="flex items-start gap-4 p-4 rounded-xl bg-[#FAF9F6] border border-[#EAE7DF]"
                                    >
                                        <div class="min-w-0 flex-1 space-y-1.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="text-xs font-bold text-amber-900">
                                                    {{ isSmp ? 'Wawancara & Mengaji' : 'Psikotes Calon Murid' }}
                                                </span>
                                                <span class="text-[10px] font-semibold uppercase tracking-wide text-stone-500">
                                                    Tatap Muka
                                                </span>
                                            </div>

                                            <p class="text-sm font-bold text-stone-900 leading-snug">
                                                {{
                                                    effectivePsychotestDate
                                                        ? formatDate(effectivePsychotestDate)
                                                        : isFutureInden
                                                          ? `Menunggu Periode TA ${applicantAcademicYear}`
                                                          : 'Menunggu Penetapan Panitia'
                                                }}
                                            </p>

                                            <div class="flex flex-col gap-1 pt-0.5 text-xs text-stone-600">
                                                <div class="flex items-center gap-1.5">
                                                    <ClockIcon class="w-3.5 h-3.5 text-stone-400 shrink-0" aria-hidden="true" />
                                                    <span>{{ applicant.psychotest_time || (isSmp ? '10:00 – 12:00 WIB' : 'Jam menyusul via WhatsApp') }}</span>
                                                </div>
                                                <div class="flex items-center gap-1.5">
                                                    <MapPinIcon class="w-3.5 h-3.5 text-stone-400 shrink-0" aria-hidden="true" />
                                                    <span>{{ applicant.psychotest_location || `Gedung ${unitDisplayName}` }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Panitia Schedule Notes (Only if present) -->
                                <p
                                    v-if="applicant.schedule_notes"
                                    class="mt-3.5 px-3.5 py-2.5 rounded-xl bg-amber-50 border border-amber-200/80 text-xs text-amber-950 leading-relaxed"
                                >
                                    <strong>Catatan:</strong> {{ applicant.schedule_notes }}
                                </p>

                                <!-- Announcement date compact footer line -->
                                <div
                                    v-if="!isAnnouncementReleased && !isFutureInden"
                                    class="mt-3.5 pt-3 border-t border-[#EFECE4] flex items-center justify-between gap-2 text-xs text-stone-500"
                                >
                                    <span>Pengumuman hasil seleksi</span>
                                    <strong class="text-stone-800 font-semibold">
                                        {{ setting?.announcement_date ? formatDate(setting.announcement_date) : 'Sesuai jadwal panitia' }}
                                    </strong>
                                </div>
                            </div>
                        </section>

                        <!-- Official WhatsApp Group Compact Action Strip (Clean, Zero Neon Gradient) -->
                        <section
                            v-if="setting?.whatsapp_group_link && !isInactive"
                            class="bg-white border border-[#E5E2DA] rounded-2xl p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3.5"
                        >
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-200/70 text-[#0F766E] flex items-center justify-center shrink-0">
                                    <PhoneIcon class="w-5 h-5" aria-hidden="true" />
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-sm font-bold text-stone-900">Grup WhatsApp Resmi Wali Murid</h3>
                                    <p class="text-xs text-stone-500 mt-0.5">
                                        Info jadwal &amp; koordinasi resmi TA {{ applicantAcademicYear }}.
                                    </p>
                                </div>
                            </div>
                            <a
                                :href="setting.whatsapp_group_link"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="min-h-[44px] w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 rounded-xl bg-[#0B2820] hover:bg-[#134034] active:scale-[0.98] text-white text-xs font-bold transition shrink-0"
                            >
                                <span>Gabung Grup WA</span>
                            </a>
                        </section>

                        <!-- Mobile Compact Progress Disclosure (< lg only) -->
                        <details
                            v-if="!isInactive"
                            class="lg:hidden bg-white border border-[#E5E2DA] rounded-2xl group"
                        >
                            <summary class="list-none cursor-pointer px-4 py-3.5 min-h-[52px] flex items-center justify-between gap-3 select-none">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between text-xs mb-1.5">
                                        <span class="font-bold text-stone-900">Tahapan Pendaftaran</span>
                                        <span class="font-mono text-stone-600 font-semibold">
                                            {{ completedStepsCount }}/{{ timelineSteps.length }}
                                        </span>
                                    </div>
                                    <div class="w-full h-1.5 bg-stone-100 rounded-full overflow-hidden">
                                        <div
                                            class="h-full bg-[#0F766E] rounded-full"
                                            :style="{ width: `${progressPercent}%` }"
                                        />
                                    </div>
                                </div>
                                <ChevronDownIcon
                                    class="w-4 h-4 text-stone-400 transition-transform group-open:rotate-180 shrink-0"
                                    aria-hidden="true"
                                />
                            </summary>
                            <ol class="px-4 pb-4 pt-2 border-t border-[#EFECE4] space-y-3">
                                <li
                                    v-for="(step, idx) in timelineSteps"
                                    :key="step.key"
                                    class="flex items-start gap-3 text-xs"
                                >
                                    <span
                                        class="w-5 h-5 rounded-full flex items-center justify-center text-[10px] font-mono font-bold shrink-0 mt-0.5"
                                        :class="
                                            step.status === 'done'
                                                ? 'bg-[#0F766E] text-white'
                                                : step.status === 'active'
                                                  ? 'bg-amber-100 text-amber-900 border border-amber-400'
                                                  : 'bg-stone-100 text-stone-400'
                                        "
                                    >
                                        <CheckCircleIcon v-if="step.status === 'done'" class="w-3.5 h-3.5" aria-hidden="true" />
                                        <span v-else>{{ idx + 1 }}</span>
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <div class="font-semibold text-stone-900">{{ step.title }}</div>
                                        <div class="text-[11px] text-stone-500">{{ step.detail }}</div>
                                    </div>
                                </li>
                            </ol>
                        </details>

                        <!-- Mobile Quick Shortcut to Missing Docs (One-tap nudge if < 4) -->
                        <button
                            v-if="!isInactive && supportingDocsCompletedCount < 4"
                            type="button"
                            @click="mobileTab = 'docs'"
                            class="lg:hidden w-full text-left bg-white border border-[#E5E2DA] rounded-2xl px-4 py-3.5 min-h-[56px] flex items-center justify-between gap-3 active:scale-[0.99] transition"
                        >
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 flex items-center justify-center shrink-0">
                                    <DocumentTextIcon class="w-4 h-4" aria-hidden="true" />
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-stone-900">Lengkapi Berkas Persyaratan</div>
                                    <div class="text-[11px] text-stone-500">
                                        {{ supportingDocsCompletedCount }} dari 4 dokumen sudah diunggah
                                    </div>
                                </div>
                            </div>
                            <span class="text-xs font-bold text-[#0F766E] shrink-0">Buka →</span>
                        </button>

                        <!-- Virtual Account & Daftar Ulang (Shown ONLY when accepted & announcement released) -->
                        <section
                            v-if="isAcceptedVisible"
                            aria-labelledby="rereg-heading"
                            class="bg-white border border-[#0B2820]/30 rounded-2xl overflow-hidden"
                        >
                            <div class="px-5 py-4 bg-[#0B2820] text-white flex items-center justify-between gap-3">
                                <div>
                                    <h3 id="rereg-heading" class="text-sm font-bold">
                                        Daftar Ulang · {{ isSmp ? 'Virtual Account' : 'VA Bank Jatim' }}
                                    </h3>
                                    <p class="text-xs text-emerald-100/80 mt-0.5">
                                        Ananda dinyatakan diterima. Selesaikan administrasi di bawah ini.
                                    </p>
                                </div>
                                <CheckBadgeIcon class="w-6 h-6 text-amber-300 shrink-0" aria-hidden="true" />
                            </div>

                            <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-5">
                                <!-- VA Summary -->
                                <div class="p-4 rounded-xl bg-[#FAF9F6] border border-[#EAE7DF] space-y-3">
                                    <div>
                                        <span class="block text-[10px] font-bold uppercase tracking-wider text-stone-500">
                                            Nomor Virtual Account
                                        </span>
                                        <div class="mt-1 font-mono text-lg sm:text-xl font-bold text-[#0B2820] break-all">
                                            {{ applicant.virtual_account_number || (isFreeAdmission ? 'Bebas Biaya (Tanggungan Full)' : 'Sedang diterbitkan keuangan') }}
                                        </div>
                                    </div>

                                    <dl class="space-y-1.5 pt-3 border-t border-[#E5E2DA] text-xs">
                                        <div class="flex justify-between gap-2">
                                            <dt class="text-stone-500">{{ isFullPaymentOnly ? 'Biaya Daftar Ulang (100%)' : 'Total Biaya Masuk' }}</dt>
                                            <dd class="font-mono font-bold text-stone-900">
                                                {{ formatRupiah(applicant.total_admission_fee) }}
                                            </dd>
                                        </div>
                                        <div v-if="!isFullPaymentOnly && !isFreeAdmission" class="flex justify-between gap-2">
                                            <dt class="text-stone-500">Termin 1 (Min. {{ dpPercentage }}%)</dt>
                                            <dd class="font-mono font-bold text-amber-800">{{ formatRupiah(applicant.min_down_payment) }}</dd>
                                        </div>
                                        <div class="flex justify-between gap-2">
                                            <dt class="text-stone-500">Sudah Masuk</dt>
                                            <dd class="font-mono font-bold text-[#0F766E]">
                                                {{ isFreeAdmission ? 'Lunas (Rp 0)' : formatRupiah(applicant.paid_admission_amount) }}
                                            </dd>
                                        </div>
                                        <div v-if="!isFullPaymentOnly && !isFreeAdmission && applicant.down_payment_deadline" class="flex justify-between gap-2 text-rose-700">
                                            <dt>Batas Termin 1</dt>
                                            <dd class="font-semibold">{{ formatIndonesianDate(applicant.down_payment_deadline) || applicant.down_payment_deadline }}</dd>
                                        </div>
                                        <div v-if="!isFreeAdmission && applicant.full_payment_deadline" class="flex justify-between gap-2 text-rose-700">
                                            <dt>Batas Pelunasan 100%</dt>
                                            <dd class="font-semibold">{{ formatIndonesianDate(applicant.full_payment_deadline) || applicant.full_payment_deadline }}</dd>
                                        </div>
                                    </dl>
                                </div>

                                <!-- Upload Re-registration Proof -->
                                <div class="space-y-3">
                                    <div v-if="isFreeAdmission" class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-950 font-medium">
                                        Biaya daftar ulang ananda ditanggung penuh (Rp 0) dan tercatat <strong>Lunas 100%</strong>.
                                    </div>

                                    <!-- Mode 100% -->
                                    <div
                                        v-else-if="isFullPaymentOnly"
                                        class="p-4 rounded-xl border border-[#E5E2DA] bg-[#FAF9F6] space-y-2.5"
                                    >
                                        <div class="flex items-center justify-between gap-2 text-xs">
                                            <strong class="font-bold text-stone-900">Bukti Transfer (100%)</strong>
                                            <span class="text-[11px] font-semibold text-[#0F766E]">
                                                {{
                                                    applicant.settlement_payment_verified_at || applicant.admission_payment_verified_at || ['fully_paid', 'enrolled'].includes(applicant.status)
                                                        ? 'Lunas'
                                                        : applicant.settlement_payment_proof || applicant.re_registration_payment_proof
                                                          ? 'Menunggu cek'
                                                          : 'Belum ada'
                                                }}
                                            </span>
                                        </div>
                                        <a
                                            v-if="applicant.settlement_payment_proof_url || applicant.re_registration_payment_proof_url"
                                            :href="applicant.settlement_payment_proof_url || applicant.re_registration_payment_proof_url"
                                            target="_blank"
                                            class="block text-xs font-semibold text-[#0F766E] underline"
                                        >
                                            Lihat bukti terunggah
                                        </a>
                                        <label
                                            v-if="!['fully_paid', 'enrolled'].includes(applicant.status) && !applicant.settlement_payment_verified_at"
                                            class="cursor-pointer min-h-[44px] w-full inline-flex items-center justify-center gap-2 px-4 rounded-xl bg-[#0B2820] hover:bg-[#134034] text-white text-xs font-bold transition"
                                        >
                                            <DocumentTextIcon class="w-4 h-4" aria-hidden="true" />
                                            <span>{{ applicant.settlement_payment_proof || applicant.re_registration_payment_proof ? 'Ganti Bukti (100%)' : 'Unggah Bukti (100%)' }}</span>
                                            <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" @change="(e) => handleUploadProof(e, 'pelunasan')" />
                                        </label>
                                    </div>

                                    <!-- Mode Termin -->
                                    <template v-else>
                                        <div class="p-4 rounded-xl border border-[#E5E2DA] bg-[#FAF9F6] space-y-2.5">
                                            <div class="flex items-center justify-between gap-2 text-xs">
                                                <strong class="font-bold text-stone-900">Termin 1 (DP {{ dpPercentage }}%)</strong>
                                                <span class="text-[11px] font-semibold" :class="applicant.admission_payment_verified_at ? 'text-[#0F766E]' : 'text-amber-800'">
                                                    {{ applicant.admission_payment_verified_at ? 'Terverifikasi' : applicant.re_registration_payment_proof ? 'Menunggu cek' : 'Belum ada' }}
                                                </span>
                                            </div>
                                            <a
                                                v-if="applicant.re_registration_payment_proof_url"
                                                :href="applicant.re_registration_payment_proof_url"
                                                target="_blank"
                                                class="block text-xs font-semibold text-[#0F766E] underline"
                                            >
                                                Lihat bukti Termin 1
                                            </a>
                                            <label
                                                v-if="!applicant.admission_payment_verified_at"
                                                class="cursor-pointer min-h-[44px] w-full inline-flex items-center justify-center gap-2 px-4 rounded-xl bg-[#0B2820] hover:bg-[#134034] text-white text-xs font-bold transition"
                                            >
                                                <DocumentTextIcon class="w-4 h-4" aria-hidden="true" />
                                                <span>{{ applicant.re_registration_payment_proof ? 'Ganti Bukti Termin 1' : 'Unggah Bukti Termin 1' }}</span>
                                                <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" @change="(e) => handleUploadProof(e, 'termin_1')" />
                                            </label>
                                        </div>

                                        <div
                                            v-if="applicant.status === 'partial_paid' || applicant.settlement_payment_proof"
                                            class="p-4 rounded-xl border border-[#E5E2DA] bg-[#FAF9F6] space-y-2.5"
                                        >
                                            <div class="flex items-center justify-between gap-2 text-xs">
                                                <strong class="font-bold text-stone-900">Termin 2 (Pelunasan 100%)</strong>
                                                <span class="text-[11px] font-semibold" :class="applicant.settlement_payment_verified_at || applicant.status === 'fully_paid' ? 'text-[#0F766E]' : 'text-amber-800'">
                                                    {{ applicant.settlement_payment_verified_at || applicant.status === 'fully_paid' ? 'Lunas' : applicant.settlement_payment_proof ? 'Menunggu cek' : 'Siap diunggah' }}
                                                </span>
                                            </div>
                                            <a
                                                v-if="applicant.settlement_payment_proof_url"
                                                :href="applicant.settlement_payment_proof_url"
                                                target="_blank"
                                                class="block text-xs font-semibold text-[#0F766E] underline"
                                            >
                                                Lihat bukti pelunasan
                                            </a>
                                            <label
                                                v-if="applicant.status === 'partial_paid' || !applicant.settlement_payment_verified_at"
                                                class="cursor-pointer min-h-[44px] w-full inline-flex items-center justify-center gap-2 px-4 rounded-xl bg-[#0F766E] hover:bg-teal-800 text-white text-xs font-bold transition"
                                            >
                                                <DocumentTextIcon class="w-4 h-4" aria-hidden="true" />
                                                <span>{{ applicant.settlement_payment_proof ? 'Ganti Bukti Pelunasan' : 'Unggah Bukti Pelunasan' }}</span>
                                                <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" @change="(e) => handleUploadProof(e, 'termin_2')" />
                                            </label>
                                        </div>
                                    </template>

                                    <p v-if="hasPendingProofUpload" class="text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2.5">
                                        Bukti transfer telah diterima. Kwitansi resmi (PDF) aktif setelah diverifikasi keuangan.
                                    </p>

                                    <a
                                        v-if="isReceiptAvailable"
                                        :href="route('spmb.applicant.print-receipt', applicant.id)"
                                        target="_blank"
                                        class="min-h-[44px] w-full inline-flex items-center justify-center gap-2 px-4 rounded-xl bg-[#0F766E] hover:bg-teal-800 text-white text-xs font-bold transition"
                                    >
                                        <ArrowDownTrayIcon class="w-4 h-4" aria-hidden="true" />
                                        <span>Unduh Kwitansi Resmi (PDF)</span>
                                    </a>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- TAB 2 (MOBILE: BERKAS) + ALWAYS SHOWN ON DESKTOP -->
                    <div
                        v-if="!isInactive"
                        :class="mobileTab !== 'docs' ? 'hidden lg:block' : 'block'"
                        class="space-y-4 sm:space-y-5"
                    >
                        <!-- Supporting Documents Clean List (All 4 fit on 1 mobile screen!) -->
                        <section aria-labelledby="docs-heading" class="bg-white border border-[#E5E2DA] rounded-2xl overflow-hidden">
                            <div class="px-5 py-4 border-b border-[#EFECE4] flex items-center justify-between gap-3">
                                <div>
                                    <h3 id="docs-heading" class="text-sm font-bold text-stone-900">
                                        Berkas Persyaratan
                                    </h3>
                                    <p class="text-xs text-stone-500 mt-0.5">
                                        Unggah bertahap kapan saja (maks. 10 MB).
                                    </p>
                                </div>
                                <span
                                    class="font-mono text-xs font-bold px-2.5 py-1 rounded-md border shrink-0"
                                    :class="
                                        supportingDocsCompletedCount === 4
                                            ? 'bg-emerald-50 text-[#0F766E] border-emerald-200'
                                            : 'bg-amber-50 text-amber-900 border-amber-200'
                                    "
                                >
                                    {{ supportingDocsCompletedCount }}/4
                                </span>
                            </div>

                            <ul class="divide-y divide-[#EFECE4]">
                                <li
                                    v-for="doc in supportingDocs"
                                    :key="doc.key"
                                    class="px-5 py-3.5 flex items-center justify-between gap-3"
                                >
                                    <div class="flex items-center gap-3 min-w-0">
                                        <span
                                            class="w-7 h-7 rounded-full flex items-center justify-center shrink-0"
                                            :class="
                                                doc.url
                                                    ? 'bg-emerald-50 text-[#0F766E]'
                                                    : 'bg-stone-100 text-stone-400'
                                            "
                                        >
                                            <CheckCircleIcon v-if="doc.url" class="w-4 h-4" aria-hidden="true" />
                                            <PhotoIcon v-else-if="doc.key === 'photo'" class="w-4 h-4" aria-hidden="true" />
                                            <DocumentTextIcon v-else class="w-4 h-4" aria-hidden="true" />
                                        </span>
                                        <div class="min-w-0">
                                            <div class="text-sm font-semibold text-stone-900 leading-tight">
                                                {{ doc.label }}
                                            </div>
                                            <div class="text-xs mt-0.5 flex items-center gap-2">
                                                <a
                                                    v-if="doc.url"
                                                    :href="doc.url"
                                                    target="_blank"
                                                    class="font-semibold text-[#0F766E] hover:underline"
                                                >
                                                    Lihat berkas
                                                </a>
                                                <span v-else class="text-stone-400">{{ doc.hint }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <label
                                        v-if="applicant.status !== 'enrolled'"
                                        class="cursor-pointer min-h-[44px] sm:min-h-[38px] px-3.5 rounded-xl inline-flex items-center justify-center text-xs font-bold transition shrink-0 active:scale-[0.98]"
                                        :class="
                                            doc.url
                                                ? 'bg-stone-100 hover:bg-stone-200 text-stone-800'
                                                : 'bg-[#0B2820] hover:bg-[#134034] text-white'
                                        "
                                    >
                                        <span>
                                            {{ uploadingDocType === doc.key ? 'Mengunggah...' : doc.url ? 'Ganti' : 'Unggah' }}
                                        </span>
                                        <input
                                            type="file"
                                            :accept="doc.accept"
                                            class="hidden"
                                            :disabled="uploadingDocType !== null"
                                            @change="(e) => handleSupportingDocUpload(e, doc.key)"
                                        />
                                    </label>
                                </li>
                            </ul>
                        </section>

                        <!-- Official Downloads Compact List (Replaces 4 giant dead cards!) -->
                        <section aria-labelledby="downloads-heading" class="bg-white border border-[#E5E2DA] rounded-2xl overflow-hidden">
                            <div class="px-5 py-4 border-b border-[#EFECE4]">
                                <h3 id="downloads-heading" class="text-sm font-bold text-stone-900">
                                    Dokumen Resmi Sekolah
                                </h3>
                            </div>

                            <ul class="divide-y divide-[#EFECE4]">
                                <!-- 1. Kartu Peserta -->
                                <li class="px-5 py-3.5 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-sm font-semibold text-stone-900">Kartu Tanda Peserta</div>
                                        <div class="text-xs text-stone-500">Bawa saat jadwal tatap muka di sekolah</div>
                                    </div>
                                    <a
                                        :href="route('spmb.applicant.print-card', applicant.id)"
                                        target="_blank"
                                        class="min-h-[44px] sm:min-h-[38px] px-3.5 rounded-xl bg-[#0B2820] hover:bg-[#134034] active:scale-[0.98] text-white text-xs font-bold inline-flex items-center gap-1.5 shrink-0 transition"
                                    >
                                        <ArrowDownTrayIcon class="w-4 h-4" aria-hidden="true" />
                                        <span>PDF</span>
                                    </a>
                                </li>

                                <!-- 2. Surat Keterangan Diterima -->
                                <li class="px-5 py-3.5 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-sm font-semibold text-stone-900">Surat Keterangan Diterima</div>
                                        <div class="text-xs text-stone-500">Surat resmi kelulusan berkop sekolah</div>
                                    </div>
                                    <a
                                        v-if="isAcceptedVisible"
                                        :href="route('spmb.applicant.print-skl', applicant.id)"
                                        target="_blank"
                                        class="min-h-[44px] sm:min-h-[38px] px-3.5 rounded-xl bg-[#0B2820] hover:bg-[#134034] text-white text-xs font-bold inline-flex items-center gap-1.5 shrink-0 transition"
                                    >
                                        <ArrowDownTrayIcon class="w-4 h-4" aria-hidden="true" />
                                        <span>PDF</span>
                                    </a>
                                    <span v-else class="text-xs font-medium text-stone-400 shrink-0">
                                        Saat pengumuman
                                    </span>
                                </li>

                                <!-- 3. Hasil Observasi -->
                                <li class="px-5 py-3.5 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-sm font-semibold text-stone-900">
                                            {{ isTkKb ? 'Hasil Observasi' : isSmp ? 'Hasil Seleksi & Observasi' : 'Hasil Observasi & Psikotes' }}
                                        </div>
                                        <div class="text-xs text-stone-500">
                                            {{ isAnnouncementReleased && applicant.evaluation_notes ? applicant.evaluation_notes : 'Rangkuman evaluasi tim penguji' }}
                                        </div>
                                    </div>
                                    <a
                                        v-if="isAnnouncementReleased && applicant.evaluation_document_url"
                                        :href="applicant.evaluation_document_url"
                                        target="_blank"
                                        class="min-h-[44px] sm:min-h-[38px] px-3.5 rounded-xl bg-[#0B2820] hover:bg-[#134034] text-white text-xs font-bold inline-flex items-center gap-1.5 shrink-0 transition"
                                    >
                                        <ArrowDownTrayIcon class="w-4 h-4" aria-hidden="true" />
                                        <span>PDF</span>
                                    </a>
                                    <span v-else class="text-xs font-medium text-stone-400 shrink-0">
                                        Belum rilis
                                    </span>
                                </li>

                                <!-- 4. Kwitansi Daftar Ulang -->
                                <li class="px-5 py-3.5 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-sm font-semibold text-stone-900">Kwitansi Daftar Ulang</div>
                                        <div class="text-xs text-stone-500">Bukti pembayaran sah terverifikasi</div>
                                    </div>
                                    <a
                                        v-if="isReceiptAvailable"
                                        :href="route('spmb.applicant.print-receipt', applicant.id)"
                                        target="_blank"
                                        class="min-h-[44px] sm:min-h-[38px] px-3.5 rounded-xl bg-[#0F766E] hover:bg-teal-800 text-white text-xs font-bold inline-flex items-center gap-1.5 shrink-0 transition"
                                    >
                                        <ArrowDownTrayIcon class="w-4 h-4" aria-hidden="true" />
                                        <span>PDF</span>
                                    </a>
                                    <span v-else class="text-xs font-medium text-stone-400 shrink-0">
                                        {{ hasPendingProofUpload ? 'Menunggu cek' : 'Setelah verifikasi' }}
                                    </span>
                                </li>
                            </ul>
                        </section>
                    </div>

                    <!-- TAB 3 (MOBILE: PROFIL & BIAYA) + SHOWN CLEANLY ON DESKTOP -->
                    <div
                        :class="mobileTab !== 'profile' ? 'hidden lg:block' : 'block'"
                        class="space-y-4 sm:space-y-5"
                    >
                        <!-- SD Kraksaan Fee Guide (Collapsible disclosure to eliminate text wall!) -->
                        <section
                            v-if="sdKraksaanFeeGuide"
                            class="bg-white border border-[#E5E2DA] rounded-2xl overflow-hidden"
                        >
                            <div class="p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-[#EFECE4]">
                                <div>
                                    <h3 class="text-sm font-bold text-stone-900">
                                        Estimasi Biaya Pendidikan · TP {{ sdKraksaanFeeGuide.academic_year }}
                                    </h3>
                                    <p class="text-xs text-stone-500 mt-0.5">
                                        Estimasi sisa disiapkan ({{ sdKraksaanFeeGuide.applicant_gender_label }}):
                                        <strong class="font-mono text-[#0B2820]">{{ formatRupiah(sdKraksaanFeeGuide.totals.remaining_estimate) }}*</strong>
                                    </p>
                                </div>
                                <a
                                    :href="route('spmb.applicant.print-fee-guide', applicant.id)"
                                    target="_blank"
                                    class="min-h-[44px] sm:min-h-[38px] px-4 rounded-xl bg-[#0B2820] hover:bg-[#134034] text-white text-xs font-bold inline-flex items-center justify-center gap-1.5 shrink-0 transition"
                                >
                                    <ArrowDownTrayIcon class="w-4 h-4" aria-hidden="true" />
                                    <span>Unduh PDF</span>
                                </a>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-[#EFECE4] text-xs">
                                <div class="p-4">
                                    <span class="text-[10px] uppercase tracking-wider text-stone-500 font-semibold block">Total Awal Masuk</span>
                                    <strong class="font-mono text-base font-bold text-stone-900 block mt-0.5">{{ formatRupiah(sdKraksaanFeeGuide.totals.applicant_total) }}*</strong>
                                </div>
                                <div class="p-4">
                                    <span class="text-[10px] uppercase tracking-wider text-stone-500 font-semibold block">Formulir Terbayar</span>
                                    <strong class="font-mono text-base font-bold text-[#0F766E] block mt-0.5">{{ formatRupiah(sdKraksaanFeeGuide.totals.already_paid_registration) }}</strong>
                                </div>
                                <div class="p-4">
                                    <span class="text-[10px] uppercase tracking-wider text-stone-500 font-semibold block">Sisa Estimasi</span>
                                    <strong class="font-mono text-base font-bold text-amber-900 block mt-0.5">{{ formatRupiah(sdKraksaanFeeGuide.totals.remaining_estimate) }}*</strong>
                                </div>
                            </div>

                            <details class="border-t border-[#EFECE4] group">
                                <summary class="list-none cursor-pointer px-5 py-3.5 min-h-[48px] flex items-center justify-between text-xs font-bold text-[#0B2820] select-none hover:bg-[#FAF9F6]">
                                    <span>Lihat tabel rincian biaya lengkap, SPP &amp; ketentuan</span>
                                    <ChevronDownIcon class="w-4 h-4 text-stone-400 transition-transform group-open:rotate-180" aria-hidden="true" />
                                </summary>
                                <div class="p-5 pt-2 space-y-5 border-t border-[#EFECE4]">
                                    <div
                                        role="region"
                                        aria-label="Tabel rincian biaya awal masuk"
                                        tabindex="0"
                                        class="overflow-x-auto rounded-xl border border-[#E5E2DA]"
                                    >
                                        <table class="min-w-full text-xs divide-y divide-[#E5E2DA]">
                                            <thead class="bg-[#0B2820] text-white text-[11px] uppercase">
                                                <tr>
                                                    <th class="px-3 py-2.5 text-left">Komponen</th>
                                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Putra</th>
                                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Putri</th>
                                                    <th class="px-3 py-2.5 text-left">Tahapan</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-[#EFECE4] bg-white">
                                                <tr v-for="item in sdKraksaanFeeGuide.initial_items" :key="item.key">
                                                    <td class="px-3 py-2.5">
                                                        <strong class="font-semibold text-stone-900 block">{{ item.label }}</strong>
                                                        <span v-if="item.sublabel" class="text-[11px] text-stone-500">{{ item.sublabel }}</span>
                                                    </td>
                                                    <template v-if="item.is_tbd">
                                                        <td colspan="2" class="px-3 py-2.5 text-center italic text-stone-500">Sesuai penerbit</td>
                                                    </template>
                                                    <template v-else>
                                                        <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap" :class="sdKraksaanFeeGuide.applicant_gender === 'L' ? 'bg-emerald-50/60 font-bold text-[#0B2820]' : 'text-stone-700'">
                                                            {{ formatRupiah(item.putra) }}
                                                        </td>
                                                        <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap" :class="sdKraksaanFeeGuide.applicant_gender === 'P' ? 'bg-emerald-50/60 font-bold text-[#0B2820]' : 'text-stone-700'">
                                                            {{ formatRupiah(item.putri) }}
                                                        </td>
                                                    </template>
                                                    <td class="px-3 py-2.5 text-[11px] text-stone-600">{{ item.stage }}</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                        <div class="p-3.5 rounded-xl bg-[#FAF9F6] border border-[#EAE7DF]">
                                            <div class="font-bold text-stone-900">{{ sdKraksaanFeeGuide.monthly_spp.title }}</div>
                                            <div class="font-mono font-bold text-[#0B2820] text-sm mt-1">
                                                {{ formatRupiah(sdKraksaanFeeGuide.monthly_spp.amount) }} / bulan
                                            </div>
                                            <p class="text-stone-600 mt-1">{{ sdKraksaanFeeGuide.monthly_spp.description }}</p>
                                        </div>
                                        <div class="p-3.5 rounded-xl bg-[#FAF9F6] border border-[#EAE7DF]">
                                            <div class="font-bold text-stone-900">{{ sdKraksaanFeeGuide.monthly_savings.title }}</div>
                                            <div class="font-mono font-bold text-[#0B2820] text-sm mt-1">
                                                {{ formatRupiah(sdKraksaanFeeGuide.monthly_savings.total) }} / bulan
                                            </div>
                                            <p class="text-stone-600 mt-1">{{ sdKraksaanFeeGuide.monthly_savings.note }}</p>
                                        </div>
                                    </div>

                                    <ol class="list-decimal pl-4 space-y-1 text-xs text-stone-600 leading-relaxed">
                                        <li v-for="(term, idx) in sdKraksaanFeeGuide.terms" :key="idx">{{ term }}</li>
                                    </ol>
                                </div>
                            </details>
                        </section>

                        <!-- Biodata & Account Controls Card -->
                        <section aria-labelledby="profile-heading" class="bg-white border border-[#E5E2DA] rounded-2xl overflow-hidden">
                            <div class="px-5 py-4 border-b border-[#EFECE4] flex items-center justify-between gap-3">
                                <h3 id="profile-heading" class="text-sm font-bold text-stone-900">
                                    Biodata &amp; Data Pendaftaran
                                </h3>
                                <button
                                    v-if="applicant.status !== 'enrolled' && !isInactive"
                                    type="button"
                                    @click="openEditModal"
                                    class="min-h-[40px] px-3.5 rounded-lg bg-[#FAF9F6] hover:bg-stone-100 border border-[#DDD9CE] text-xs font-bold text-[#0B2820] inline-flex items-center gap-1.5 whitespace-nowrap shrink-0 transition"
                                >
                                    <PencilSquareIcon class="w-4 h-4 shrink-0" aria-hidden="true" />
                                    <span>Edit Biodata</span>
                                </button>
                            </div>

                            <dl class="divide-y divide-[#EFECE4] text-xs sm:text-sm">
                                <div class="px-5 py-3 flex justify-between gap-4">
                                    <dt class="text-stone-500 shrink-0">Nama Ananda</dt>
                                    <dd class="font-semibold text-stone-900 text-right">{{ applicant.full_name }}</dd>
                                </div>
                                <div class="px-5 py-3 flex justify-between gap-4">
                                    <dt class="text-stone-500 shrink-0">Jalur &amp; Asal</dt>
                                    <dd class="font-medium text-stone-800 text-right">
                                        {{ categoryDisplayLabel }}<span v-if="applicant.previous_school"> · {{ applicant.previous_school }}</span>
                                    </dd>
                                </div>
                                <div class="px-5 py-3 flex justify-between gap-4">
                                    <dt class="text-stone-500 shrink-0">Orang Tua</dt>
                                    <dd class="font-medium text-stone-800 text-right">{{ applicant.father_name || applicant.mother_name || '—' }}</dd>
                                </div>
                                <div class="px-5 py-3 flex justify-between gap-4">
                                    <dt class="text-stone-500 shrink-0">No. WhatsApp</dt>
                                    <dd class="font-mono font-medium text-stone-800 text-right">{{ applicant.parent_phone || '—' }}</dd>
                                </div>
                            </dl>

                            <!-- Bukti Bayar Formulir Awal (Editable before admin verifies) -->
                            <div
                                v-if="applicant.status !== 'enrolled' && !isInactive && !applicant.registration_payment_verified_at"
                                class="px-5 py-4 bg-[#FAF9F6] border-t border-[#EFECE4] flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                            >
                                <div class="text-xs">
                                    <div class="font-bold text-stone-900">Bukti Bayar Formulir Awal</div>
                                    <a
                                        v-if="applicant.registration_payment_proof_url"
                                        :href="applicant.registration_payment_proof_url"
                                        target="_blank"
                                        class="text-[#0F766E] font-semibold hover:underline"
                                    >
                                        Lihat bukti saat ini
                                    </a>
                                    <span v-else class="text-stone-500">Menunggu verifikasi panitia</span>
                                </div>
                                <label class="cursor-pointer min-h-[44px] sm:min-h-[38px] px-4 rounded-xl bg-white hover:bg-stone-50 border border-[#D8D4C9] text-stone-800 text-xs font-bold inline-flex items-center justify-center gap-1.5 transition shrink-0">
                                    <DocumentTextIcon class="w-4 h-4 text-amber-800" aria-hidden="true" />
                                    <span>{{ regProofForm.processing ? 'Mengunggah...' : 'Ganti Bukti Bayar' }}</span>
                                    <input type="file" accept=".jpg,.jpeg,.png,.pdf" class="hidden" @change="handleReplaceRegistrationProof" />
                                </label>
                            </div>

                            <!-- Direct Panitia Help CTA inside Mobile Profile Tab -->
                            <div class="lg:hidden px-5 py-4 border-t border-[#EFECE4]">
                                <a
                                    :href="panitiaWaLink"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="min-h-[44px] w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[#0B2820] hover:bg-[#134034] text-white text-xs font-bold transition"
                                >
                                    <PhoneIcon class="w-4 h-4" aria-hidden="true" />
                                    <span>Hubungi Panitia SPMB (WhatsApp)</span>
                                </a>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
        </main>

        <!-- Clean Minimal Footer (Desktop only — mobile has safe-area bottom nav) -->
        <footer class="hidden lg:block border-t border-[#E5E2DA] py-5 text-center text-xs text-stone-500">
            <div class="max-w-6xl mx-auto px-6 flex items-center justify-between">
                <span>&copy; {{ new Date().getFullYear() }} Yayasan Pendidikan Namira — {{ unitDisplayName }}</span>
                <span class="font-mono">WA Panitia: {{ setting?.contact_whatsapp || '082332922521' }}</span>
            </div>
        </footer>

        <!-- Mobile Native-Feel Bottom Navigation Bar (< lg) with safe-area insets -->
        <nav
            aria-label="Navigasi Portal"
            class="lg:hidden fixed bottom-0 inset-x-0 z-30 bg-white/95 backdrop-blur-sm border-t border-[#E5E2DA]"
            style="padding-bottom: max(0.5rem, env(safe-area-inset-bottom, 0px));"
        >
            <div class="grid grid-cols-3 max-w-md mx-auto px-2 pt-1.5">
                <button
                    type="button"
                    @click="mobileTab = 'home'"
                    class="min-h-[48px] flex flex-col items-center justify-center gap-0.5 rounded-xl transition"
                    :class="mobileTab === 'home' ? 'text-[#0B2820] font-bold' : 'text-stone-400 font-medium'"
                >
                    <HomeIcon class="w-5 h-5" aria-hidden="true" />
                    <span class="text-[11px]">Beranda</span>
                </button>

                <button
                    type="button"
                    :disabled="isInactive"
                    @click="mobileTab = 'docs'"
                    class="relative min-h-[48px] flex flex-col items-center justify-center gap-0.5 rounded-xl transition disabled:opacity-40"
                    :class="mobileTab === 'docs' ? 'text-[#0B2820] font-bold' : 'text-stone-400 font-medium'"
                >
                    <div class="relative">
                        <DocumentTextIcon class="w-5 h-5" aria-hidden="true" />
                        <span
                            v-if="!isInactive && supportingDocsCompletedCount < 4"
                            class="absolute -top-1 -right-2.5 px-1 min-w-[16px] h-4 rounded-full bg-amber-600 text-white text-[9px] font-mono font-bold inline-flex items-center justify-center"
                        >
                            {{ supportingDocsCompletedCount }}/4
                        </span>
                    </div>
                    <span class="text-[11px]">Berkas</span>
                </button>

                <button
                    type="button"
                    @click="mobileTab = 'profile'"
                    class="min-h-[48px] flex flex-col items-center justify-center gap-0.5 rounded-xl transition"
                    :class="mobileTab === 'profile' ? 'text-[#0B2820] font-bold' : 'text-stone-400 font-medium'"
                >
                    <UserIcon class="w-5 h-5" aria-hidden="true" />
                    <span class="text-[11px]">Profil</span>
                </button>
            </div>
        </nav>

        <!-- Native Accessible Modal Dialog (Bottom Sheet on Mobile, Centered Card on Desktop) -->
        <dialog
            ref="editDialogRef"
            aria-labelledby="edit-dialog-title"
            closedby="any"
            @pointerdown="handleDialogPointerDown"
            @pointerup="handleDialogPointerUp"
            class="portal-dialog m-0 mt-auto sm:m-auto w-full max-w-full sm:max-w-2xl max-h-[90dvh] rounded-t-2xl sm:rounded-2xl bg-white text-stone-900 border-t sm:border border-[#E5E2DA] shadow-2xl p-0 overflow-hidden"
        >
            <div class="flex flex-col max-h-[90dvh]">
                <!-- Sticky Dialog Header -->
                <div class="px-5 py-4 border-b border-[#EFECE4] flex items-center justify-between gap-3 shrink-0 bg-white">
                    <div>
                        <h1 id="edit-dialog-title" class="text-base font-bold text-stone-900">
                            Edit Biodata &amp; Pas Foto
                        </h1>
                        <p class="text-xs text-stone-500 mt-0.5">
                            Perbarui data calon murid, orang tua, atau pas foto 3×4.
                        </p>
                    </div>
                    <button
                        type="button"
                        aria-label="Tutup dialog"
                        @click="closeEditModal"
                        class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl text-stone-500 hover:bg-stone-100 transition"
                    >
                        <XMarkIcon class="w-5 h-5" aria-hidden="true" />
                    </button>
                </div>

                <!-- Scrollable Form Body (16px inputs on mobile prevent iOS Safari zoom!) -->
                <form @submit.prevent="submitEditProfile" class="flex flex-col min-h-0 flex-1">
                    <div class="p-5 overflow-y-auto space-y-6 flex-1">
                        <div
                            v-if="editValidationNote"
                            role="alert"
                            class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 font-medium"
                        >
                            {{ editValidationNote }}
                        </div>

                        <!-- A. Identitas Calon Siswa -->
                        <fieldset class="space-y-3.5">
                            <legend class="text-xs font-bold uppercase tracking-wider text-[#0B2820]">
                                A. Identitas Calon Siswa
                            </legend>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div class="sm:col-span-2 flex flex-col gap-1.5">
                                    <label for="f_full_name" class="text-xs font-semibold text-stone-700">Nama Lengkap Sesuai Akta *</label>
                                    <input id="f_full_name" v-model="editForm.full_name" type="text" autocomplete="name" required autofocus class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                    <p v-if="editForm.errors.full_name" class="text-rose-700 text-xs">{{ editForm.errors.full_name }}</p>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_nickname" class="text-xs font-semibold text-stone-700">Nama Panggilan</label>
                                    <input id="f_nickname" v-model="editForm.nickname" type="text" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_gender" class="text-xs font-semibold text-stone-700">Jenis Kelamin *</label>
                                    <select id="f_gender" v-model="editForm.gender" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm bg-white focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none">
                                        <option value="L">Laki-laki</option>
                                        <option value="P">Perempuan</option>
                                    </select>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_birth_place" class="text-xs font-semibold text-stone-700">Tempat Lahir *</label>
                                    <input id="f_birth_place" v-model="editForm.birth_place" type="text" required class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_birth_date" class="text-xs font-semibold text-stone-700">Tanggal Lahir *</label>
                                    <input id="f_birth_date" v-model="editForm.birth_date" type="date" autocomplete="bday" required class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_nik" class="text-xs font-semibold text-stone-700">NIK Anak</label>
                                    <input id="f_nik" v-model="editForm.nik" type="text" inputmode="numeric" maxlength="20" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm font-mono focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                </div>
                                <div v-if="!isTkKb" class="flex flex-col gap-1.5">
                                    <label for="f_nisn" class="text-xs font-semibold text-stone-700">NISN (Opsional)</label>
                                    <input id="f_nisn" v-model="editForm.nisn" type="text" inputmode="numeric" maxlength="20" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm font-mono focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_category" class="text-xs font-semibold text-stone-700">Kategori Pendaftar *</label>
                                    <select id="f_category" v-model="editForm.category" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm bg-white focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none">
                                        <option :value="isSmp ? 'internal_sd' : isTkKb ? 'internal_kb' : 'internal_tk'">
                                            {{ isSmp ? 'Alumni SD Namira (Internal)' : isTkKb ? 'Internal KB / Daycare Namira' : 'Alumni TK Namira (Internal)' }}
                                        </option>
                                        <option value="eksternal_umum">Pendaftar Umum (Eksternal)</option>
                                    </select>
                                    <p v-if="editForm.errors.category" class="text-rose-700 text-xs">{{ editForm.errors.category }}</p>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_prev_school" class="text-xs font-semibold text-stone-700">
                                        Asal Sekolah ({{ isSmp ? 'SD/MI' : isTkKb ? 'PAUD/KB' : 'TK/RA' }})
                                    </label>
                                    <input id="f_prev_school" v-model="editForm.previous_school" type="text" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_child_order" class="text-xs font-semibold text-stone-700">Anak Ke-</label>
                                    <input id="f_child_order" v-model="editForm.child_order" type="number" min="1" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_siblings" class="text-xs font-semibold text-stone-700">Jumlah Saudara</label>
                                    <input id="f_siblings" v-model="editForm.total_siblings" type="number" min="1" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                </div>
                                <div class="sm:col-span-2 flex flex-col gap-1.5">
                                    <label for="f_photo" class="text-xs font-semibold text-stone-700">Pas Foto 3×4 (Opsional / Ganti)</label>
                                    <input id="f_photo" type="file" accept=".jpg,.jpeg,.png" @change="handlePhotoSelect" class="w-full text-xs text-stone-600 file:mr-3 file:min-h-[40px] file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#EFECE4] file:text-[#0B2820]" />
                                </div>
                            </div>
                        </fieldset>

                        <!-- B. Data Orang Tua & Domisili -->
                        <fieldset class="space-y-3.5 pt-4 border-t border-[#EFECE4]">
                            <legend class="text-xs font-bold uppercase tracking-wider text-[#0B2820]">
                                B. Data Orang Tua &amp; Alamat
                            </legend>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_father_name" class="text-xs font-semibold text-stone-700">Nama Ayah</label>
                                    <input id="f_father_name" v-model="editForm.father_name" type="text" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                    <p v-if="editForm.errors.father_name" class="text-rose-700 text-xs">{{ editForm.errors.father_name }}</p>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_father_job" class="text-xs font-semibold text-stone-700">Pekerjaan Ayah</label>
                                    <input id="f_father_job" v-model="editForm.father_job" type="text" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_mother_name" class="text-xs font-semibold text-stone-700">Nama Ibu</label>
                                    <input id="f_mother_name" v-model="editForm.mother_name" type="text" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                    <p v-if="editForm.errors.mother_name" class="text-rose-700 text-xs">{{ editForm.errors.mother_name }}</p>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="f_mother_job" class="text-xs font-semibold text-stone-700">Pekerjaan Ibu</label>
                                    <input id="f_mother_job" v-model="editForm.mother_job" type="text" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                </div>
                                <div class="sm:col-span-2 flex flex-col gap-1.5">
                                    <label for="f_phone" class="text-xs font-semibold text-stone-700">Nomor WhatsApp Aktif (Login) *</label>
                                    <input id="f_phone" v-model="editForm.parent_phone" type="tel" autocomplete="tel" required class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm font-mono focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                    <p v-if="editForm.errors.parent_phone" class="text-rose-700 text-xs">{{ editForm.errors.parent_phone }}</p>
                                </div>
                                <div class="sm:col-span-2 flex flex-col gap-1.5">
                                    <label for="f_address" class="text-xs font-semibold text-stone-700">Alamat Domisili *</label>
                                    <textarea id="f_address" v-model="editForm.address" rows="2" autocomplete="street-address" required class="w-full rounded-xl border border-[#D8D4C9] px-3.5 py-2.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none"></textarea>
                                </div>
                                <div class="sm:col-span-2 flex flex-col gap-1.5">
                                    <label for="f_notes" class="text-xs font-semibold text-stone-700">Catatan Khusus / Kesehatan (Opsional)</label>
                                    <input id="f_notes" v-model="editForm.special_notes" type="text" class="w-full min-h-[44px] rounded-xl border border-[#D8D4C9] px-3.5 text-base sm:text-sm focus:border-[#0B2820] focus:ring-2 focus:ring-[#0B2820]/15 outline-none" />
                                </div>
                            </div>
                        </fieldset>
                    </div>

                    <!-- Sticky Safe-Area Footer -->
                    <div
                        class="px-5 py-3.5 border-t border-[#EFECE4] bg-white flex items-center justify-end gap-2.5 shrink-0"
                        style="padding-bottom: max(0.875rem, env(safe-area-inset-bottom, 0px));"
                    >
                        <button
                            type="button"
                            @click="closeEditModal"
                            class="min-h-[44px] px-4 rounded-xl text-xs font-semibold text-stone-600 hover:bg-stone-100 transition"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="editForm.processing"
                            class="min-h-[44px] px-5 rounded-xl bg-[#0B2820] hover:bg-[#134034] active:scale-[0.98] text-white text-xs font-bold transition disabled:opacity-50"
                        >
                            {{ editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                        </button>
                    </div>
                </form>
            </div>
        </dialog>
    </div>
</template>

<style>
/* Native modal scroll containment & safe-area scroll padding (Modern Web Guidance) */
html {
    scroll-padding-bottom: calc(4.5rem + env(safe-area-inset-bottom, 0px));
}

.portal-dialog:modal {
    overscroll-behavior: contain;
}

.portal-dialog::backdrop {
    background: rgba(11, 40, 32, 0.55);
    backdrop-filter: blur(2px);
    overflow: hidden;
    overscroll-behavior: contain;
}
</style>
