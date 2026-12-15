<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

defineOptions({ layout: AuthenticatedLayout });
import { Head, useForm, Link, router } from '@inertiajs/vue3';
import { ref, watch, computed } from 'vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import { useMediaQuery } from '@vueuse/core';
import MobileCard from '@/Components/MobileCard.vue';
import Pagination from '@/Components/Pagination.vue';
import { 
    MagnifyingGlassIcon, FunnelIcon, ArrowPathIcon, PlusIcon, 
    UserIcon, UserGroupIcon, EnvelopeIcon, PhoneIcon, EyeIcon, 
    PencilSquareIcon, TrashIcon, CameraIcon, ExclamationTriangleIcon,
    InformationCircleIcon
} from '@heroicons/vue/24/outline';
import { compressImageFile } from '@/Utils/imageCompressor';

const props = defineProps({
    teachers: Object,
    availableUsers: {
        type: Array,
        default: null
    },
    stats: Object,
    filters: Object,
});

const searchQuery = ref(props.filters?.search || '');
const showFilter = ref(!!(props.filters?.gender || props.filters?.teacher_type));
const genderFilter = ref(props.filters?.gender || null);
const teacherTypeFilter = ref(props.filters?.teacher_type || '');
const showModal = ref(false);
const isEditing = ref(false);
const showDeleteConfirm = ref(false);
const itemToDelete = ref(null);
const photoPreview = ref(null);
const isLoading = ref(false);
const isMobile = useMediaQuery('(max-width: 768px)');

const form = useForm({
    id: null,
    user_id: '',
    full_name: '',
    email: '',
    nip: '',
    gender: 'L',
    phone: '',
    photo: null,
    is_regular_teacher: true,
    is_quran_teacher: false,
    is_quran_coordinator: false,
});

const onSelectUser = () => {
    if (form.user_id) {
        const found = props.availableUsers?.find(u => u.id === form.user_id);
        if (found) {
            form.full_name = found.name;
            form.email = found.email;
        }
    }
};

const deleteForm = useForm({});

// Debounce Utility
const debounce = (func, wait) => {
    let timeout;
    return (...args) => {
        clearTimeout(timeout);
        timeout = setTimeout(() => func.apply(this, args), wait);
    };
};

// Debounced Search Action
const performSearch = debounce((query, gender, teacherType) => {
    isLoading.value = true;
    router.get(route('yayasan.teachers.index'), 
        { search: query, gender: gender, teacher_type: teacherType || undefined }, 
        { 
            preserveState: true, 
            replace: true, 
            onFinish: () => isLoading.value = false 
        }
    );
}, 300);

watch(searchQuery, (value) => {
    performSearch(value, genderFilter.value, teacherTypeFilter.value);
});

const toggleFilter = () => {
    showFilter.value = !showFilter.value;
};

const setFilter = (gender) => {
    genderFilter.value = gender;
    isLoading.value = true;
    router.get(route('yayasan.teachers.index'), 
        { search: searchQuery.value, gender: gender, teacher_type: teacherTypeFilter.value || undefined }, 
        { 
            preserveState: true, 
            replace: true, 
             onFinish: () => isLoading.value = false 
        }
    );
};

const setTeacherTypeFilter = (type) => {
    teacherTypeFilter.value = type;
    isLoading.value = true;
    router.get(route('yayasan.teachers.index'), 
        { search: searchQuery.value, gender: genderFilter.value, teacher_type: type || undefined }, 
        { 
            preserveState: true, 
            replace: true, 
            onFinish: () => isLoading.value = false 
        }
    );
};

const isLoadingAvailableUsers = ref(false);

const openCreateModal = () => {
    isEditing.value = false;
    form.reset();
    form.gender = 'L';
    form.is_regular_teacher = true;
    form.is_quran_teacher = false;
    form.is_quran_coordinator = false;
    photoPreview.value = null;
    showModal.value = true;

    // Fetch availableUsers (~97KB) on-demand via Inertia::optional() only when Add Teacher modal opens
    if (!Array.isArray(props.availableUsers)) {
        isLoadingAvailableUsers.value = true;
        router.reload({
            only: ['availableUsers'],
            preserveState: true,
            preserveScroll: true,
            onFinish: () => { isLoadingAvailableUsers.value = false; },
        });
    }
};

const openEditModal = (teacher) => {
    isEditing.value = true;
    form.id = teacher.id;
    form.full_name = teacher.full_name;
    form.email = teacher.user?.email || '';
    form.nip = teacher.nip;
    form.gender = teacher.gender;
    form.phone = teacher.phone;
    form.photo = null;
    form.is_regular_teacher = teacher.is_regular_teacher ?? true;
    form.is_quran_teacher = teacher.is_quran_teacher ?? false;
    form.is_quran_coordinator = teacher.is_quran_coordinator ?? false;
    photoPreview.value = teacher.photo ? `/storage/${teacher.photo}` : null;
    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
    form.reset();
    photoPreview.value = null;
};

const isCompressing = ref(false);

const handlePhotoUpload = async (e) => {
    const file = e.target.files?.[0];
    if (!file) return;

    isCompressing.value = true;
    try {
        const compressedFile = await compressImageFile(file, 1000, 0.8);
        form.photo = compressedFile;
        photoPreview.value = URL.createObjectURL(compressedFile);
    } catch (err) {
        console.error('Photo compression error:', err);
        form.photo = file;
        photoPreview.value = URL.createObjectURL(file);
    } finally {
        isCompressing.value = false;
    }
};

const submit = () => {
    if (isEditing.value) {
        router.post(route('yayasan.teachers.update', form.id), {
            _method: 'put',
            ...form.data(),
            photo: form.photo,
        }, { onSuccess: () => closeModal() });
    } else {
        form.post(route('yayasan.teachers.store'), { onSuccess: () => closeModal() });
    }
};

const confirmDelete = (teacher) => {
    itemToDelete.value = teacher;
    showDeleteConfirm.value = true;
};

const deleteItem = () => {
    if (!itemToDelete.value || deleteForm.processing) return;

    deleteForm.delete(route('yayasan.teachers.destroy', itemToDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteConfirm.value = false;
            itemToDelete.value = null;
        },
        onError: () => {
            showDeleteConfirm.value = false;
            itemToDelete.value = null;
        },
        onFinish: () => {
            showDeleteConfirm.value = false;
        }
    });
};
</script>

<template>
    <Head title="Manajemen Guru" />

    <div>
        <header class="hidden md:block mb-8"><div class="flex items-center justify-between">
                <!-- Top Row: Title & Description -->
                <div>
                    <h2 class="font-bold text-2xl bg-gradient-to-r from-gray-800 to-gray-600 bg-clip-text text-transparent dark:from-white dark:to-gray-400 leading-tight">
                        Database Guru
                    </h2>
                    <p class="text-sm text-gray-500 mt-1">
                        Total Data: <span class="font-bold text-namira-teal">{{ teachers.total }} Guru</span>
                    </p>
                </div>
        </div></header>

        <div class="py-4 md:py-6 max-w-7xl mx-auto space-y-5 md:space-y-6">

            <!-- 📱 MOBILE PWA VIEW (block md:hidden) -->
            <div v-if="isMobile" class="-mx-4 -mt-4 space-y-4">
                <!-- Header Card Gradient -->
                <div class="bg-gradient-to-br from-[#009688] to-[#0f172a] px-4 pt-5 pb-6 text-white">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <p class="text-[10px] font-extrabold tracking-widest uppercase text-teal-300">Data Master</p>
                            <h1 class="text-xl font-black leading-tight">Database Guru</h1>
                        </div>
                        <button 
                            @click="openCreateModal"
                            class="px-3.5 py-2 bg-teal-500 hover:bg-teal-600 text-white font-extrabold text-xs rounded-xl shadow-lg flex items-center gap-1.5 active:scale-95 transition"
                        >
                            <PlusIcon class="w-4 h-4 stroke-[2.5]" />
                            <span>Tambah Guru</span>
                        </button>
                    </div>

                    <!-- Quick Stats -->
                    <div class="grid grid-cols-3 gap-2 mt-4 text-center">
                        <div class="bg-white/10 backdrop-blur-sm border border-white/15 rounded-2xl px-2.5 py-2">
                            <p class="text-xl font-black text-white leading-none">{{ stats.total || 0 }}</p>
                            <p class="text-[9px] text-teal-200 font-bold mt-1 uppercase">Total Guru</p>
                        </div>
                        <div class="bg-white/10 backdrop-blur-sm border border-white/15 rounded-2xl px-2.5 py-2">
                            <p class="text-xl font-black text-blue-300 leading-none">{{ stats.male || 0 }}</p>
                            <p class="text-[9px] text-blue-200 font-bold mt-1 uppercase">Laki-Laki</p>
                        </div>
                        <div class="bg-white/10 backdrop-blur-sm border border-white/15 rounded-2xl px-2.5 py-2">
                            <p class="text-xl font-black text-pink-300 leading-none">{{ stats.female || 0 }}</p>
                            <p class="text-[9px] text-pink-200 font-bold mt-1 uppercase">Perempuan</p>
                        </div>
                    </div>
                </div>

                <!-- Search & Filter Controls -->
                <div class="px-4 space-y-3">
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1">
                            <MagnifyingGlassIcon v-if="!isLoading" class="w-4 h-4 absolute left-3 top-3.5 text-slate-400" />
                            <ArrowPathIcon v-else class="w-4 h-4 absolute left-3 top-3.5 animate-spin text-teal-600" />
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Cari nama atau NIP guru..."
                                class="w-full pl-9 pr-3 py-2.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold focus:ring-teal-500 focus:border-teal-500 shadow-sm"
                            />
                        </div>
                        <button
                            @click="toggleFilter"
                            class="p-2.5 rounded-xl border text-slate-700 bg-white shadow-sm active:scale-95 transition"
                            :class="showFilter ? 'border-teal-500 text-teal-700 bg-teal-50/50' : 'border-slate-200'"
                        >
                            <FunnelIcon class="w-5 h-5" />
                        </button>
                    </div>

                    <!-- Collapsible Filter -->
                    <div v-if="showFilter" class="bg-white border border-slate-200 rounded-2xl p-3.5 shadow-sm space-y-3 animate-fade-in-down text-xs">
                        <label class="block font-bold text-slate-500 text-[10px] uppercase">Filter Gender</label>
                        <div class="flex items-center gap-2">
                            <button 
                                @click="setFilter('L')"
                                class="flex-1 py-1.5 rounded-xl text-xs font-bold transition border text-center"
                                :class="genderFilter === 'L' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-slate-50 text-slate-600 border-slate-200'"
                            >
                                Laki-laki
                            </button>
                            <button 
                                @click="setFilter('P')"
                                class="flex-1 py-1.5 rounded-xl text-xs font-bold transition border text-center"
                                :class="genderFilter === 'P' ? 'bg-pink-50 text-pink-700 border-pink-200' : 'bg-slate-50 text-slate-600 border-slate-200'"
                            >
                                Perempuan
                            </button>
                        </div>
                        <button v-if="genderFilter" @click="setFilter(null)" class="text-[11px] font-bold text-red-600 hover:underline block ml-auto">
                            Reset Filter
                        </button>
                    </div>
                </div>

                <!-- Teacher Mobile Touch Cards -->
                <div class="px-4 space-y-3">
                    <div v-if="teachers.data.length === 0" class="bg-white rounded-2xl p-8 text-center border border-slate-100 shadow-sm">
                        <UserIcon class="w-10 h-10 mx-auto text-teal-300 mb-2" />
                        <p class="font-extrabold text-sm text-slate-800">Belum ada data guru</p>
                        <p class="text-xs text-slate-400 mt-1">Data pengajar masih kosong.</p>
                    </div>

                    <div
                        v-for="teacher in teachers.data"
                        :key="teacher.id"
                        class="bg-white rounded-2xl border border-slate-100 p-4 shadow-sm space-y-3 relative overflow-hidden"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="w-12 h-12 rounded-full bg-slate-100 flex-shrink-0 overflow-hidden border-2 border-white shadow-sm">
                                    <img v-if="teacher.photo" :src="`/storage/${teacher.photo}`" class="w-full h-full object-cover">
                                    <div v-else class="w-full h-full flex items-center justify-center text-xs font-black text-slate-400 bg-slate-100">
                                        {{ teacher.full_name?.substring(0,2).toUpperCase() }}
                                    </div>
                                </div>
                                <div>
                                    <h3 class="font-extrabold text-slate-900 text-sm leading-tight">{{ teacher.full_name }}</h3>
                                    <p class="text-[11px] text-slate-500 font-medium mt-0.5 flex items-center gap-1">
                                        <EnvelopeIcon class="w-3 h-3 text-slate-400" />
                                        {{ teacher.user?.email || 'Belum ada email' }}
                                    </p>
                                    <div class="flex flex-wrap gap-1 mt-1.5">
                                        <span v-if="teacher.is_regular_teacher" class="px-2 py-0.5 text-[9px] font-bold rounded-full bg-amber-50 text-amber-700 border border-amber-200">
                                            Guru Mapel/Kelas
                                        </span>
                                        <span v-if="teacher.is_quran_teacher" class="px-2 py-0.5 text-[9px] font-bold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            Guru Al-Qur'an
                                        </span>
                                        <span v-if="teacher.is_quran_coordinator" class="px-2 py-0.5 text-[9px] font-bold rounded-full bg-teal-50 text-teal-700 border border-teal-200">
                                            Koordinator Al-Qur'an
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 text-[9px] font-black uppercase rounded-full border shrink-0"
                                  :class="teacher.gender === 'L' ? 'bg-blue-50 text-blue-700 border-blue-100' : 'bg-pink-50 text-pink-700 border-pink-100'">
                                {{ teacher.gender === 'L' ? 'Laki-laki' : 'Perempuan' }}
                            </span>
                        </div>

                        <!-- Details Row: NIP & Phone -->
                        <div class="grid grid-cols-2 gap-2 bg-slate-50 p-2.5 rounded-xl text-xs border border-slate-100">
                            <div>
                                <span class="text-[9px] font-extrabold text-slate-400 uppercase block">NIP</span>
                                <span class="font-bold text-slate-800 text-[11px]">{{ teacher.nip || '-' }}</span>
                            </div>
                            <div>
                                <span class="text-[9px] font-extrabold text-slate-400 uppercase block">No. HP / WA</span>
                                <span class="font-bold text-slate-800 text-[11px] flex items-center gap-1">
                                    <PhoneIcon class="w-3 h-3 text-slate-400" />
                                    {{ teacher.phone || '-' }}
                                </span>
                            </div>
                        </div>

                        <!-- Footer Actions -->
                        <div class="pt-1 flex items-center justify-end gap-2 border-t border-slate-100">
                            <button @click="openEditModal(teacher)" class="px-3 py-1.5 rounded-xl text-xs font-bold text-amber-700 bg-amber-50 hover:bg-amber-100 transition flex items-center gap-1">
                                <PencilSquareIcon class="w-3.5 h-3.5" />
                                <span>Edit</span>
                            </button>
                            <button @click="confirmDelete(teacher)" class="px-3 py-1.5 rounded-xl text-xs font-bold text-red-700 bg-red-50 hover:bg-red-100 transition flex items-center gap-1">
                                <TrashIcon class="w-3.5 h-3.5" />
                                <span>Hapus</span>
                            </button>
                        </div>
                    </div>

                    <!-- Pagination Mobile -->
                    <Pagination :links="teachers.links || teachers" class="pt-4" />
                </div>
            </div>
            <!-- END MOBILE VIEW -->

            <!-- 🖥️ DESKTOP VIEW (hidden md:block) -->
            <div v-else class="space-y-6">
                <!-- Toolbar -->
                <div class="flex flex-col md:flex-row items-center gap-4">
                    <!-- Search Bar -->
                    <div class="relative group flex-1 w-full">
                        <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-gray-400 group-focus-within:text-namira-teal transition-colors">
                             <MagnifyingGlassIcon v-if="!isLoading" class="w-5 h-5" />
                             <ArrowPathIcon v-else class="animate-spin h-5 w-5 text-namira-teal" />
                        </div>
                        <input 
                            v-model="searchQuery"
                            type="text" 
                            placeholder="Cari Nama / NIP..." 
                            class="pl-10 pr-4 py-2.5 w-full bg-white/50 backdrop-blur-sm border-white/50 rounded-2xl text-sm focus:border-namira-teal focus:ring focus:ring-namira-teal/20 transition-all shadow-sm hover:shadow-md h-[46px]"
                        >
                    </div>

                    <!-- Filter Toggle -->
                    <button @click="toggleFilter" class="px-4 py-2.5 bg-white/50 backdrop-blur-sm border border-white/50 text-gray-600 rounded-2xl text-sm font-bold hover:bg-white hover:shadow-md transition-all flex items-center justify-center gap-2 active:scale-95 h-[46px]" :class="{'border-namira-teal text-namira-teal bg-teal-50/50': showFilter}">
                        <FunnelIcon class="w-5 h-5" />
                        <span class="hidden md:inline">Filter</span>
                    </button>

                    <!-- Add Button -->
                    <button 
                        @click="openCreateModal"
                        class="px-6 py-2.5 bg-namira-teal text-white rounded-2xl font-bold shadow-lg shadow-namira-teal/30 hover:bg-teal-600 hover:-translate-y-0.5 transition-all duration-300 flex items-center gap-2 whitespace-nowrap active:scale-95 h-[46px]"
                    >
                        <PlusIcon class="w-5 h-5" />
                        <span>Tambah Guru</span>
                    </button>
                </div>
                
                <!-- Stats Cards -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                    <div class="bg-white/80 backdrop-blur-xl p-6 rounded-3xl border border-white/50 shadow-sm flex items-center gap-4 hover:shadow-md transition-all group">
                         <div class="p-3 bg-blue-50 text-blue-600 rounded-2xl group-hover:scale-110 transition-transform">
                            <UserGroupIcon class="w-8 h-8" />
                        </div>
                        <div>
                            <div class="text-xs text-gray-400 font-bold uppercase tracking-wider">Total Guru</div>
                            <div class="text-3xl font-extrabold text-gray-800">{{ stats.total }}</div>
                        </div>
                    </div>
                    <div class="bg-white/80 backdrop-blur-xl p-6 rounded-3xl border border-white/50 shadow-sm flex items-center gap-4 hover:shadow-md transition-all group">
                         <div class="p-3 bg-indigo-50 text-indigo-600 rounded-2xl group-hover:scale-110 transition-transform">
                            <UserIcon class="w-8 h-8" />
                        </div>
                        <div>
                            <div class="text-xs text-gray-400 font-bold uppercase tracking-wider">Laki-laki</div>
                            <div class="text-3xl font-extrabold text-gray-800">{{ stats.male }}</div>
                        </div>
                    </div>
                    <div class="bg-white/80 backdrop-blur-xl p-6 rounded-3xl border border-white/50 shadow-sm flex items-center gap-4 hover:shadow-md transition-all group">
                         <div class="p-3 bg-pink-50 text-pink-600 rounded-2xl group-hover:scale-110 transition-transform">
                            <UserIcon class="w-8 h-8" />
                        </div>
                        <div>
                            <div class="text-xs text-gray-400 font-bold uppercase tracking-wider">Perempuan</div>
                            <div class="text-3xl font-extrabold text-gray-800">{{ stats.female }}</div>
                        </div>
                    </div>
                </div>

                <!-- Filter Row (Conditionally Visible) -->
                <div v-if="showFilter" class="mb-6 px-6 py-4 bg-white/80 backdrop-blur-xl rounded-2xl border border-white/50 shadow-sm flex flex-wrap items-center gap-3 animate-fade-in-down">
                    <span class="text-xs font-extrabold uppercase tracking-wider text-gray-500">Gender:</span>
                    <button 
                        @click="setFilter('L')"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all border"
                        :class="genderFilter === 'L' ? 'bg-blue-50 text-blue-600 border-blue-200 shadow-sm' : 'bg-white/50 text-gray-500 border-transparent hover:bg-white hover:shadow-sm'"
                    >
                        Laki-laki
                    </button>
                    <button 
                         @click="setFilter('P')"
                         class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all border"
                         :class="genderFilter === 'P' ? 'bg-pink-50 text-pink-600 border-pink-200 shadow-sm' : 'bg-white/50 text-gray-500 border-transparent hover:bg-white hover:shadow-sm'"
                    >
                        Perempuan
                    </button>

                    <span class="h-5 w-px bg-gray-200 mx-1"></span>
                    <span class="text-xs font-extrabold uppercase tracking-wider text-gray-500">Label Guru:</span>
                    <button
                        v-for="opt in [
                            { key: '', label: 'Semua' },
                            { key: 'regular', label: 'Guru Mapel/Kelas' },
                            { key: 'quran', label: 'Semua Guru Al-Qur\'an' },
                            { key: 'quran_only', label: 'Al-Qur\'an Khusus' },
                            { key: 'dual', label: 'Rangkap (Mapel + Al-Qur\'an)' },
                        ]"
                        :key="opt.key"
                        @click="setTeacherTypeFilter(opt.key)"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all border"
                        :class="teacherTypeFilter === opt.key ? 'bg-emerald-50 text-emerald-700 border-emerald-200 shadow-sm' : 'bg-white/50 text-gray-500 border-transparent hover:bg-white hover:shadow-sm'"
                    >
                        {{ opt.label }}
                    </button>

                    <button 
                        v-if="genderFilter || teacherTypeFilter"
                        @click="() => { genderFilter = null; setTeacherTypeFilter(''); }"
                        class="text-xs font-bold text-red-500 hover:text-red-700 hover:underline ml-auto"
                    >
                        Reset Filter
                    </button>
                </div>

                <!-- Main Content Container (Desktop Table) -->
                <div class="bg-white/80 backdrop-blur-xl rounded-3xl shadow-sm border border-white/50 overflow-hidden">
                    <!-- Teacher Table -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-xs text-gray-500 uppercase bg-white/50 border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-5 font-extrabold tracking-wider">Nama Lengkap</th>
                                    <th class="px-6 py-5 font-extrabold tracking-wider">NIP</th>
                                    <th class="px-6 py-5 font-extrabold tracking-wider">L/P</th>
                                    <th class="px-6 py-5 font-extrabold tracking-wider">Kontak</th>
                                    <th class="px-6 py-5 font-extrabold tracking-wider text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                <!-- Empty State -->
                                <tr v-if="teachers.data.length === 0">
                                    <td colspan="5" class="px-6 py-12 text-center text-gray-500">
                                        <div class="flex flex-col items-center justify-center p-8">
                                             <div class="bg-blue-50 p-6 rounded-full mb-4">
                                                <UserIcon class="w-12 h-12 text-blue-400" />
                                             </div>
                                            <p class="font-bold text-lg text-gray-800 mb-1">Belum ada data guru</p>
                                            <p class="text-sm text-gray-500 max-w-xs">Data guru masih kosong. Silakan tambahkan guru baru untuk sekolah ini.</p>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-for="teacher in teachers.data" :key="teacher.id" class="group hover:bg-teal-50/30 transition-colors">
                                    <td class="px-6 py-4">
                                        <div class="flex items-center gap-4">
                                            <div class="w-12 h-12 rounded-full bg-gray-100 flex-shrink-0 overflow-hidden border-2 border-white shadow-sm group-hover:border-namira-teal/50 transition-colors">
                                                <img v-if="teacher.photo" :src="`/storage/${teacher.photo}`" class="w-full h-full object-cover">
                                                <div v-else class="w-full h-full flex items-center justify-center text-xs font-bold text-gray-400">
                                                    {{ teacher.full_name?.substring(0,2).toUpperCase() }}
                                                </div>
                                            </div>
                                            <div>
                                                <Link :href="route('yayasan.teachers.show', teacher.id)" class="font-bold text-gray-800 text-base group-hover:text-namira-teal transition-colors hover:underline">
                                                    {{ teacher.full_name }}
                                                </Link>
                                                <div class="text-xs text-gray-500 flex items-center gap-1">
                                                    <EnvelopeIcon class="w-3 h-3 opacity-70" />
                                                    {{ teacher.user?.email || 'Belum ada email' }}
                                                </div>
                                                <div class="flex flex-wrap gap-1 mt-1.5">
                                                    <span v-if="teacher.is_regular_teacher" class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-amber-50 text-amber-700 border border-amber-200">
                                                        Guru Mapel/Kelas
                                                    </span>
                                                    <span v-if="teacher.is_quran_teacher" class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                        Guru Al-Qur'an
                                                    </span>
                                                    <span v-if="teacher.is_quran_coordinator" class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-teal-50 text-teal-700 border border-teal-200">
                                                        Koordinator Al-Qur'an
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 font-mono font-bold text-gray-700">
                                        {{ teacher.nip || '-' }}
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="px-3 py-1 text-[10px] font-extrabold uppercase rounded-full border shadow-sm" 
                                              :class="teacher.gender === 'L' ? 'bg-blue-50 text-blue-600 border-blue-100' : 'bg-pink-50 text-pink-600 border-pink-100'">
                                            {{ teacher.gender === 'L' ? 'Laki-laki' : 'Perempuan' }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-xs font-semibold text-gray-600">
                                        {{ teacher.phone || '-' }}
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex justify-end gap-1.5">
                                            <Link :href="route('yayasan.teachers.show', teacher.id)" class="p-2 rounded-xl text-slate-600 bg-slate-50 hover:text-namira-teal hover:bg-teal-50 transition-colors border border-slate-200/80 hover:border-teal-200" title="Lihat Detail" :aria-label="`Lihat detail ${teacher.full_name}`">
                                                <EyeIcon class="w-4 h-4" />
                                            </Link>
                                            <button type="button" @click="openEditModal(teacher)" class="p-2 rounded-xl text-slate-600 bg-slate-50 hover:text-amber-700 hover:bg-amber-50 transition-colors border border-slate-200/80 hover:border-amber-200 cursor-pointer" title="Edit Data" :aria-label="`Edit ${teacher.full_name}`">
                                                <PencilSquareIcon class="w-4 h-4" />
                                            </button>
                                            <button type="button" @click="confirmDelete(teacher)" class="p-2 rounded-xl text-slate-600 bg-slate-50 hover:text-rose-700 hover:bg-rose-50 transition-colors border border-slate-200/80 hover:border-rose-200 cursor-pointer" title="Hapus Guru" :aria-label="`Hapus ${teacher.full_name}`">
                                                <TrashIcon class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <Pagination :links="teachers.links || teachers" class="p-6 border-t border-gray-100 bg-white/50" />
                </div>
            </div>
            <!-- END DESKTOP VIEW -->
        </div>

        <!-- Create/Edit Modal (Premium Glassmorphism) -->
        <Teleport to="body">
            <div v-if="showModal" class="fixed inset-0 z-[100] overflow-y-auto">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" @click="closeModal"></div>
                <div class="flex min-h-full items-center justify-center p-4">
                    <div class="relative bg-white rounded-3xl shadow-2xl max-w-2xl w-full p-8 border border-gray-100 overflow-hidden transform transition-all scale-100">
                         <!-- Decorative Shape -->
                        <div class="absolute top-0 right-0 w-40 h-40 bg-gradient-to-br from-namira-teal/10 to-blue-50 rounded-bl-full -mr-10 -mt-10 pointer-events-none"></div>

                        <h3 class="text-2xl font-bold text-gray-900 mb-8 pb-4 border-b border-gray-100 relative z-10 flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-namira-teal/10 flex items-center justify-center text-namira-teal">
                                <PencilSquareIcon v-if="isEditing" class="w-6 h-6" />
                                <PlusIcon v-else class="w-6 h-6" />
                            </div>
                            {{ isEditing ? 'Edit Data Guru' : 'Registrasi Guru Baru' }}
                        </h3>

                        <form @submit.prevent="submit" class="grid grid-cols-1 md:grid-cols-2 gap-6 relative z-10">
                            <!-- Option 1: Pick from Existing User -->
                            <div v-if="!isEditing" class="md:col-span-2 p-4 bg-teal-50/70 border border-teal-100/80 rounded-2xl shadow-sm">
                                <InputLabel value="Pilih Akun User Terdaftar (Opsional)" class="text-xs font-bold text-teal-800 uppercase tracking-wider mb-2" />
                                <select v-model="form.user_id" @change="onSelectUser" :disabled="isLoadingAvailableUsers" class="w-full h-11 px-3 text-sm border-teal-200 rounded-xl focus:ring-namira-teal focus:border-namira-teal bg-white font-medium text-gray-800 shadow-sm transition-all">
                                    <option value="">{{ isLoadingAvailableUsers ? 'Memuat daftar akun user...' : '-- Buat Akun Baru dari Awal --' }}</option>
                                    <option v-for="u in (availableUsers || [])" :key="u.id" :value="u.id">
                                        {{ u.name }} ({{ u.email }})
                                    </option>
                                </select>
                                <p class="text-xs text-teal-600 mt-2 font-medium">
                                    {{ form.user_id ? '✓ Akun user terdaftar dipilih. Nama & email otomatis terisi.' : 'Pilih akun terdaftar di Manajemen Pengguna untuk langsung menarik datanya, atau pilih buat akun baru dari awal.' }}
                                </p>
                            </div>

                            <!-- Photo Upload -->
                           <div class="md:col-span-2 flex justify-center mb-4">
                                <div class="relative group cursor-pointer text-center">
                                    <div class="w-32 h-32 mx-auto rounded-full bg-gray-50 border-4 border-white shadow-lg flex items-center justify-center overflow-hidden hover:border-namira-teal transition-all group-hover:shadow-xl relative">
                                        <template v-if="photoPreview">
                                            <img :src="photoPreview" class="w-full h-full object-cover">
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
                                            <CameraIcon class="w-10 h-10 mb-1" />
                                            <span class="text-[10px] font-bold uppercase tracking-wide">Upload Foto</span>
                                        </div>
                                    </div>
                                    <div class="absolute inset-0 bg-black/40 rounded-full flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                                        <span class="text-white text-xs font-bold">{{ isCompressing ? 'Mengompres...' : 'Ubah Foto' }}</span>
                                    </div>
                                    <input type="file" @change="handlePhotoUpload" :disabled="isCompressing" class="absolute inset-0 opacity-0 cursor-pointer w-32 mx-auto h-32" accept="image/*">
                                    <div class="text-xs text-red-500 mt-2 font-bold" v-if="form.errors.photo">{{ form.errors.photo }}</div>
                                </div>
                           </div>

                            <div class="md:col-span-2">
                                <InputLabel for="full_name" value="Nama Lengkap *" class="text-sm font-bold text-gray-700" />
                                <TextInput id="full_name" v-model="form.full_name" class="w-full mt-1.5 h-12 px-4 text-base border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50" required placeholder="Contoh: Budi Santoso, S.Pd" />
                                <InputError :message="form.errors.full_name" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="nip" value="NIP / NUPTK" class="text-sm font-bold text-gray-700" />
                                <TextInput id="nip" v-model="form.nip" class="w-full mt-1.5 h-12 px-4 text-base border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50" placeholder="Nomor Induk Pegawai" />
                                <InputError :message="form.errors.nip" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="gender" value="Jenis Kelamin *" class="text-sm font-bold text-gray-700" />
                                <select id="gender" v-model="form.gender" class="w-full mt-1.5 h-12 px-4 text-base border-gray-200 rounded-xl focus:ring-namira-teal focus:border-namira-teal text-gray-700 bg-gray-50/50">
                                    <option value="L">Laki-laki</option>
                                    <option value="P">Perempuan</option>
                                </select>
                                <InputError :message="form.errors.gender" class="mt-1" />
                            </div>

                             <div class="md:col-span-2">
                                <InputLabel for="phone" value="Nomor HP / WA" class="text-sm font-bold text-gray-700" />
                                <div class="relative mt-1.5">
                                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                        <span class="text-gray-500 text-base font-bold">+62</span>
                                    </div>
                                    <TextInput id="phone" v-model="form.phone" class="w-full h-12 pl-14 pr-4 text-base border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50/50" placeholder="812-3456-7890" />
                                </div>
                                <InputError :message="form.errors.phone" class="mt-1" />
                            </div>

                            <div class="md:col-span-2 border-t border-gray-100 pt-5">
                                <InputLabel value="Label & Peran Pengajar *" class="text-sm font-bold text-gray-700 mb-2" />
                                <p class="text-xs text-gray-500 mb-3">Centang satu atau lebih sesuai penugasan. Guru biasa bisa merangkap Guru Al-Qur'an, atau hanya centang Guru Al-Qur'an untuk pengajar Al-Qur'an khusus.</p>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                    <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-all" :class="form.is_regular_teacher ? 'bg-amber-50/70 border-amber-300' : 'bg-gray-50/60 border-gray-200 hover:bg-gray-50'">
                                        <input type="checkbox" v-model="form.is_regular_teacher" class="mt-0.5 rounded border-gray-300 text-amber-600 focus:ring-amber-500">
                                        <div>
                                            <div class="text-xs font-extrabold text-gray-800">Guru Mapel / Kelas</div>
                                            <div class="text-[10px] text-gray-500 leading-tight mt-0.5">Mengajar mapel akademik &amp; jadwal umum</div>
                                        </div>
                                    </label>
                                    <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-all" :class="form.is_quran_teacher ? 'bg-emerald-50/70 border-emerald-300' : 'bg-gray-50/60 border-gray-200 hover:bg-gray-50'">
                                        <input type="checkbox" v-model="form.is_quran_teacher" class="mt-0.5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                                        <div>
                                            <div class="text-xs font-extrabold text-emerald-900">Guru Al-Qur'an</div>
                                            <div class="text-[10px] text-emerald-700/80 leading-tight mt-0.5">Pengampu kelompok Ummi &amp; isi nilai rapor</div>
                                        </div>
                                    </label>
                                    <label class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-all" :class="form.is_quran_coordinator ? 'bg-teal-50/70 border-teal-300' : 'bg-gray-50/60 border-gray-200 hover:bg-gray-50'">
                                        <input type="checkbox" v-model="form.is_quran_coordinator" class="mt-0.5 rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                                        <div>
                                            <div class="text-xs font-extrabold text-teal-900">Koordinator Al-Qur'an</div>
                                            <div class="text-[10px] text-teal-700/80 leading-tight mt-0.5">Kepala TPQ, kelola sesi, rubrik &amp; cetak</div>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <div class="md:col-span-2 border-t border-gray-100 pt-5">
                                <InputLabel for="email" value="Email (Akun Login) *" class="text-sm font-bold text-gray-700" />
                                <TextInput id="email" v-model="form.email" type="email" class="w-full mt-1.5 h-12 px-4 text-base border-gray-200 focus:border-namira-teal focus:ring-namira-teal rounded-xl bg-gray-50" :disabled="isEditing" required placeholder="guru@namira.school" />
                                <p class="text-xs text-gray-400 mt-2 flex items-center gap-1" v-if="!isEditing">
                                    <InformationCircleIcon class="w-4 h-4" />
                                    Password default akan menggunakan NIP atau 'guru123'
                                </p>
                                <InputError :message="form.errors.email" class="mt-1" />
                            </div>

                            <div class="md:col-span-2 flex justify-end gap-3 pt-6 border-t border-gray-50">
                                <button type="button" @click="closeModal" class="px-6 py-2.5 text-gray-500 font-bold hover:bg-gray-50 rounded-xl transition-colors">Batal</button>
                                <PrimaryButton :disabled="form.processing || isCompressing" class="rounded-xl px-8 shadow-lg shadow-namira-teal/20">{{ isEditing ? 'Simpan Perubahan' : 'Registrasi Guru' }}</PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Delete Modal (Premium) -->
        <Teleport to="body">
            <div v-if="showDeleteConfirm" class="fixed inset-0 z-[100] overflow-y-auto">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" @click="showDeleteConfirm = false"></div>
                <div class="flex min-h-full items-center justify-center p-4">
                    <div class="relative bg-white rounded-3xl shadow-2xl max-w-sm w-full p-8 text-center border border-gray-100 transform transition-all scale-100">
                         <div class="mx-auto flex h-20 w-20 flex-shrink-0 items-center justify-center rounded-full bg-red-50 mb-6 animate-pulse">
                             <ExclamationTriangleIcon class="h-10 w-10 text-red-600" />
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-3">Hapus Data Guru?</h3>
                        <p class="text-gray-500 mb-8 leading-relaxed">Guru <span class="font-bold text-gray-800">"{{ itemToDelete?.full_name }}"</span> akan dihapus permanen. Tindakan ini tidak dapat dibatalkan.</p>
                        <div class="flex justify-center gap-3">
                            <button type="button" @click="showDeleteConfirm = false" :disabled="deleteForm.processing" class="px-5 py-2.5 bg-white border border-gray-200 rounded-xl font-bold text-gray-600 hover:bg-gray-50 transition-colors disabled:opacity-50">Batal</button>
                            <button type="button" @click="deleteItem" :disabled="deleteForm.processing" class="px-6 py-2.5 bg-red-600 text-white rounded-xl font-bold hover:bg-red-700 shadow-lg shadow-red-500/30 transition-all hover:scale-105 disabled:opacity-60 disabled:pointer-events-none flex items-center justify-center gap-2 min-w-[150px]">
                                <span v-if="deleteForm.processing" class="inline-flex items-center gap-2">
                                    <svg class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                    Menghapus...
                                </span>
                                <span v-else>Hapus Permanen</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
