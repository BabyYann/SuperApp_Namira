<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

defineOptions({ layout: AuthenticatedLayout });
import { Head, useForm, router, Link } from '@inertiajs/vue3';
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { useMediaQuery } from '@vueuse/core';

const isDesktop = useMediaQuery('(min-width: 768px)');
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import Pagination from '@/Components/Pagination.vue';
import { 
    MagnifyingGlassIcon, FunnelIcon, ArrowPathIcon, ArrowUpTrayIcon, ArrowDownTrayIcon,
    PlusIcon, UserIcon, EnvelopeIcon, EyeIcon, PencilSquareIcon, 
    TrashIcon, CameraIcon, ExclamationTriangleIcon,
    DocumentTextIcon, ArrowPathRoundedSquareIcon,
    ArrowLeftIcon, AcademicCapIcon, PhoneIcon,
    SparklesIcon, BuildingOffice2Icon, XMarkIcon,
    AdjustmentsHorizontalIcon, ChevronRightIcon, UserGroupIcon,
    ArrowsRightLeftIcon, CalendarDaysIcon
} from '@heroicons/vue/24/outline';
import { compressImageFile } from '@/Utils/imageCompressor';

const props = defineProps({
    students: Object, // Paginator
    classrooms: Array,
    academicYears: Array,
    activeYear: Object,
    filters: Object,
    canManage: {
        type: Boolean,
        default: false,
    },
    canViewFinance: {
        type: Boolean,
        default: false,
    },
    canEditVa: {
        type: Boolean,
        default: false,
    },
    isTeacher: {
        type: Boolean,
        default: false,
    },
    isHomeroom: {
        type: Boolean,
        default: false,
    },
    homeroomClass: Object,
    activeScope: {
        type: String,
        default: 'all',
    },
    activeUnit: Object,
    totalUnitStudents: Number,
});

// State
const searchQuery = ref(props.filters?.search || '');
const genderFilter = ref(props.filters?.gender || '');
const classFilter = ref(props.filters?.classroom_id ? String(props.filters.classroom_id) : '');
const yearFilter = ref(props.filters?.academic_year_id ? String(props.filters.academic_year_id) : '');
const sortFilter = ref(props.filters?.sort || 'name_asc');
const activeScope = ref(props.activeScope || (props.isHomeroom ? 'homeroom' : 'all'));
const showFilter = ref(Boolean(
    props.filters?.gender ||
    props.filters?.academic_year_id ||
    (props.filters?.sort && props.filters.sort !== 'name_asc') ||
    (props.activeScope !== 'homeroom' && props.filters?.classroom_id)
));
const showExportMenu = ref(false);
const exportMenuRef = ref(null);
let isSyncingFromProps = false;

// Bulk Selection State
const selectedStudentIds = ref([]);
const bulkTargetClassroomId = ref('');
const bulkTargetYearId = ref('');
const bulkMoveForm = useForm({
    student_ids: [],
    classroom_id: null,
});
const bulkYearForm = useForm({
    student_ids: [],
    academic_year_id: '',
});

const toggleFilter = () => {
    showFilter.value = !showFilter.value;
};

const showModal = ref(false);
const showImportModal = ref(false);
const showVaImportModal = ref(false);
const showExcelImportModal = ref(false);
const isEditing = ref(false);
const showDeleteConfirm = ref(false);
const itemToDelete = ref(null);
const photoPreview = ref(null);
const isLoading = ref(false);

const form = useForm({
    id: null,
    full_name: '',
    email: '',
    nis: '',
    nisn: '',
    va_number: '',
    gender: 'L',
    classroom_id: '',
    pob: '',
    dob: '',
    address: '',
    parent_name: '',
    parent_phone: '',
    guardian_name: '',
    guardian_phone: '',
    photo: null,
});

const importForm = useForm({
    file: null,
});

const vaImportForm = useForm({
    file: null,
});

const excelImportForm = useForm({
    file: null,
    classroom_id: '',
});

const deleteForm = useForm({});

// Format WA link
const formatWhatsappLink = (phone, studentName) => {
    if (!phone) return '#';
    let clean = String(phone).replace(/[^0-9]/g, '');
    if (clean.startsWith('0')) {
        clean = '62' + clean.slice(1);
    } else if (!clean.startsWith('62')) {
        clean = '62' + clean;
    }
    const text = encodeURIComponent(`Assalamu'alaikum Warahmatullahi Wabarakatuh, Yth. Orang Tua/Wali dari ananda ${studentName}.`);
    return `https://wa.me/${clean}?text=${text}`;
};

// Debounce Utility
const debounce = (func, wait) => {
    let timeout;
    return (...args) => {
        clearTimeout(timeout);
        timeout = setTimeout(() => func.apply(this, args), wait);
    };
};

// Search & Filter Action
const performSearch = debounce(() => {
    isLoading.value = true;
    router.get(route('yayasan.students.index'), 
        { 
            search: searchQuery.value, 
            gender: genderFilter.value,
            classroom_id: activeScope.value === 'homeroom' && props.homeroomClass ? props.homeroomClass.id : classFilter.value,
            academic_year_id: yearFilter.value,
            scope: activeScope.value,
            sort: sortFilter.value,
        }, 
        { 
            preserveState: true, 
            replace: true, 
            onFinish: () => isLoading.value = false 
        }
    );
}, 300);

const buildExportUrl = (format = 'xlsx') => {
    const params = new URLSearchParams();
    params.set('format', format);
    if (searchQuery.value) params.set('search', searchQuery.value);
    if (genderFilter.value) params.set('gender', genderFilter.value);
    const effectiveClassroomId = activeScope.value === 'homeroom' && props.homeroomClass
        ? props.homeroomClass.id
        : classFilter.value;
    if (effectiveClassroomId) params.set('classroom_id', String(effectiveClassroomId));
    if (yearFilter.value) params.set('academic_year_id', String(yearFilter.value));
    if (activeScope.value) params.set('scope', activeScope.value);
    if (sortFilter.value) params.set('sort', sortFilter.value);
    if (props.activeUnit?.id) params.set('unit_id', String(props.activeUnit.id));
    return `${route('yayasan.students.export')}?${params.toString()}`;
};

watch([searchQuery, genderFilter, classFilter, yearFilter, sortFilter], () => {
    if (isSyncingFromProps) return;
    // If Walas explicitly picks another class on desktop, switch scope to 'all' so the filter takes effect
    if (
        props.isHomeroom &&
        props.homeroomClass &&
        activeScope.value === 'homeroom' &&
        classFilter.value &&
        String(classFilter.value) !== String(props.homeroomClass.id)
    ) {
        activeScope.value = 'all';
    }
    performSearch();
});

watch(
    () => [props.filters, props.activeScope],
    ([newFilters, newScope]) => {
        isSyncingFromProps = true;
        searchQuery.value = newFilters?.search || '';
        genderFilter.value = newFilters?.gender || '';
        classFilter.value = newFilters?.classroom_id ? String(newFilters.classroom_id) : '';
        yearFilter.value = newFilters?.academic_year_id ? String(newFilters.academic_year_id) : '';
        sortFilter.value = newFilters?.sort || 'name_asc';
        activeScope.value = newScope || (props.isHomeroom ? 'homeroom' : 'all');
        setTimeout(() => {
            isSyncingFromProps = false;
        }, 0);
    },
    { deep: true }
);

watch(
    () => props.students?.data,
    () => {
        selectedStudentIds.value = [];
    }
);

// Row Selection Helpers
const pageStudentIds = computed(() => (props.students?.data || []).map((s) => s.id));

const allPageSelected = computed(() => {
    if (pageStudentIds.value.length === 0) return false;
    return pageStudentIds.value.every((id) => selectedStudentIds.value.includes(id));
});

const toggleSelectAll = () => {
    if (allPageSelected.value) {
        selectedStudentIds.value = [];
    } else {
        selectedStudentIds.value = [...pageStudentIds.value];
    }
};

const toggleSelectStudent = (studentId) => {
    const idx = selectedStudentIds.value.indexOf(studentId);
    if (idx === -1) {
        selectedStudentIds.value = [...selectedStudentIds.value, studentId];
    } else {
        selectedStudentIds.value = selectedStudentIds.value.filter((id) => id !== studentId);
    }
};

const clearSelection = () => {
    selectedStudentIds.value = [];
    bulkTargetClassroomId.value = '';
    bulkTargetYearId.value = '';
};

const submitBulkMoveClassroom = () => {
    if (selectedStudentIds.value.length === 0 || !bulkTargetClassroomId.value || bulkMoveForm.processing) return;
    bulkMoveForm.student_ids = [...selectedStudentIds.value];
    bulkMoveForm.classroom_id = bulkTargetClassroomId.value === '__none__' ? null : Number(bulkTargetClassroomId.value);
    bulkMoveForm.post(route('yayasan.students.bulk-move-classroom'), {
        preserveScroll: true,
        onSuccess: () => {
            clearSelection();
        },
    });
};

const submitBulkUpdateYear = () => {
    if (selectedStudentIds.value.length === 0 || !bulkTargetYearId.value || bulkYearForm.processing) return;
    bulkYearForm.student_ids = [...selectedStudentIds.value];
    bulkYearForm.academic_year_id = Number(bulkTargetYearId.value);
    bulkYearForm.post(route('yayasan.students.bulk-update-year'), {
        preserveScroll: true,
        onSuccess: () => {
            clearSelection();
        },
    });
};

const switchScope = (scope) => {
    if (activeScope.value === scope) return;
    isSyncingFromProps = true;
    activeScope.value = scope;
    if (scope === 'homeroom' && props.homeroomClass) {
        classFilter.value = String(props.homeroomClass.id);
    } else {
        classFilter.value = '';
    }
    isSyncingFromProps = false;
    performSearch();
};

const setGenderFilter = (gender) => {
    if (genderFilter.value === gender) {
        genderFilter.value = '';
    } else {
        genderFilter.value = gender;
    }
};

const setClassFilter = (classId) => {
    const idStr = String(classId);
    if (String(classFilter.value) === idStr) {
        classFilter.value = '';
    } else {
        classFilter.value = idStr;
    }
};

const showMobileFilterSheet = ref(false);

const goToDetail = (student) => {
    router.visit(route('yayasan.students.show', student.id));
};

const openWhatsApp = (student) => {
    const phone = student.parent_phone || student.guardian_phone;
    if (phone) {
        window.open(formatWhatsappLink(phone, student.full_name), '_blank', 'noopener,noreferrer');
    }
};

const clearSearch = () => {
    searchQuery.value = '';
};

const resetFilter = () => {
    isSyncingFromProps = true;
    genderFilter.value = '';
    classFilter.value = '';
    yearFilter.value = '';
    sortFilter.value = 'name_asc';
    searchQuery.value = '';
    if (props.isHomeroom) {
        activeScope.value = 'homeroom';
    } else {
        activeScope.value = 'all';
    }
    isSyncingFromProps = false;
    performSearch();
};

const activeFilterCount = computed(() => {
    let count = 0;
    if (genderFilter.value) count++;
    if (yearFilter.value) count++;
    if (activeScope.value === 'all' && classFilter.value) count++;
    return count;
});

const hasActiveFilters = computed(() => {
    return Boolean(searchQuery.value || activeFilterCount.value > 0 || (sortFilter.value && sortFilter.value !== 'name_asc'));
});

const revokePhotoPreview = () => {
    if (photoPreview.value && photoPreview.value.startsWith('blob:')) {
        URL.revokeObjectURL(photoPreview.value);
    }
};

// Modal Methods
const openCreateModal = () => {
    isEditing.value = false;
    revokePhotoPreview();
    form.reset();
    form.clearErrors();
    form.gender = 'L';
    photoPreview.value = null;
    showModal.value = true;
};

const openEditModal = (student) => {
    isEditing.value = true;
    revokePhotoPreview();
    form.clearErrors();
    form.id = student.id;
    form.full_name = student.full_name || '';
    form.email = student.user?.email || '';
    form.nis = student.nis || '';
    form.nisn = student.nisn || '';
    form.va_number = student.va_number || '';
    form.gender = student.gender || 'L';
    form.classroom_id = student.classroom_id || '';
    form.pob = student.pob || '';
    form.dob = student.dob || '';
    form.address = student.address || '';
    form.parent_name = student.parent_name || '';
    form.parent_phone = student.parent_phone || '';
    form.guardian_name = student.guardian_name || '';
    form.guardian_phone = student.guardian_phone || '';
    form.photo = null;
    photoPreview.value = student.photo ? `/storage/${student.photo}` : null;
    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
    revokePhotoPreview();
    form.reset();
    form.clearErrors();
    photoPreview.value = null;
};

const handleKeydown = (e) => {
    if (e.key !== 'Escape') return;
    if (showExportMenu.value) showExportMenu.value = false;
    else if (showModal.value) closeModal();
    else if (showImportModal.value) showImportModal.value = false;
    else if (showVaImportModal.value) showVaImportModal.value = false;
    else if (showExcelImportModal.value) showExcelImportModal.value = false;
    else if (showDeleteConfirm.value) showDeleteConfirm.value = false;
    else if (showMobileFilterSheet.value) showMobileFilterSheet.value = false;
};

const handleOutsideClick = (e) => {
    if (showExportMenu.value && exportMenuRef.value && !exportMenuRef.value.contains(e.target)) {
        showExportMenu.value = false;
    }
};

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
    window.addEventListener('click', handleOutsideClick);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
    window.removeEventListener('click', handleOutsideClick);
    revokePhotoPreview();
});

const isCompressing = ref(false);

const handlePhotoUpload = async (e) => {
    const file = e.target.files?.[0];
    if (!file) return;

    isCompressing.value = true;
    try {
        const compressedFile = await compressImageFile(file, 1000, 0.8);
        revokePhotoPreview();
        form.photo = compressedFile;
        photoPreview.value = URL.createObjectURL(compressedFile);
    } catch (err) {
        console.error('Photo compression error:', err);
        revokePhotoPreview();
        form.photo = file;
        photoPreview.value = URL.createObjectURL(file);
    } finally {
        isCompressing.value = false;
    }
};

const submit = () => {
    if (isEditing.value) {
        form.transform((data) => ({
            ...data,
            _method: 'put',
        })).post(route('yayasan.students.update', form.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    } else {
        form.post(route('yayasan.students.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    }
};

const confirmDelete = (student) => {
    itemToDelete.value = student;
    showDeleteConfirm.value = true;
};

const deleteItem = () => {
    if (!itemToDelete.value || deleteForm.processing) return;
    deleteForm.delete(route('yayasan.students.destroy', itemToDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteConfirm.value = false;
            itemToDelete.value = null;
        },
    });
};

// Import Methods
const openImportModal = () => {
    importForm.reset();
    importForm.clearErrors();
    showImportModal.value = true;
};

const handleImportFile = (e) => {
    importForm.file = e.target.files?.[0] || null;
    importForm.clearErrors('file');
};

const submitImport = () => {
    if (!importForm.file || importForm.processing) return;
    importForm.post(route('yayasan.students.import'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            showImportModal.value = false;
            importForm.reset();
        },
    });
};

// VA Import Methods
const openVaImportModal = () => {
    vaImportForm.reset();
    vaImportForm.clearErrors();
    showVaImportModal.value = true;
};

const handleVaImportFile = (e) => {
    vaImportForm.file = e.target.files?.[0] || null;
    vaImportForm.clearErrors('file');
};

const submitVaImport = () => {
    if (!vaImportForm.file || vaImportForm.processing) return;
    vaImportForm.post(route('yayasan.students.import-va'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            showVaImportModal.value = false;
            vaImportForm.reset();
        },
    });
};

// Excel Import Methods
const openExcelImportModal = () => {
    excelImportForm.reset();
    excelImportForm.clearErrors();
    showExcelImportModal.value = true;
};

const handleExcelImportFile = (e) => {
    excelImportForm.file = e.target.files?.[0] || null;
    excelImportForm.clearErrors('file');
};

const submitExcelImport = () => {
    if (!excelImportForm.file || excelImportForm.processing) return;
    excelImportForm.transform((data) => ({
        file: data.file,
        classroom_id: data.classroom_id || null,
    })).post(route('yayasan.students.import-excel'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            showExcelImportModal.value = false;
            excelImportForm.reset();
        },
    });
};
</script>

<template>
    <Head title="Manajemen Siswa" />

    <div>
        <div class="py-3 md:py-6 max-w-7xl mx-auto space-y-4 md:space-y-6">
            <header class="hidden md:flex items-end justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2.5">
                        <h2 class="font-bold text-2xl text-slate-900 leading-tight tracking-tight">
                            Database Siswa
                        </h2>
                        <span v-if="activeUnit" class="px-2.5 py-0.5 rounded-lg bg-teal-50 text-teal-800 text-xs font-bold border border-teal-200/70">
                            {{ activeUnit.name }}
                        </span>
                    </div>
                    <p class="text-sm text-slate-500 mt-1">
                        Total Unit: <span class="font-bold text-namira-teal">{{ totalUnitStudents ?? students.total }} Siswa</span>
                        <span v-if="hasActiveFilters || students.total !== totalUnitStudents" class="text-slate-500">
                            · Menampilkan <strong class="text-slate-800">{{ students.total }}</strong> hasil filter
                        </span>
                    </p>
                </div>
            </header>

            <!-- 📱 NATIVE MOBILE VIEW (block md:hidden) -->
            <div v-if="!isDesktop" class="-mx-4 -mt-3 space-y-3.5 pb-8">
                <!-- 1. Top Bar & Header Navigation -->
                <div class="bg-white px-4 pt-3 pb-3 border-b border-slate-100 flex items-center justify-between shadow-2xs">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <Link 
                            :href="route('yayasan.dashboard')" 
                            class="w-10 h-10 rounded-2xl bg-slate-100 hover:bg-slate-200 text-slate-700 flex items-center justify-center transition-all active:scale-95 shrink-0"
                            title="Kembali ke Dashboard"
                        >
                            <ArrowLeftIcon class="w-5 h-5 stroke-[2.2]" />
                        </Link>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <h1 class="text-base font-black text-slate-900 leading-tight">Data Siswa</h1>
                                <span v-if="activeUnit" class="px-2 py-0.5 rounded-md bg-teal-50 text-teal-800 text-[10px] font-black border border-teal-200/60 uppercase">
                                    {{ activeUnit.code || activeUnit.name }}
                                </span>
                            </div>
                            <p class="text-[11px] font-semibold text-slate-400 mt-0.5">
                                Menampilkan <strong class="text-emerald-600 font-extrabold">{{ students.total || 0 }}</strong> Siswa
                            </p>
                        </div>
                    </div>

                    <!-- Add Button: STRICTLY GUARDED by canManage! -->
                    <button 
                        v-if="canManage"
                        type="button"
                        @click="openCreateModal"
                        class="px-3 py-1.5 bg-gradient-to-r from-teal-600 to-emerald-600 hover:from-teal-500 hover:to-emerald-500 text-white font-extrabold text-xs rounded-xl shadow-xs flex items-center gap-1 active:scale-95 transition-all shrink-0"
                    >
                        <PlusIcon class="w-4 h-4 stroke-[2.5]" />
                        <span>Tambah</span>
                    </button>
                </div>

                <!-- 2. Walas Scope Switcher: Prioritas Kelas Bimbingan vs Semua Siswa Unit -->
                <div v-if="isHomeroom && homeroomClass" class="px-4">
                    <div class="bg-slate-100/90 p-1 rounded-2xl flex items-center gap-1 border border-slate-200/70 shadow-2xs">
                        <!-- Tab 1: Kelas Saya (Homeroom) -->
                        <button
                            @click="switchScope('homeroom')"
                            type="button"
                            class="flex-1 py-2 px-2.5 rounded-xl font-extrabold text-xs transition-all flex items-center justify-center gap-1.5 min-w-0 active:scale-95"
                            :class="activeScope === 'homeroom' 
                                ? 'bg-white text-teal-900 shadow-sm border border-slate-200/50' 
                                : 'text-slate-600 hover:text-slate-900'"
                        >
                            <SparklesIcon class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                            <span class="truncate">Kelas Saya ({{ homeroomClass.name }})</span>
                            <span 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-black shrink-0 leading-none"
                                :class="activeScope === 'homeroom' ? 'bg-teal-50 text-teal-700 border border-teal-200/50' : 'bg-slate-200 text-slate-600'"
                            >
                                {{ homeroomClass.student_count }}
                            </span>
                        </button>

                        <!-- Tab 2: Semua Siswa di Unit -->
                        <button
                            @click="switchScope('all')"
                            type="button"
                            class="flex-1 py-2 px-2.5 rounded-xl font-extrabold text-xs transition-all flex items-center justify-center gap-1.5 min-w-0 active:scale-95"
                            :class="activeScope === 'all' 
                                ? 'bg-white text-teal-900 shadow-sm border border-slate-200/50' 
                                : 'text-slate-600 hover:text-slate-900'"
                        >
                            <BuildingOffice2Icon class="w-3.5 h-3.5 text-teal-700 shrink-0" />
                            <span class="truncate">Semua Siswa</span>
                            <span 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-black shrink-0 leading-none"
                                :class="activeScope === 'all' ? 'bg-teal-50 text-teal-700 border border-teal-200/50' : 'bg-slate-200 text-slate-600'"
                            >
                                {{ totalUnitStudents }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- 3. Search & Horizontal Quick Chip Filter Bar -->
                <div class="px-4 space-y-2.5">
                    <!-- Real-Time Search Bar with Filter Sliders Button -->
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1">
                            <MagnifyingGlassIcon v-if="!isLoading" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                            <ArrowPathIcon v-else class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 animate-spin text-teal-600 pointer-events-none" />
                            
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Cari nama atau NIS siswa..."
                                class="w-full pl-10 pr-9 py-2.5 bg-white border border-slate-200/90 rounded-2xl text-xs font-semibold focus:ring-teal-500 focus:border-teal-500 shadow-2xs placeholder:text-slate-400 placeholder:font-normal"
                            />

                            <button 
                                v-if="searchQuery" 
                                @click="clearSearch"
                                type="button"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-full text-slate-400 hover:text-slate-600 transition"
                                title="Hapus pencarian"
                            >
                                <XMarkIcon class="w-4 h-4 stroke-[2.5]" />
                            </button>
                        </div>

                        <!-- Filter Sliders Button -->
                        <button 
                            @click="showMobileFilterSheet = true"
                            type="button"
                            class="w-10 h-10 rounded-2xl bg-slate-100 hover:bg-slate-200 text-slate-700 flex items-center justify-center transition active:scale-95 shrink-0 relative"
                            :class="{'bg-teal-50 text-teal-800 border border-teal-200': hasActiveFilters}"
                            title="Filter Lanjutan"
                        >
                            <AdjustmentsHorizontalIcon class="w-5 h-5 stroke-[2]" />
                            <span v-if="hasActiveFilters" class="absolute -top-1 -right-1 w-2.5 h-2.5 bg-teal-600 rounded-full border-2 border-white"></span>
                        </button>
                    </div>

                    <!-- Horizontal Scrollable Filter Chips -->
                    <div class="flex items-center gap-2 overflow-x-auto no-scrollbar py-0.5 text-xs">
                        <!-- Gender: Semua -->
                        <button 
                            @click="setGenderFilter('')"
                            type="button"
                            class="px-4 py-2 rounded-full font-black text-xs shrink-0 transition-all flex items-center gap-1.5 shadow-2xs border"
                            :class="!genderFilter 
                                ? 'bg-slate-900 text-white border-slate-900' 
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        >
                            <UserGroupIcon class="w-3.5 h-3.5" />
                            <span>Semua Gender</span>
                        </button>

                        <!-- Gender: Putra -->
                        <button 
                            @click="setGenderFilter('L')"
                            type="button"
                            class="px-4 py-2 rounded-full font-black text-xs shrink-0 transition-all flex items-center gap-1.5 shadow-2xs border"
                            :class="genderFilter === 'L' 
                                ? 'bg-sky-600 text-white border-sky-600' 
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        >
                            <span>👦</span>
                            <span>Laki-laki</span>
                        </button>

                        <!-- Gender: Putri -->
                        <button 
                            @click="setGenderFilter('P')"
                            type="button"
                            class="px-4 py-2 rounded-full font-black text-xs shrink-0 transition-all flex items-center gap-1.5 shadow-2xs border"
                            :class="genderFilter === 'P' 
                                ? 'bg-pink-600 text-white border-pink-600' 
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        >
                            <span>👧</span>
                            <span>Perempuan</span>
                        </button>

                        <!-- Divider if in all scope and classes available -->
                        <div v-if="activeScope === 'all' && classrooms.length > 0" class="h-4 w-px bg-slate-200 shrink-0 mx-0.5"></div>

                        <!-- Classroom Chips (Visible in 'all' scope) -->
                        <template v-if="activeScope === 'all'">
                            <button 
                                v-for="cls in classrooms" 
                                :key="cls.id"
                                @click="setClassFilter(cls.id)"
                                type="button"
                                class="px-3.5 py-1.5 rounded-full font-black text-xs shrink-0 transition-all border shadow-2xs"
                                :class="String(classFilter) === String(cls.id) 
                                    ? 'bg-teal-700 text-white border-teal-700' 
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                            >
                                Kelas {{ cls.name }}
                            </button>
                        </template>

                        <!-- Reset Filter Button (if active) -->
                        <button 
                            v-if="hasActiveFilters"
                            @click="resetFilter"
                            type="button"
                            class="px-2 py-1 text-rose-600 font-black text-xs shrink-0 hover:underline ml-1"
                        >
                            Reset
                        </button>
                    </div>
                </div>

                <!-- 4. Student Mobile Touch Cards List (Matching Screenshot Exact) -->
                <div class="px-4 space-y-3 pt-1">
                    <!-- Empty State -->
                    <div v-if="students.data.length === 0" class="bg-white rounded-3xl p-8 text-center border border-slate-200/80 shadow-xs space-y-3">
                        <div class="w-12 h-12 rounded-2xl bg-teal-50 text-teal-700 flex items-center justify-center mx-auto">
                            <UserIcon class="w-6 h-6 stroke-[2]" />
                        </div>
                        <div>
                            <p class="font-black text-sm text-slate-800">Tidak ada data siswa</p>
                            <p class="text-xs text-slate-400 mt-0.5">
                                {{ searchQuery ? 'Tidak ada siswa yang cocok dengan kata kunci pencarian.' : 'Data siswa belum tersedia pada filter ini.' }}
                            </p>
                        </div>
                        <button 
                            v-if="hasActiveFilters"
                            @click="resetFilter"
                            type="button"
                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-black transition active:scale-95"
                        >
                            <span>Reset Filter</span>
                        </button>
                    </div>

                    <!-- Student Cards -->
                    <div
                        v-for="student in students.data"
                        :key="student.id"
                        @click="goToDetail(student)"
                        class="bg-white rounded-2xl border border-slate-100 p-4 shadow-[0_2px_12px_rgba(0,0,0,0.03)] space-y-3 relative overflow-hidden transition-all hover:shadow-md hover:border-teal-200 active:scale-[0.99] cursor-pointer"
                    >
                        <!-- Top Row: Avatar + Name + Class & NIS + Gender Badge & Chevron -->
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0 flex-1">
                                <!-- Avatar Round with Gender Color (Pink for P, Sky for L) -->
                                <div 
                                    class="w-12 h-12 rounded-full flex-shrink-0 overflow-hidden flex items-center justify-center font-black text-sm shadow-2xs select-none"
                                    :class="student.gender === 'P' ? 'bg-pink-100/90 text-pink-600' : 'bg-sky-100/90 text-sky-700'"
                                >
                                    <img v-if="student.photo" :src="`/storage/${student.photo}`" :alt="student.full_name" class="w-full h-full object-cover">
                                    <span v-else>{{ student.full_name?.substring(0, 2).toUpperCase() }}</span>
                                </div>

                                <!-- Name, Class badge, NIS -->
                                <div class="min-w-0 flex-1">
                                    <h3 class="font-black text-slate-900 text-sm leading-tight truncate uppercase tracking-tight">
                                        {{ student.full_name }}
                                    </h3>
                                    <div class="flex items-center gap-2 mt-1 flex-wrap">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-teal-50 text-teal-800 text-[11px] font-black border border-teal-200/60">
                                            {{ student.classroom?.name || 'Belum Masuk Kelas' }}
                                        </span>
                                        <span class="text-xs text-slate-400 font-medium">
                                            NIS: <strong class="text-slate-600 font-bold">{{ student.nis || '-' }}</strong>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Right Side: Circular Gender Badge + Chevron Right -->
                            <div class="flex items-center gap-2 shrink-0">
                                <span 
                                    class="w-6 h-6 rounded-full flex items-center justify-center text-[10px] font-black border"
                                    :class="student.gender === 'P' ? 'bg-pink-50 text-pink-600 border-pink-200/70' : 'bg-sky-50 text-sky-700 border-sky-200/70'"
                                >
                                    {{ student.gender === 'P' ? 'P' : 'L' }}
                                </span>
                                <ChevronRightIcon class="w-4 h-4 text-slate-400" />
                            </div>
                        </div>

                        <!-- Bottom Row: Wali Kelas (Left) | Wali Murid / Kontak (Right) -->
                        <div class="pt-3 border-t border-slate-100/80 grid grid-cols-2 gap-2 text-xs">
                            <!-- Col 1: Wali Kelas -->
                            <div class="flex items-center gap-2 min-w-0">
                                <AcademicCapIcon class="w-4 h-4 text-teal-600 shrink-0" />
                                <div class="min-w-0 flex-1">
                                    <p class="text-[10px] text-slate-400 font-semibold uppercase tracking-wider leading-none">Wali Kelas</p>
                                    <p class="text-xs font-bold text-slate-800 truncate mt-1" :title="student.classroom?.homeroom_teacher?.full_name || student.classroom?.homeroomTeacher?.full_name || 'Belum Ditentukan'">
                                        {{ student.classroom?.homeroom_teacher?.full_name || student.classroom?.homeroomTeacher?.full_name || student.classroom?.homeroom_teacher?.user?.name || (student.classroom ? 'Belum Ada' : 'Belum Masuk Kelas') }}
                                    </p>
                                </div>
                            </div>

                            <!-- Col 2: Wali Murid / No HP -->
                            <div 
                                class="flex items-center gap-2 min-w-0 border-l border-slate-100 pl-3 transition-colors"
                                :class="student.parent_phone || student.guardian_phone ? 'hover:text-emerald-700' : ''"
                                @click.stop="openWhatsApp(student)"
                                :title="student.parent_phone || student.guardian_phone ? 'Hubungi via WhatsApp' : ''"
                            >
                                <UserGroupIcon class="w-4 h-4 text-slate-400 shrink-0" />
                                <div class="min-w-0 flex-1">
                                    <p class="text-[10px] text-slate-400 font-semibold uppercase tracking-wider leading-none">Wali Murid</p>
                                    <p class="text-xs font-semibold text-slate-700 truncate mt-1">
                                        {{ student.parent_name || student.guardian_name || (student.parent_phone ? student.parent_phone : 'Belum diisi') }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Mobile Admin Quick Actions -->
                        <div v-if="canManage" class="pt-2.5 border-t border-slate-100/80 flex items-center justify-end gap-2" @click.stop>
                            <button
                                type="button"
                                @click="openEditModal(student)"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200/70 active:scale-95 transition"
                            >
                                <PencilSquareIcon class="w-3.5 h-3.5" />
                                <span>Edit</span>
                            </button>
                            <button
                                type="button"
                                @click="confirmDelete(student)"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200/70 active:scale-95 transition"
                            >
                                <TrashIcon class="w-3.5 h-3.5" />
                                <span>Hapus</span>
                            </button>
                        </div>
                    </div>

                    <!-- Pagination Mobile -->
                    <Pagination :links="students.links" class="pt-2" />
                </div>

                <!-- 5. Mobile Filter Bottom Sheet Modal -->
                <div 
                    v-if="showMobileFilterSheet" 
                    class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/60 backdrop-blur-xs transition-opacity"
                    @click.self="showMobileFilterSheet = false"
                >
                    <div class="w-full max-w-lg bg-white rounded-t-3xl sm:rounded-3xl p-5 shadow-2xl space-y-4 max-h-[85vh] overflow-y-auto animate-in slide-in-from-bottom duration-200">
                        <!-- Header Sheet -->
                        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                            <div class="flex items-center gap-2">
                                <AdjustmentsHorizontalIcon class="w-5 h-5 text-teal-700" />
                                <h3 class="font-black text-slate-900 text-sm">Filter Data Siswa</h3>
                            </div>
                            <button 
                                @click="showMobileFilterSheet = false" 
                                type="button" 
                                class="p-1.5 rounded-full hover:bg-slate-100 text-slate-400 hover:text-slate-600 transition"
                            >
                                <XMarkIcon class="w-5 h-5" />
                            </button>
                        </div>

                        <!-- Filter: Cakupan Walas (If Walas) -->
                        <div v-if="isHomeroom && homeroomClass" class="space-y-2">
                            <label class="text-xs font-black text-slate-700 uppercase tracking-wider">Cakupan Data</label>
                            <div class="grid grid-cols-2 gap-2">
                                <button 
                                    @click="switchScope('homeroom')"
                                    type="button"
                                    class="p-2.5 rounded-xl border text-xs font-bold text-left transition"
                                    :class="activeScope === 'homeroom' ? 'bg-teal-50 border-teal-500 text-teal-900 ring-1 ring-teal-500' : 'bg-slate-50 border-slate-200 text-slate-700'"
                                >
                                    <p class="font-black">Kelas Bimbingan</p>
                                    <p class="text-[10px] text-slate-400 mt-0.5">{{ homeroomClass.name }} ({{ homeroomClass.student_count }} Siswa)</p>
                                </button>
                                <button 
                                    @click="switchScope('all')"
                                    type="button"
                                    class="p-2.5 rounded-xl border text-xs font-bold text-left transition"
                                    :class="activeScope === 'all' ? 'bg-teal-50 border-teal-500 text-teal-900 ring-1 ring-teal-500' : 'bg-slate-50 border-slate-200 text-slate-700'"
                                >
                                    <p class="font-black">Semua Siswa</p>
                                    <p class="text-[10px] text-slate-400 mt-0.5">Unit {{ activeUnit?.code || 'Sekolah' }} ({{ totalUnitStudents }} Siswa)</p>
                                </button>
                            </div>
                        </div>

                        <!-- Filter: Kelas (Visible when in 'all' scope) -->
                        <div v-if="activeScope === 'all' && classrooms.length > 0" class="space-y-2">
                            <label class="text-xs font-black text-slate-700 uppercase tracking-wider">Pilih Kelas</label>
                            <div class="flex flex-wrap gap-1.5 max-h-40 overflow-y-auto p-1">
                                <button 
                                    @click="classFilter = ''"
                                    type="button"
                                    class="px-3 py-1.5 rounded-xl text-xs font-black transition border"
                                    :class="!classFilter ? 'bg-teal-700 text-white border-teal-700' : 'bg-slate-50 text-slate-600 border-slate-200'"
                                >
                                    Semua Kelas
                                </button>
                                <button 
                                    v-for="cls in classrooms"
                                    :key="'sheet-'+cls.id"
                                    @click="classFilter = String(cls.id)"
                                    type="button"
                                    class="px-3 py-1.5 rounded-xl text-xs font-black transition border"
                                    :class="String(classFilter) === String(cls.id) ? 'bg-teal-700 text-white border-teal-700' : 'bg-slate-50 text-slate-600 border-slate-200'"
                                >
                                    {{ cls.name }}
                                </button>
                            </div>
                        </div>

                        <!-- Filter: Tahun Ajaran -->
                        <div v-if="academicYears && academicYears.length > 0" class="space-y-2">
                            <label class="text-xs font-black text-slate-700 uppercase tracking-wider">Tahun Ajaran</label>
                            <select 
                                v-model="yearFilter" 
                                class="w-full px-3 py-2 rounded-xl text-xs font-bold bg-slate-50 border border-slate-200 text-slate-800 focus:ring-teal-500 focus:border-teal-500"
                            >
                                <option value="">Semua Tahun Ajaran</option>
                                <option v-for="yr in academicYears" :key="yr.id" :value="String(yr.id)">
                                    {{ yr.name }} {{ yr.is_active ? '(Aktif)' : '' }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter: Urutkan -->
                        <div class="space-y-2">
                            <label class="text-xs font-black text-slate-700 uppercase tracking-wider">Urutkan</label>
                            <select 
                                v-model="sortFilter" 
                                class="w-full px-3 py-2 rounded-xl text-xs font-bold bg-slate-50 border border-slate-200 text-slate-800 focus:ring-teal-500 focus:border-teal-500"
                            >
                                <option value="name_asc">Nama A–Z</option>
                                <option value="name_desc">Nama Z–A</option>
                                <option value="newest">Terbaru Ditambahkan</option>
                                <option value="nis_asc">NIS (Urut Kecil ke Besar)</option>
                            </select>
                        </div>

                        <!-- Export Quick Actions (Mobile) -->
                        <div class="pt-1 flex items-center gap-2">
                            <a
                                :href="buildExportUrl('xlsx')"
                                class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200/80 text-xs font-bold active:scale-95 transition"
                            >
                                <ArrowDownTrayIcon class="w-4 h-4" />
                                <span>Export Excel</span>
                            </a>
                            <a
                                :href="buildExportUrl('csv')"
                                class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-slate-50 text-slate-700 border border-slate-200 text-xs font-bold active:scale-95 transition"
                            >
                                <ArrowDownTrayIcon class="w-4 h-4" />
                                <span>Export CSV</span>
                            </a>
                        </div>

                        <!-- Action Sheet Footer -->
                        <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-3">
                            <button 
                                @click="resetFilter(); showMobileFilterSheet = false;"
                                type="button"
                                class="px-4 py-2 text-rose-600 hover:text-rose-700 text-xs font-black"
                            >
                                Reset Filter
                            </button>
                            <button 
                                @click="showMobileFilterSheet = false"
                                type="button"
                                class="px-5 py-2.5 bg-teal-700 hover:bg-teal-800 text-white rounded-xl text-xs font-black shadow-xs transition active:scale-95"
                            >
                                Terapkan Filter
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <!-- END MOBILE VIEW -->

            <!-- 🖥️ DESKTOP VIEW (hidden md:block) -->
            <div v-else class="space-y-6">
                <!-- Walas Scope Switcher (Desktop) -->
                <div v-if="isHomeroom && homeroomClass" class="bg-white/80 backdrop-blur-xl p-1.5 rounded-2xl border border-white/60 shadow-xs flex items-center gap-2 max-w-md">
                    <button
                        @click="switchScope('homeroom')"
                        type="button"
                        class="flex-1 py-2 px-3 rounded-xl font-extrabold text-xs transition-all flex items-center justify-center gap-2"
                        :class="activeScope === 'homeroom' 
                            ? 'bg-teal-700 text-white shadow-xs' 
                            : 'text-slate-600 hover:text-slate-900 hover:bg-slate-50'"
                    >
                        <SparklesIcon class="w-4 h-4 text-amber-300" />
                        <span>Kelas Saya ({{ homeroomClass.name }})</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-white/20 text-white">
                            {{ homeroomClass.student_count }}
                        </span>
                    </button>
                    <button
                        @click="switchScope('all')"
                        type="button"
                        class="flex-1 py-2 px-3 rounded-xl font-extrabold text-xs transition-all flex items-center justify-center gap-2"
                        :class="activeScope === 'all' 
                            ? 'bg-teal-700 text-white shadow-xs' 
                            : 'text-slate-600 hover:text-slate-900 hover:bg-slate-50'"
                    >
                        <BuildingOffice2Icon class="w-4 h-4 text-teal-300" />
                        <span>Semua Siswa</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-white/20 text-white">
                            {{ totalUnitStudents }}
                        </span>
                    </button>
                </div>

                <!-- Toolbar -->
                <div class="flex flex-col md:flex-row items-center gap-3">
                    <!-- Search Bar -->
                    <div class="relative group flex-1 w-full">
                        <div class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-slate-400 group-focus-within:text-namira-teal transition-colors">
                             <MagnifyingGlassIcon v-if="!isLoading" class="w-5 h-5" />
                             <ArrowPathIcon v-else class="animate-spin h-5 w-5 text-namira-teal" />
                        </div>
                        <input 
                            v-model="searchQuery"
                            type="text" 
                            placeholder="Cari Nama, NIS, NISN, Email, atau Ortu..." 
                            class="pl-10 pr-10 py-2.5 w-full bg-white border border-slate-200 text-slate-800 placeholder:text-slate-400 rounded-2xl text-sm focus:border-namira-teal focus:ring focus:ring-namira-teal/20 transition-all shadow-xs hover:border-slate-300 h-[46px]"
                        >
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="clearSearch"
                            class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-slate-700 transition-colors cursor-pointer"
                            aria-label="Hapus pencarian"
                            title="Hapus pencarian"
                        >
                            <XMarkIcon class="w-4 h-4 stroke-[2.2]" />
                        </button>
                    </div>

                    <!-- Filter Toggle -->
                    <button
                        type="button"
                        @click="toggleFilter"
                        :aria-expanded="showFilter"
                        class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-2xl text-sm font-bold hover:bg-slate-50 hover:border-slate-300 transition-all flex items-center justify-center gap-2 active:scale-95 h-[46px] cursor-pointer relative shrink-0"
                        :class="{'!border-namira-teal !text-namira-teal !bg-teal-50/70': showFilter || activeFilterCount > 0}"
                    >
                        <FunnelIcon class="w-5 h-5" />
                        <span class="hidden md:inline">Filter</span>
                        <span
                            v-if="activeFilterCount > 0"
                            class="inline-flex items-center justify-center min-w-5 h-5 px-1.5 rounded-full text-[11px] font-extrabold bg-namira-teal text-white leading-none"
                        >
                            {{ activeFilterCount }}
                        </span>
                    </button>

                    <!-- Export Dropdown (All Viewing Roles; server masks VA/biodata per role) -->
                    <div ref="exportMenuRef" class="relative shrink-0">
                        <button
                            type="button"
                            @click.stop="showExportMenu = !showExportMenu"
                            :aria-expanded="showExportMenu"
                            class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-2xl text-sm font-bold hover:bg-slate-50 hover:border-slate-300 transition-all flex items-center justify-center gap-2 active:scale-95 h-[46px] cursor-pointer"
                            title="Export Data Siswa Sesuai Filter"
                        >
                            <ArrowDownTrayIcon class="w-5 h-5 text-teal-700" />
                            <span class="hidden lg:inline">Export</span>
                        </button>
                        <div
                            v-if="showExportMenu"
                            class="absolute right-0 mt-2 w-48 bg-white rounded-2xl shadow-xl border border-slate-200/90 py-1.5 z-40"
                        >
                            <a
                                :href="buildExportUrl('xlsx')"
                                @click="showExportMenu = false"
                                class="flex items-center gap-2.5 px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-emerald-50 hover:text-emerald-800 transition-colors"
                            >
                                <ArrowDownTrayIcon class="w-4 h-4 text-emerald-600" />
                                <span>Export Excel (.xlsx)</span>
                            </a>
                            <a
                                :href="buildExportUrl('csv')"
                                @click="showExportMenu = false"
                                class="flex items-center gap-2.5 px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50 hover:text-slate-900 transition-colors"
                            >
                                <DocumentTextIcon class="w-4 h-4 text-slate-500" />
                                <span>Export CSV (.csv)</span>
                            </a>
                        </div>
                    </div>

                    <!-- Import & Management Buttons (Only for canManage / canEditVa) -->
                    <template v-if="canManage || canEditVa">
                        <!-- Import VA Button (Strictly Finance/Admin roles) -->
                        <button v-if="canEditVa" type="button" @click="openVaImportModal" class="px-4 py-2.5 bg-blue-50 text-blue-700 border border-blue-200/80 rounded-2xl text-sm font-bold hover:bg-blue-100 transition-all flex items-center gap-2 active:scale-95 h-[46px] cursor-pointer shrink-0" title="Update VA Massal">
                            <ArrowPathRoundedSquareIcon class="w-5 h-5" />
                            <span class="hidden md:inline">Update VA</span>
                        </button>

                        <template v-if="canManage">
                            <!-- Import CSV Button -->
                            <button type="button" @click="openImportModal" class="px-4 py-2.5 bg-white text-slate-700 border border-slate-200 rounded-2xl text-sm font-bold hover:bg-slate-50 transition-all flex items-center gap-2 active:scale-95 h-[46px] cursor-pointer shrink-0" title="Import CSV">
                                <ArrowUpTrayIcon class="w-5 h-5" />
                                <span class="hidden md:inline">CSV</span>
                            </button>

                            <!-- Import Excel Button -->
                            <button type="button" @click="openExcelImportModal" class="px-4 py-2.5 bg-emerald-50 text-emerald-700 border border-emerald-200/80 rounded-2xl text-sm font-bold hover:bg-emerald-100 transition-all flex items-center gap-2 active:scale-95 h-[46px] cursor-pointer shrink-0" title="Import dari Excel">
                                <ArrowUpTrayIcon class="w-5 h-5" />
                                <span class="hidden md:inline">Excel</span>
                            </button>

                            <!-- Add Button -->
                            <button 
                                type="button"
                                @click="openCreateModal"
                                class="px-5 py-2.5 bg-namira-teal text-white rounded-2xl font-bold shadow-md shadow-namira-teal/25 hover:bg-teal-700 hover:-translate-y-0.5 transition-all duration-200 flex items-center gap-2 whitespace-nowrap active:scale-95 h-[46px] cursor-pointer shrink-0"
                            >
                                <PlusIcon class="w-5 h-5" />
                                <span>Tambah Siswa</span>
                            </button>
                        </template>
                    </template>
                </div>
                
                <div v-if="showFilter" class="px-5 py-4 bg-white rounded-2xl border border-slate-200/90 shadow-xs flex flex-wrap items-center gap-4">
                    <div class="flex items-center gap-2">
                        <label for="desktop-year-filter" class="text-xs font-bold text-slate-600 uppercase tracking-wide">Tahun:</label>
                        <select id="desktop-year-filter" v-model="yearFilter" class="px-3 py-1.5 rounded-xl text-sm border-slate-200 text-slate-800 focus:border-namira-teal focus:ring-namira-teal bg-slate-50/70">
                            <option value="">Semua Tahun</option>
                            <option v-for="year in academicYears" :key="year.id" :value="String(year.id)">
                                {{ year.name }} {{ year.is_active ? '(Aktif)' : '' }}
                            </option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label for="desktop-gender-filter" class="text-xs font-bold text-slate-600 uppercase tracking-wide">Gender:</label>
                        <select id="desktop-gender-filter" v-model="genderFilter" class="px-3 py-1.5 rounded-xl text-sm border-slate-200 text-slate-800 focus:border-namira-teal focus:ring-namira-teal bg-slate-50/70">
                            <option value="">Semua</option>
                            <option value="L">Laki-laki</option>
                            <option value="P">Perempuan</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label for="desktop-class-filter" class="text-xs font-bold text-slate-600 uppercase tracking-wide">Kelas:</label>
                        <select id="desktop-class-filter" v-model="classFilter" class="px-3 py-1.5 rounded-xl text-sm border-slate-200 text-slate-800 focus:border-namira-teal focus:ring-namira-teal bg-slate-50/70">
                            <option value="">Semua Kelas</option>
                            <option v-for="cls in classrooms" :key="cls.id" :value="String(cls.id)">{{ cls.name }}</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label for="desktop-sort-filter" class="text-xs font-bold text-slate-600 uppercase tracking-wide">Urutkan:</label>
                        <select id="desktop-sort-filter" v-model="sortFilter" class="px-3 py-1.5 rounded-xl text-sm border-slate-200 text-slate-800 focus:border-namira-teal focus:ring-namira-teal bg-slate-50/70">
                            <option value="name_asc">Nama A–Z</option>
                            <option value="name_desc">Nama Z–A</option>
                            <option value="newest">Terbaru</option>
                            <option value="nis_asc">NIS</option>
                        </select>
                    </div>
                    <button v-if="hasActiveFilters" type="button" @click="resetFilter" class="ml-auto px-3 py-1.5 rounded-xl text-xs text-rose-600 bg-rose-50 hover:bg-rose-100 font-bold transition-colors cursor-pointer">
                        Reset Filter
                    </button>
                </div>

                <!-- Contextual Bulk Actions Bar (Admin Only) -->
                <div
                    v-if="canManage && selectedStudentIds.length > 0"
                    class="px-5 py-3.5 bg-teal-50/90 border border-teal-200 rounded-2xl shadow-xs flex flex-wrap items-center justify-between gap-3"
                >
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex items-center justify-center px-2.5 py-1 rounded-xl bg-namira-teal text-white text-xs font-extrabold tabular-nums">
                            {{ selectedStudentIds.length }}
                        </span>
                        <span class="text-sm font-bold text-teal-950">siswa dipilih</span>
                        <button
                            type="button"
                            @click="clearSelection"
                            class="text-xs font-bold text-teal-700 hover:text-teal-900 underline cursor-pointer ml-1"
                        >
                            Batal Pilih
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <!-- Bulk Move Classroom -->
                        <div class="flex items-center gap-1.5 bg-white p-1 rounded-xl border border-teal-200/80">
                            <select
                                v-model="bulkTargetClassroomId"
                                aria-label="Pilih kelas tujuan untuk pindah massal"
                                class="text-xs font-semibold text-slate-700 border-0 bg-transparent focus:ring-0 py-1.5 pl-2.5 pr-7"
                            >
                                <option value="">Pindah ke Kelas...</option>
                                <option value="__none__">Keluarkan dari Kelas</option>
                                <option v-for="cls in classrooms" :key="'bulk-cls-'+cls.id" :value="String(cls.id)">
                                    Kelas {{ cls.name }}
                                </option>
                            </select>
                            <button
                                type="button"
                                @click="submitBulkMoveClassroom"
                                :disabled="!bulkTargetClassroomId || bulkMoveForm.processing"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-namira-teal hover:bg-teal-700 text-white text-xs font-bold transition disabled:opacity-40 cursor-pointer"
                            >
                                <ArrowsRightLeftIcon class="w-3.5 h-3.5" />
                                <span>{{ bulkMoveForm.processing ? 'Memproses...' : 'Pindah' }}</span>
                            </button>
                        </div>

                        <!-- Bulk Update Academic Year -->
                        <div v-if="academicYears?.length" class="flex items-center gap-1.5 bg-white p-1 rounded-xl border border-teal-200/80">
                            <select
                                v-model="bulkTargetYearId"
                                aria-label="Pilih tahun ajaran untuk update massal"
                                class="text-xs font-semibold text-slate-700 border-0 bg-transparent focus:ring-0 py-1.5 pl-2.5 pr-7"
                            >
                                <option value="">Update Tahun Ajaran...</option>
                                <option v-for="yr in academicYears" :key="'bulk-yr-'+yr.id" :value="String(yr.id)">
                                    {{ yr.name }} {{ yr.is_active ? '(Aktif)' : '' }}
                                </option>
                            </select>
                            <button
                                type="button"
                                @click="submitBulkUpdateYear"
                                :disabled="!bulkTargetYearId || bulkYearForm.processing"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold transition disabled:opacity-40 cursor-pointer"
                            >
                                <CalendarDaysIcon class="w-3.5 h-3.5" />
                                <span>{{ bulkYearForm.processing ? 'Memproses...' : 'Terapkan' }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Main Content Container -->
                <div class="bg-white rounded-3xl shadow-xs border border-slate-200/80 overflow-hidden">
                    <!-- Student Table -->
                    <div tabindex="0" role="region" aria-label="Daftar Database Siswa" class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-xs text-slate-500 uppercase bg-slate-50/90 border-b border-slate-200/80">
                                <tr>
                                    <th v-if="canManage" scope="col" class="pl-5 pr-2 py-4 w-10">
                                        <input
                                            type="checkbox"
                                            :checked="allPageSelected"
                                            @change="toggleSelectAll"
                                            :disabled="students.data.length === 0"
                                            aria-label="Pilih semua siswa di halaman ini"
                                            class="w-4 h-4 rounded border-slate-300 text-namira-teal focus:ring-namira-teal cursor-pointer"
                                        />
                                    </th>
                                    <th scope="col" class="px-5 py-4 font-extrabold tracking-wider">Siswa</th>
                                    <th scope="col" class="px-5 py-4 font-extrabold tracking-wider">Identitas</th>
                                    <th scope="col" class="px-5 py-4 font-extrabold tracking-wider">L/P</th>
                                    <th scope="col" class="px-5 py-4 font-extrabold tracking-wider">Kelas</th>
                                    <th scope="col" class="px-5 py-4 font-extrabold tracking-wider">Kontak Ortu</th>
                                    <th scope="col" class="px-5 py-4 font-extrabold tracking-wider text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 transition-opacity" :class="isLoading ? 'opacity-60 pointer-events-none' : ''">
                                <!-- Empty State -->
                                <tr v-if="students.data.length === 0">
                                    <td :colspan="canManage ? 7 : 6" class="px-6 py-12 text-center text-slate-500">
                                        <div class="flex flex-col items-center justify-center p-6">
                                             <div class="bg-teal-50 p-5 rounded-full mb-4">
                                                <UserIcon class="w-10 h-10 text-teal-500" />
                                             </div>
                                            <p class="font-bold text-base text-slate-800 mb-1">
                                                {{ hasActiveFilters ? 'Data siswa tidak ditemukan' : 'Belum ada data siswa' }}
                                            </p>
                                            <p class="text-sm text-slate-500 max-w-sm">
                                                {{ hasActiveFilters
                                                    ? 'Tidak ada siswa yang sesuai dengan kata kunci atau filter yang dipilih.'
                                                    : (canManage ? 'Data siswa masih kosong. Silakan tambahkan siswa baru atau import dari Excel/CSV.' : 'Data siswa pada unit ini belum tersedia.') }}
                                            </p>
                                            <button
                                                v-if="hasActiveFilters"
                                                type="button"
                                                @click="resetFilter"
                                                class="mt-4 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition cursor-pointer"
                                            >
                                                Reset Semua Filter
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr
                                    v-for="student in students.data"
                                    :key="student.id"
                                    class="group hover:bg-teal-50/35 transition-colors"
                                    :class="selectedStudentIds.includes(student.id) ? 'bg-teal-50/50' : ''"
                                >
                                    <td v-if="canManage" class="pl-5 pr-2 py-4 w-10">
                                        <input
                                            type="checkbox"
                                            :checked="selectedStudentIds.includes(student.id)"
                                            @change="toggleSelectStudent(student.id)"
                                            :aria-label="`Pilih ${student.full_name}`"
                                            class="w-4 h-4 rounded border-slate-300 text-namira-teal focus:ring-namira-teal cursor-pointer"
                                        />
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="flex items-center gap-3.5">
                                            <div
                                                class="w-11 h-11 rounded-full flex-shrink-0 overflow-hidden border-2 border-white shadow-xs flex items-center justify-center text-xs font-extrabold"
                                                :class="student.gender === 'P' ? 'bg-pink-100 text-pink-700' : 'bg-sky-100 text-sky-700'"
                                            >
                                                <img v-if="student.photo" :src="`/storage/${student.photo}`" :alt="student.full_name" class="w-full h-full object-cover">
                                                <span v-else>{{ student.full_name?.substring(0,2).toUpperCase() }}</span>
                                            </div>
                                            <div class="min-w-0">
                                                <Link
                                                    :href="route('yayasan.students.show', student.id)"
                                                    class="font-bold text-slate-800 text-[15px] hover:text-namira-teal transition-colors block truncate"
                                                >
                                                    {{ student.full_name }}
                                                </Link>
                                                <div class="text-xs text-slate-500 flex items-center gap-1 mt-0.5">
                                                    <EnvelopeIcon class="w-3.5 h-3.5 opacity-70 shrink-0" />
                                                    <span class="truncate">{{ student.user?.email || 'Belum ada email' }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="flex flex-col gap-0.5">
                                            <div class="text-xs font-mono text-slate-500">NIS: <span class="font-bold text-slate-800">{{ student.nis || '-' }}</span></div>
                                            <div class="text-xs font-mono text-slate-500">NISN: <span class="font-bold text-slate-800">{{ student.nisn || '-' }}</span></div>
                                            <div v-if="canViewFinance && student.va_number" class="text-[11px] font-mono text-teal-700">VA: <span class="font-bold">{{ student.va_number }}</span></div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4">
                                        <span class="px-3 py-1 text-[11px] font-extrabold uppercase rounded-full border" 
                                              :class="student.gender === 'L' ? 'bg-sky-50 text-sky-700 border-sky-200/80' : 'bg-pink-50 text-pink-700 border-pink-200/80'">
                                            {{ student.gender === 'L' ? 'Laki-laki' : 'Perempuan' }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4">
                                        <div v-if="student.classroom" class="flex flex-col">
                                             <span class="font-bold text-slate-700 text-xs bg-slate-100 px-2.5 py-1 rounded-lg w-fit border border-slate-200/80">{{ student.classroom.name }}</span>
                                             <span class="text-xs text-teal-700 font-semibold mt-1">
                                                 Wali: {{ student.classroom?.homeroom_teacher?.full_name || student.classroom?.homeroomTeacher?.full_name || '-' }}
                                             </span>
                                        </div>
                                        <span v-else class="text-xs text-slate-400 italic">Belum Masuk Kelas</span>
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="flex flex-col gap-1 min-w-[130px]">
                                            <span class="text-xs font-semibold text-slate-700 truncate max-w-[170px]" :title="student.parent_name || student.guardian_name || ''">
                                                {{ student.parent_name || student.guardian_name || '-' }}
                                            </span>
                                            <a
                                                v-if="student.parent_phone || student.guardian_phone"
                                                :href="formatWhatsappLink(student.parent_phone || student.guardian_phone, student.full_name)"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex items-center gap-1 w-fit px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200/70 text-[11px] font-bold transition-colors tabular-nums"
                                                title="Hubungi Orang Tua/Wali via WhatsApp"
                                            >
                                                <PhoneIcon class="w-3 h-3 shrink-0" />
                                                <span>{{ student.parent_phone || student.guardian_phone }}</span>
                                            </a>
                                            <span v-else class="text-[11px] text-slate-400 italic">Belum ada HP</span>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 text-right">
                                        <div class="flex justify-end items-center gap-1.5">
                                            <Link
                                                :href="route('yayasan.students.show', student.id)"
                                                class="p-2 rounded-xl text-slate-600 bg-slate-50 hover:text-namira-teal hover:bg-teal-50 transition-colors border border-slate-200/80 hover:border-teal-200"
                                                title="Lihat Detail Profil"
                                                :aria-label="`Lihat detail ${student.full_name}`"
                                            >
                                                <EyeIcon class="w-4 h-4" />
                                            </Link>
                                            <template v-if="canManage">
                                                <button
                                                    type="button"
                                                    @click="openEditModal(student)"
                                                    class="p-2 rounded-xl text-slate-600 bg-slate-50 hover:text-amber-700 hover:bg-amber-50 transition-colors border border-slate-200/80 hover:border-amber-200 cursor-pointer"
                                                    title="Edit Data Siswa"
                                                    :aria-label="`Edit ${student.full_name}`"
                                                >
                                                    <PencilSquareIcon class="w-4 h-4" />
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="confirmDelete(student)"
                                                    class="p-2 rounded-xl text-slate-600 bg-slate-50 hover:text-rose-700 hover:bg-rose-50 transition-colors border border-slate-200/80 hover:border-rose-200 cursor-pointer"
                                                    title="Hapus Siswa"
                                                    :aria-label="`Hapus ${student.full_name}`"
                                                >
                                                    <TrashIcon class="w-4 h-4" />
                                                </button>
                                            </template>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <!-- Pagination -->
                    <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-3">
                        <p class="text-xs text-slate-500 font-medium">
                            Menampilkan <strong class="text-slate-800">{{ students.from || 0 }}–{{ students.to || 0 }}</strong> dari <strong class="text-slate-800">{{ students.total || 0 }}</strong> siswa
                        </p>
                        <Pagination :links="students.links" />
                    </div>
                </div>
            </div>
        </div>

        <!-- Create/Edit Modal (Premium) -->
        <Teleport to="body">
            <div v-if="showModal" class="fixed inset-0 z-[100] overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="student-modal-title">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" @click="closeModal"></div>
                <div class="flex min-h-full items-center justify-center p-4">
                    <div class="relative bg-white rounded-3xl shadow-2xl max-w-2xl w-full p-6 sm:p-8 border border-gray-100 overflow-hidden transform transition-all scale-100">
                         <!-- Decorative Shape -->
                        <div class="absolute top-0 right-0 w-40 h-40 bg-gradient-to-br from-namira-teal/10 to-blue-50 rounded-bl-full -mr-10 -mt-10 pointer-events-none"></div>

                        <div class="flex items-center justify-between mb-6 pb-4 border-b border-gray-100 relative z-10">
                            <h3 id="student-modal-title" class="text-xl sm:text-2xl font-bold text-gray-900 flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-namira-teal/10 flex items-center justify-center text-namira-teal">
                                    <PencilSquareIcon v-if="isEditing" class="w-6 h-6" />
                                    <PlusIcon v-else class="w-6 h-6" />
                                </div>
                                {{ isEditing ? 'Edit Data Siswa' : 'Registrasi Siswa Baru' }}
                            </h3>
                            <button type="button" @click="closeModal" class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer" aria-label="Tutup modal">
                                <XMarkIcon class="w-5 h-5" />
                            </button>
                        </div>

                        <form @submit.prevent="submit" class="grid grid-cols-1 md:grid-cols-2 gap-5 relative z-10">
                            <!-- Photo Upload -->
                           <div class="md:col-span-2 flex justify-center mb-2">
                                <div class="relative group cursor-pointer text-center">
                                    <div class="w-28 h-28 mx-auto rounded-full bg-gray-50 border-4 border-white shadow-lg flex items-center justify-center overflow-hidden hover:border-namira-teal transition-all group-hover:shadow-xl relative">
                                        <template v-if="photoPreview">
                                            <img :src="photoPreview" alt="Preview foto siswa" class="w-full h-full object-cover">
                                            <div v-if="isCompressing" class="absolute inset-0 bg-black/60 flex flex-col items-center justify-center text-white">
                                                <ArrowPathIcon class="w-6 h-6 animate-spin mb-1 text-teal-400" />
                                                <span class="text-[9px] font-bold">Kompresi...</span>
                                            </div>
                                        </template>
                                        <div v-else-if="isCompressing" class="flex flex-col items-center justify-center text-namira-teal">
                                            <ArrowPathIcon class="w-8 h-8 animate-spin mb-1" />
                                            <span class="text-[10px] font-bold">Kompresi...</span>
                                        </div>
                                        <div v-else class="flex flex-col items-center justify-center text-gray-400 group-hover:text-namira-teal transition-colors">
                                            <CameraIcon class="w-9 h-9 mb-1" />
                                            <span class="text-[10px] font-bold uppercase tracking-wide">Upload Foto</span>
                                        </div>
                                    </div>
                                    <div class="absolute inset-0 bg-black/40 rounded-full flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                                        <span class="text-white text-xs font-bold">{{ isCompressing ? 'Mengompres...' : 'Ubah Foto' }}</span>
                                    </div>
                                    <input type="file" @change="handlePhotoUpload" :disabled="isCompressing" class="absolute inset-0 opacity-0 cursor-pointer w-28 mx-auto h-28" accept="image/*">
                                    <div class="text-xs text-red-500 mt-2 font-bold" v-if="form.errors.photo">{{ form.errors.photo }}</div>
                                </div>
                           </div>

                            <div class="md:col-span-2">
                                <InputLabel for="full_name" value="Nama Lengkap *" class="text-sm font-bold text-gray-700" />
                                <TextInput id="full_name" v-model="form.full_name" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50 text-gray-900" required placeholder="Nama sesuai ijazah" />
                                <InputError :message="form.errors.full_name" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="gender" value="Jenis Kelamin *" class="text-sm font-bold text-gray-700" />
                                <select id="gender" v-model="form.gender" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 rounded-xl focus:ring-namira-teal focus:border-namira-teal text-gray-800 bg-gray-50/50">
                                    <option value="L">Laki-laki</option>
                                    <option value="P">Perempuan</option>
                                </select>
                                <InputError :message="form.errors.gender" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="classroom" value="Kelas (Tahun Ini)" class="text-sm font-bold text-gray-700" />
                                <select id="classroom" v-model="form.classroom_id" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 rounded-xl focus:ring-namira-teal focus:border-namira-teal text-gray-800 bg-gray-50/50">
                                    <option value="">-- Belum Masuk Kelas --</option>
                                    <option v-for="cls in classrooms" :key="cls.id" :value="cls.id">
                                        {{ cls.name }} (Lvl {{ cls.level }})
                                    </option>
                                </select>
                                <InputError :message="form.errors.classroom_id" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="nis" value="NIS" class="text-sm font-bold text-gray-700" />
                                <TextInput id="nis" v-model="form.nis" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50 text-gray-900" placeholder="Nomor Induk Sekolah" />
                                <InputError :message="form.errors.nis" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="nisn" value="NISN" class="text-sm font-bold text-gray-700" />
                                <TextInput id="nisn" v-model="form.nisn" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50 text-gray-900" placeholder="Nomor Induk Nasional" />
                                <InputError :message="form.errors.nisn" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="pob" value="Tempat Lahir" class="text-sm font-bold text-gray-700" />
                                <TextInput id="pob" v-model="form.pob" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50 text-gray-900" placeholder="Contoh: Probolinggo" />
                                <InputError :message="form.errors.pob" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="dob" value="Tanggal Lahir" class="text-sm font-bold text-gray-700" />
                                <input id="dob" type="date" v-model="form.dob" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50 text-gray-900" />
                                <InputError :message="form.errors.dob" class="mt-1" />
                            </div>

                            <!-- Data Orang Tua & Wali -->
                            <div class="md:col-span-2 pt-2 border-t border-gray-100">
                                <p class="text-xs font-extrabold uppercase tracking-wider text-teal-700">Data Orang Tua &amp; Wali</p>
                            </div>

                            <div>
                                <InputLabel for="parent_name" value="Nama Orang Tua" class="text-sm font-bold text-gray-700" />
                                <TextInput id="parent_name" v-model="form.parent_name" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50 text-gray-900" placeholder="Nama Ayah / Ibu" />
                                <InputError :message="form.errors.parent_name" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="parent_phone" value="No. HP / WhatsApp Orang Tua" class="text-sm font-bold text-gray-700" />
                                <TextInput id="parent_phone" v-model="form.parent_phone" type="tel" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50 text-gray-900" placeholder="Contoh: 081234567890" />
                                <InputError :message="form.errors.parent_phone" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="guardian_name" value="Nama Wali (Opsional)" class="text-sm font-bold text-gray-700" />
                                <TextInput id="guardian_name" v-model="form.guardian_name" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50 text-gray-900" placeholder="Jika tinggal bersama wali" />
                                <InputError :message="form.errors.guardian_name" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="guardian_phone" value="No. HP Wali (Opsional)" class="text-sm font-bold text-gray-700" />
                                <TextInput id="guardian_phone" v-model="form.guardian_phone" type="tel" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50 text-gray-900" placeholder="Contoh: 081234567890" />
                                <InputError :message="form.errors.guardian_phone" class="mt-1" />
                            </div>

                            <div v-if="canEditVa" class="md:col-span-2">
                                <InputLabel for="va_number" value="Nomor Virtual Account (VA)" class="text-sm font-bold text-gray-700" />
                                <TextInput id="va_number" v-model="form.va_number" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50 font-mono font-bold tracking-wider text-gray-800" placeholder="Contoh: 98812345678" />
                                <p class="text-xs text-gray-400 mt-1">Nomor VA dari Bank Jatim (hanya angka) untuk integrasi pembayaran otomatis.</p>
                                <InputError :message="form.errors.va_number" class="mt-1" />
                            </div>

                            <div class="md:col-span-2">
                                <InputLabel for="address" value="Alamat Lengkap" class="text-sm font-bold text-gray-700" />
                                <textarea id="address" v-model="form.address" rows="2" class="w-full mt-1.5 px-4 py-2.5 text-sm border-gray-200 rounded-xl focus:ring-namira-teal focus:border-namira-teal text-gray-800 bg-gray-50/50" placeholder="Alamat domisili saat ini"></textarea>
                                <InputError :message="form.errors.address" class="mt-1" />
                            </div>

                            <div class="md:col-span-2 border-t border-gray-100 pt-4">
                                <InputLabel for="email" value="Email (Akun Login) *" class="text-sm font-bold text-gray-700" />
                                <TextInput id="email" v-model="form.email" type="email" class="w-full mt-1.5 h-11 px-4 text-sm border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50 text-gray-900" :disabled="isEditing" required placeholder="email@namira.school" />
                                <p class="text-xs text-gray-400 mt-2 flex items-center gap-1" v-if="!isEditing">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="w-4 h-4 shrink-0">
                                      <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1-.244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd" />
                                    </svg>
                                    Password default akan menggunakan NIS atau 'siswa123' (otomatis dikirim via WA jika No. HP Orang Tua diisi).
                                </p>
                                <InputError :message="form.errors.email" class="mt-1" />
                            </div>

                            <div class="md:col-span-2 flex justify-end gap-3 pt-4 border-t border-gray-100">
                                <button type="button" @click="closeModal" class="px-5 py-2.5 text-gray-600 font-bold hover:bg-gray-100 rounded-xl transition-colors cursor-pointer">Batal</button>
                                <PrimaryButton :disabled="form.processing || isCompressing" class="rounded-xl px-7 shadow-lg shadow-namira-teal/20">
                                    {{ form.processing ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Registrasi Siswa') }}
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Import Modal -->
        <Teleport to="body">
            <div v-if="showImportModal" class="fixed inset-0 z-[100] overflow-y-auto" role="dialog" aria-modal="true">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" @click="showImportModal = false"></div>
                <div class="flex min-h-full items-center justify-center p-4">
                    <div class="relative bg-white rounded-3xl shadow-2xl max-w-lg w-full p-8 border border-gray-100 transform transition-all scale-100">
                        <div class="flex items-start justify-between gap-2 mb-2">
                            <h3 class="text-xl font-bold text-gray-900">Import Data Siswa (CSV)</h3>
                            <button type="button" @click="showImportModal = false" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer" aria-label="Tutup modal">
                                <XMarkIcon class="w-5 h-5" />
                            </button>
                        </div>
                        <p class="text-sm text-gray-500 mb-3">Upload file CSV (pemisah koma atau titik koma) dengan header: <br><code class="bg-gray-100 px-1.5 py-0.5 rounded text-gray-800">Nama, Email, NIS, NISN, Gender</code></p>
                        <div class="mb-5">
                            <a
                                :href="route('yayasan.students.import-template', { type: 'csv' })"
                                class="inline-flex items-center gap-1.5 text-xs font-bold text-namira-teal hover:text-teal-800 underline"
                            >
                                <ArrowDownTrayIcon class="w-4 h-4" />
                                <span>Unduh Template CSV</span>
                            </a>
                        </div>
                        
                        <form @submit.prevent="submitImport">
                            <div class="mb-6">
                                <label class="block w-full p-4 border-2 border-dashed border-gray-300 rounded-2xl text-center cursor-pointer hover:border-namira-teal hover:bg-teal-50/30 transition-all">
                                    <div v-if="!importForm.file" class="flex flex-col items-center">
                                        <ArrowUpTrayIcon class="w-8 h-8 text-gray-400 mb-2" />
                                        <span class="text-sm font-bold text-gray-600">Klik untuk pilih file CSV</span>
                                    </div>
                                    <div v-else class="flex items-center justify-center gap-2 text-namira-teal font-bold">
                                        <DocumentTextIcon class="w-5 h-5" />
                                        {{ importForm.file.name }}
                                    </div>
                                    <input type="file" class="hidden" accept=".csv, .txt" @change="handleImportFile">
                                </label>
                                <InputError :message="importForm.errors.file" class="mt-2" />
                            </div>

                            <div class="flex justify-end gap-3">
                                <button type="button" @click="showImportModal = false" class="px-5 py-2.5 text-gray-500 font-bold hover:bg-gray-50 rounded-xl transition-colors cursor-pointer">Batal</button>
                                <PrimaryButton :disabled="importForm.processing || !importForm.file" class="rounded-xl px-6 shadow-lg shadow-namira-teal/20">
                                    <span v-if="importForm.processing">Mengupload...</span>
                                    <span v-else>Import Data</span>
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Delete Modal (Premium) -->
        <Teleport to="body">
            <div v-if="showDeleteConfirm" class="fixed inset-0 z-[100] overflow-y-auto" role="dialog" aria-modal="true">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" @click="showDeleteConfirm = false"></div>
                <div class="flex min-h-full items-center justify-center p-4">
                    <div class="relative bg-white rounded-3xl shadow-2xl max-w-sm w-full p-8 text-center border border-gray-100 transform transition-all scale-100">
                         <div class="mx-auto flex h-20 w-20 flex-shrink-0 items-center justify-center rounded-full bg-red-50 mb-6">
                             <ExclamationTriangleIcon class="h-10 w-10 text-red-600" />
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-3">Hapus Data Siswa?</h3>
                        <p class="text-gray-500 mb-8 leading-relaxed">Siswa <span class="font-bold text-gray-800">"{{ itemToDelete?.full_name }}"</span> akan dihapus. Siswa yang sudah memiliki riwayat pembayaran keuangan akan otomatis dilindungi.</p>
                        <div class="flex justify-center gap-4">
                            <button type="button" @click="showDeleteConfirm = false" :disabled="deleteForm.processing" class="px-6 py-2.5 bg-white border border-gray-200 rounded-xl font-bold text-gray-600 hover:bg-gray-50 transition-colors cursor-pointer disabled:opacity-50">Batal</button>
                            <button type="button" @click="deleteItem" :disabled="deleteForm.processing" class="px-6 py-2.5 bg-red-600 text-white rounded-xl font-bold hover:bg-red-700 shadow-lg shadow-red-500/30 transition-all cursor-pointer disabled:opacity-50">
                                {{ deleteForm.processing ? 'Menghapus...' : 'Hapus Permanen' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Import VA Modal -->
        <Teleport to="body">
            <div v-if="showVaImportModal" class="fixed inset-0 z-[100] overflow-y-auto" role="dialog" aria-modal="true">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" @click="showVaImportModal = false"></div>
                <div class="flex min-h-full items-center justify-center p-4">
                    <div class="relative bg-white rounded-3xl shadow-2xl max-w-lg w-full p-8 border border-gray-100 transform transition-all scale-100">
                        <div class="flex items-center justify-between gap-3 mb-2">
                             <div class="flex items-center gap-3">
                                 <div class="w-10 h-10 rounded-full bg-blue-50 flex items-center justify-center text-blue-600">
                                    <ArrowPathRoundedSquareIcon class="w-6 h-6" />
                                 </div>
                                 <h3 class="text-xl font-bold text-gray-900">Update Massal No. VA</h3>
                             </div>
                             <button type="button" @click="showVaImportModal = false" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer" aria-label="Tutup modal">
                                 <XMarkIcon class="w-5 h-5" />
                             </button>
                        </div>
                        <p class="text-sm text-gray-500 mb-6 pl-12 line-clamp-2">Upload file CSV berisi pasangan NIS dan Nomor VA untuk update data siswa secara massal.</p>
                        
                        <div class="bg-gray-50 rounded-xl p-4 mb-5 border border-gray-100 text-xs font-mono text-gray-600 flex items-start justify-between gap-3">
                            <div>
                                Format CSV: <span class="font-bold text-gray-900">NIS, VA_NUMBER</span>
                                <br>Contoh: <br>
                                1001, 988001001<br>
                                1002, 988001002
                            </div>
                            <a
                                :href="route('yayasan.students.import-template', { type: 'va' })"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100 font-sans font-bold text-[11px] shrink-0 transition-colors"
                            >
                                <ArrowDownTrayIcon class="w-3.5 h-3.5" />
                                <span>Template VA</span>
                            </a>
                        </div>

                        <form @submit.prevent="submitVaImport">
                            <div class="mb-6">
                                <label class="block w-full p-6 border-2 border-dashed border-gray-300 rounded-2xl text-center cursor-pointer hover:border-blue-500 hover:bg-blue-50/10 transition-all">
                                    <div v-if="!vaImportForm.file" class="flex flex-col items-center">
                                        <ArrowUpTrayIcon class="w-8 h-8 text-gray-400 mb-2" />
                                        <span class="text-sm font-bold text-gray-600">Pilih File CSV</span>
                                    </div>
                                    <div v-else class="flex items-center justify-center gap-2 text-blue-600 font-bold">
                                        <DocumentTextIcon class="w-5 h-5" />
                                        {{ vaImportForm.file.name }}
                                    </div>
                                    <input type="file" class="hidden" accept=".csv, .txt" @change="handleVaImportFile">
                                </label>
                                <InputError :message="vaImportForm.errors.file" class="mt-2" />
                            </div>

                            <div class="flex justify-end gap-3">
                                <button type="button" @click="showVaImportModal = false" class="px-5 py-2.5 text-gray-500 font-bold hover:bg-gray-50 rounded-xl transition-colors cursor-pointer">Batal</button>
                                <PrimaryButton :disabled="vaImportForm.processing || !vaImportForm.file" class="rounded-xl px-6 bg-blue-600 hover:bg-blue-700 shadow-lg shadow-blue-500/20">
                                    <span v-if="vaImportForm.processing">Mengupdate...</span>
                                    <span v-else>Update VA</span>
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Excel Import Modal -->
        <Teleport to="body">
            <div v-if="showExcelImportModal" class="fixed inset-0 z-[100] overflow-y-auto" role="dialog" aria-modal="true">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" @click="showExcelImportModal = false"></div>
                <div class="flex min-h-full items-center justify-center p-4">
                    <div class="relative bg-white rounded-3xl shadow-2xl max-w-lg w-full p-8 border border-gray-100 transform transition-all scale-100">
                        <div class="flex items-center justify-between gap-3 mb-2">
                             <div class="flex items-center gap-3">
                                 <div class="w-10 h-10 rounded-full bg-emerald-50 flex items-center justify-center text-emerald-600">
                                    <ArrowUpTrayIcon class="w-6 h-6" />
                                 </div>
                                 <h3 class="text-xl font-bold text-gray-900">Import dari Excel</h3>
                             </div>
                             <button type="button" @click="showExcelImportModal = false" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer" aria-label="Tutup modal">
                                 <XMarkIcon class="w-5 h-5" />
                             </button>
                        </div>
                        <p class="text-sm text-gray-500 mb-6 pl-12">Upload file Excel (.xlsx) - siswa akan otomatis masuk ke tahun ajaran aktif.</p>
                        
                        <div class="bg-gray-50 rounded-xl p-4 mb-5 border border-gray-100 text-xs font-mono text-gray-600 flex items-center justify-between gap-3">
                            <div>
                                Format: <span class="font-bold text-gray-900">Nama, Email, NIS, NISN, Gender (L/P)</span>
                            </div>
                            <a
                                :href="route('yayasan.students.import-template', { type: 'excel' })"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 font-sans font-bold text-[11px] shrink-0 transition-colors"
                            >
                                <ArrowDownTrayIcon class="w-3.5 h-3.5" />
                                <span>Template Excel</span>
                            </a>
                        </div>

                        <form @submit.prevent="submitExcelImport">
                            <div class="mb-4">
                                <InputLabel value="Pilih Kelas (Opsional)" class="mb-2" />
                                <select v-model="excelImportForm.classroom_id" class="w-full px-3 py-2 rounded-xl text-sm border-gray-200 text-gray-800 focus:border-namira-teal focus:ring-namira-teal">
                                    <option value="">-- Tanpa Kelas --</option>
                                    <option v-for="cls in classrooms" :key="cls.id" :value="cls.id">
                                        {{ cls.name }}
                                    </option>
                                </select>
                                <InputError :message="excelImportForm.errors.classroom_id" class="mt-1" />
                            </div>

                            <div class="mb-6">
                                <label class="block w-full p-6 border-2 border-dashed border-gray-300 rounded-2xl text-center cursor-pointer hover:border-emerald-500 hover:bg-emerald-50/10 transition-all">
                                    <div v-if="!excelImportForm.file" class="flex flex-col items-center">
                                        <ArrowUpTrayIcon class="w-8 h-8 text-gray-400 mb-2" />
                                        <span class="text-sm font-bold text-gray-600">Pilih File Excel (.xlsx)</span>
                                    </div>
                                    <div v-else class="flex items-center justify-center gap-2 text-emerald-600 font-bold">
                                        <DocumentTextIcon class="w-5 h-5" />
                                        {{ excelImportForm.file.name }}
                                    </div>
                                    <input type="file" class="hidden" accept=".xlsx, .xls" @change="handleExcelImportFile">
                                </label>
                                <InputError :message="excelImportForm.errors.file" class="mt-2" />
                            </div>

                            <div class="flex justify-end gap-3">
                                <button type="button" @click="showExcelImportModal = false" class="px-5 py-2.5 text-gray-500 font-bold hover:bg-gray-50 rounded-xl transition-colors cursor-pointer">Batal</button>
                                <PrimaryButton :disabled="excelImportForm.processing || !excelImportForm.file" class="rounded-xl px-6 shadow-lg shadow-namira-teal/20">
                                    <span v-if="excelImportForm.processing">Mengimport...</span>
                                    <span v-else>Import Siswa</span>
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

<style scoped>
.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>
