<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

defineOptions({ layout: AuthenticatedLayout });
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { useMediaQuery } from '@vueuse/core';

const isDesktop = useMediaQuery('(min-width: 768px)');
import { 
    MagnifyingGlassIcon, ChevronDownIcon, ArrowPathIcon, PlusIcon,
    ExclamationTriangleIcon, UserIcon, EnvelopeIcon, PencilSquareIcon, TrashIcon,
    KeyIcon, LockClosedIcon, XMarkIcon, BuildingOfficeIcon
} from '@heroicons/vue/24/outline';
import debounce from 'lodash/debounce';
import Pagination from '@/Components/Pagination.vue';
import InputLabel from '@/Components/InputLabel.vue';

const props = defineProps({
    users: Object,
    units: Array,
    roles: Array,
    filters: Object,
});

// Filter State
const searchQuery = ref(props.filters?.search || '');
const roleFilter = ref(props.filters?.role || '');
const unitFilter = ref(props.filters?.unit_id ? String(props.filters.unit_id) : '');

// Debounced Search & Filter
const performSearch = debounce(() => {
    router.get(route('yayasan.users.index'), { 
        search: searchQuery.value?.trim() || undefined,
        role: roleFilter.value || undefined,
        unit_id: unitFilter.value || undefined,
        page: 1,
    }, { 
        preserveState: true, 
        preserveScroll: true,
        replace: true 
    });
}, 300);

// Watchers for user input
watch(searchQuery, performSearch);
watch(roleFilter, performSearch);
watch(unitFilter, performSearch);

// Sync filters when props change
watch(() => props.filters, (newFilters) => {
    if (newFilters) {
        const s = newFilters.search || '';
        const r = newFilters.role || '';
        const u = newFilters.unit_id ? String(newFilters.unit_id) : '';
        if (searchQuery.value !== s) searchQuery.value = s;
        if (roleFilter.value !== r) roleFilter.value = r;
        if (unitFilter.value !== u) unitFilter.value = u;
    }
});

// Reset Filters
const resetFilters = () => {
    searchQuery.value = '';
    roleFilter.value = '';
    unitFilter.value = '';
    router.get(route('yayasan.users.index'), {}, { 
        preserveState: true, 
        preserveScroll: true,
        replace: true 
    });
};

// Role Badges & Formatter
const getRoleBadgeStyle = (role) => {
    const map = {
        'super_admin_yayasan': 'bg-purple-100 text-purple-800 border-purple-200',
        'admin_yayasan': 'bg-indigo-100 text-indigo-800 border-indigo-200',
        'pembina_yayasan': 'bg-violet-100 text-violet-800 border-violet-200',
        'pengawas_yayasan': 'bg-fuchsia-100 text-fuchsia-800 border-fuchsia-200',
        'staff_yayasan': 'bg-slate-100 text-slate-800 border-slate-200',
        'humas_yayasan': 'bg-pink-100 text-pink-800 border-pink-200',
        'kepala_sekolah': 'bg-teal-100 text-teal-800 border-teal-200',
        'admin_unit': 'bg-blue-100 text-blue-800 border-blue-200',
        'koordinator_kurikulum': 'bg-sky-100 text-sky-800 border-sky-200',
        'koordinator_sarpar': 'bg-cyan-100 text-cyan-800 border-cyan-200',
        'koordinator_kesiswaan': 'bg-rose-100 text-rose-800 border-rose-200',
        'bk': 'bg-pink-100 text-pink-800 border-pink-200',
        'staff_unit': 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'teacher': 'bg-amber-100 text-amber-800 border-amber-200',
        'guru_alquran': 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'koordinator_alquran': 'bg-teal-100 text-teal-800 border-teal-200',
        'siswa': 'bg-green-100 text-green-800 border-green-200',
        'orang_tua': 'bg-orange-100 text-orange-800 border-orange-200',
        'pelatih_ekskul': 'bg-lime-100 text-lime-800 border-lime-200',
        'wali_kelas': 'bg-yellow-100 text-yellow-800 border-yellow-200',
        'finance': 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'humas_unit': 'bg-teal-100 text-teal-800 border-teal-200',
        'staff_admin_keuangan': 'bg-emerald-100 text-emerald-800 border-emerald-200',
    };
    return map[role] || 'bg-gray-100 text-gray-700 border-gray-200';
};

const formatRoleName = (role) => {
    const names = {
        'super_admin_yayasan': 'Super Admin',
        'admin_yayasan': 'Admin Yayasan',
        'pembina_yayasan': 'Pembina Yayasan',
        'pengawas_yayasan': 'Pengawas Yayasan',
        'staff_yayasan': 'Staf Yayasan',
        'humas_yayasan': 'Humas Yayasan',
        'kepala_sekolah': 'Kepala Sekolah',
        'admin_unit': 'Admin Unit',
        'koordinator_kurikulum': 'Koordinator Kurikulum',
        'koordinator_sarpar': 'Koordinator Sarpras',
        'koordinator_kesiswaan': 'Koordinator Kesiswaan',
        'bk': 'Guru BK',
        'staff_unit': 'Staf Unit',
        'teacher': 'Guru',
        'guru_alquran': 'Guru Al-Qur\'an',
        'koordinator_alquran': 'Koordinator Al-Qur\'an',
        'siswa': 'Siswa',
        'orang_tua': 'Orang Tua / Wali',
        'panitia_spmb': 'Panitia SPMB',
        'pelatih_ekskul': 'Pelatih Ekskul',
        'wali_kelas': 'Wali Kelas',
        'finance': 'Keuangan',
        'humas_unit': 'Humas Unit',
        'staff_admin_keuangan': 'Staf Admin Keuangan',
    };
    return names[role] || role.replace(/_/g, ' ').toUpperCase();
};

const globalRoleNames = [
    'super_admin_yayasan',
    'admin_yayasan',
    'pembina_yayasan',
    'pengawas_yayasan',
    'staff_yayasan',
    'humas_yayasan',
];

const isGlobalRoleUser = (user) => {
    return Array.isArray(user?.roles) && user.roles.some(r => globalRoleNames.includes(r));
};

// Modal State Delete
const showDeleteConfirm = ref(false);
const userIdToDelete = ref(null);
const userNameToDelete = ref('');
const deleteForm = useForm({});

const confirmDelete = (user) => {
    userIdToDelete.value = user.id;
    userNameToDelete.value = user.name;
    showDeleteConfirm.value = true;
};

const closeDeleteModal = () => {
    showDeleteConfirm.value = false;
    setTimeout(() => {
        userIdToDelete.value = null;
        userNameToDelete.value = '';
    }, 300);
};

const deleteUser = () => {
    if (!userIdToDelete.value) return;
    deleteForm.delete(route('yayasan.users.destroy', userIdToDelete.value), {
        preserveScroll: true,
        onSuccess: () => closeDeleteModal(),
        onError: () => closeDeleteModal()
    });
};

// Modal State Reset Password
const showResetPasswordModal = ref(false);
const selectedUserForReset = ref(null);
const resetForm = useForm({
    reset_mode: 'manual', // 'manual' or 'email'
    password: '',
    password_confirmation: '',
});

const openResetPasswordModal = (user) => {
    selectedUserForReset.value = user;
    resetForm.reset();
    resetForm.reset_mode = 'manual';
    showResetPasswordModal.value = true;
};

const closeResetPasswordModal = () => {
    showResetPasswordModal.value = false;
    setTimeout(() => {
        selectedUserForReset.value = null;
        resetForm.reset();
    }, 300);
};

const submitResetPassword = () => {
    if (!selectedUserForReset.value) return;
    resetForm.post(route('yayasan.users.reset-password', selectedUserForReset.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeResetPasswordModal();
        }
    });
};
</script>

<template>
    <Head title="Manajemen Pengguna" />

    <div>
        <header class="hidden md:block mb-8"><div class="flex items-center justify-between">
            <div class="flex flex-col gap-4">
                <div>
                    <h2 class="font-bold text-2xl bg-gradient-to-r from-gray-800 to-gray-600 bg-clip-text text-transparent dark:from-white dark:to-gray-400 leading-tight">
                        Manajemen Pengguna
                    </h2>
                    <p class="text-sm text-gray-500 mt-1">Sistem kontrol akun & hak akses terpusat Sekolah Namira.</p>
                </div>
            </div>
        </div></header>

        <div class="py-2 md:py-6 max-w-7xl mx-auto space-y-3 md:space-y-6 pb-20">

            <!-- 📱 MOBILE PWA ULTRA-COMPACT VIEW (block md:hidden) -->
            <div v-if="!isDesktop" class="space-y-2.5">
                <!-- 1. Compact Header + Inline Stats + Button Tambah -->
                <div class="flex items-center justify-between gap-2 bg-white px-3 py-2.5 rounded-xl border border-slate-200 shadow-2xs">
                    <div class="flex items-center gap-2 min-w-0">
                        <div class="w-7 h-7 rounded-lg bg-teal-50 text-teal-700 flex items-center justify-center shrink-0 border border-teal-200">
                            <UserIcon class="w-4 h-4 stroke-[2.2]" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <h1 class="text-xs font-black text-slate-900 tracking-tight truncate">Manajemen User</h1>
                                <span class="px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[9px] font-black">
                                    {{ users.total || users.data.length }}
                                </span>
                                <span class="px-1.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[9px] font-extrabold">
                                    {{ users.data.filter(u => u.is_active).length }} Aktif
                                </span>
                            </div>
                            <p class="text-[10px] text-slate-400 truncate leading-none mt-0.5">
                                Kontrol akun, role & unit akses
                            </p>
                        </div>
                    </div>

                    <Link
                        :href="route('yayasan.users.create')"
                        class="shrink-0 px-2.5 py-1.5 bg-teal-600 hover:bg-teal-500 text-white font-extrabold text-[10px] rounded-lg shadow-2xs flex items-center gap-1 active:scale-95 transition"
                    >
                        <PlusIcon class="w-3.5 h-3.5 stroke-[2.5]" />
                        <span>Tambah</span>
                    </Link>
                </div>

                <!-- 2. Compact Search & 2-Column Filters Toolbar -->
                <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-2xs space-y-1.5">
                    <div class="relative">
                        <MagnifyingGlassIcon class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari nama, email, NIP, NIS..."
                            class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-[11px] font-semibold focus:ring-teal-500 focus:border-teal-500"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-1.5">
                        <select v-model="roleFilter" class="w-full min-w-0 truncate bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1.5 text-[11px] font-semibold text-slate-700 focus:ring-teal-500 focus:border-teal-500">
                            <option value="">Semua Role</option>
                            <option v-for="r in roles" :key="r" :value="r">{{ formatRoleName(r) }}</option>
                        </select>
                        <select v-model="unitFilter" class="w-full min-w-0 truncate bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1.5 text-[11px] font-semibold text-slate-700 focus:ring-teal-500 focus:border-teal-500">
                            <option value="">Semua Unit</option>
                            <option v-for="u in units" :key="u.id" :value="String(u.id)">{{ u.name }}</option>
                        </select>
                    </div>
                </div>

                <!-- 3. High-Density Micro-Cards List -->
                <div class="space-y-2">
                    <div v-if="users.data.length === 0" class="bg-white rounded-xl p-4 text-center text-slate-400 border border-slate-200">
                        <UserIcon class="w-8 h-8 mx-auto mb-1.5 opacity-50 text-slate-400" />
                        <p class="font-bold text-xs text-slate-800">Tidak ada pengguna ditemukan</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Ubah kata kunci pencarian atau sesuaikan filter role & unit.</p>
                        <button 
                            v-if="searchQuery || roleFilter || unitFilter"
                            @click="resetFilters" 
                            class="mt-2 inline-flex items-center gap-1 px-2.5 py-1 bg-teal-50 text-teal-700 text-[10px] font-bold rounded-lg border border-teal-200 hover:bg-teal-100 transition"
                        >
                            <ArrowPathIcon class="w-3 h-3" />
                            <span>Reset Filter</span>
                        </button>
                    </div>

                    <div v-for="user in users.data" :key="user.id" class="bg-white rounded-xl p-2.5 border border-slate-200/90 shadow-2xs space-y-1.5">
                        <!-- Baris 1: Avatar Kecil + Nama & Email + Status Badge -->
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0 flex-1">
                                <img v-if="user.profile_photo_url && !user.profile_photo_url.includes('ui-avatars.com')" :src="user.profile_photo_url" class="w-8 h-8 rounded-lg object-cover shrink-0 border border-slate-200" />
                                <div v-else class="w-8 h-8 rounded-lg bg-gradient-to-br from-teal-600 to-slate-800 text-white font-black text-xs flex items-center justify-center shrink-0">
                                    {{ user.name.charAt(0).toUpperCase() }}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h4 class="font-extrabold text-slate-900 text-xs leading-tight truncate">{{ user.name }}</h4>
                                    <p class="text-[10px] text-slate-500 flex items-center gap-1 truncate mt-0.5 leading-none">
                                        <EnvelopeIcon class="w-3 h-3 shrink-0 text-slate-400" />
                                        <span class="truncate">{{ user.email }}</span>
                                    </p>
                                </div>
                            </div>
                            <span :class="['shrink-0 px-1.5 py-0.5 text-[8px] font-extrabold rounded uppercase tracking-wider leading-none', user.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500']">
                                {{ user.is_active ? 'Aktif' : 'Unverified' }}
                            </span>
                        </div>

                        <!-- Baris 2: Role + Unit di Kiri & 1 Baris Tombol Aksi di Kanan -->
                        <div class="flex items-center justify-between gap-1.5 pt-1.5 border-t border-slate-100">
                            <div class="min-w-0 flex-1 flex flex-wrap items-center gap-1">
                                <span
                                    v-for="role in user.roles"
                                    :key="role"
                                    :class="['px-1.5 py-0.5 rounded text-[8px] font-bold border leading-none', getRoleBadgeStyle(role)]"
                                >
                                    {{ formatRoleName(role) }}
                                </span>
                                <span v-if="user.units.length > 0" class="text-[9px] text-slate-500 font-bold truncate">
                                    📍 {{ user.units.join(', ') }}
                                </span>
                                <span v-else-if="isGlobalRoleUser(user)" class="text-[9px] text-teal-600 font-bold">
                                    🌐 Global
                                </span>
                                <span v-else class="text-[9px] text-slate-400 font-semibold">
                                    Tanpa Unit
                                </span>
                            </div>

                            <!-- Actions Mobile (1 Baris Kompak) -->
                            <div class="flex items-center gap-1 shrink-0">
                                <button 
                                    @click="openResetPasswordModal(user)" 
                                    title="Reset Password"
                                    class="h-7 px-2 bg-amber-50 text-amber-700 border border-amber-200 rounded-lg text-[10px] font-bold inline-flex items-center gap-1"
                                >
                                    <KeyIcon class="w-3 h-3" />
                                    <span>Pass</span>
                                </button>
                                <Link 
                                    :href="route('yayasan.users.edit', user.id)" 
                                    title="Edit User"
                                    class="h-7 px-2 bg-slate-100 text-slate-700 border border-slate-200 rounded-lg text-[10px] font-bold inline-flex items-center gap-1"
                                >
                                    <PencilSquareIcon class="w-3 h-3" />
                                    <span>Edit</span>
                                </Link>
                                <button 
                                    @click="confirmDelete(user)" 
                                    title="Hapus User"
                                    class="w-7 h-7 text-rose-600 bg-rose-50 border border-rose-200 rounded-lg flex items-center justify-center"
                                >
                                    <TrashIcon class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Mobile Pagination -->
                    <div v-if="users.links && users.links.length > 3" class="pt-1 pb-1 flex justify-center">
                        <Pagination :links="users.links" />
                    </div>
                </div>
            </div>
            <!-- END MOBILE VIEW -->

            <!-- 🖥️ DESKTOP VIEW (hidden md:block) -->
            <div v-else class="space-y-6">
                <!-- Toolbar: Filters & Actions -->
                <div class="flex flex-col md:flex-row items-center gap-4">
                    <!-- Search Bar -->
                    <div class="relative group flex-1 w-full">
                        <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-gray-400 group-focus-within:text-namira-teal transition-colors">
                            <MagnifyingGlassIcon class="w-5 h-5" />
                        </div>
                        <input 
                            v-model="searchQuery"
                            type="text" 
                            placeholder="Cari pengguna berdasarkan nama, email, NIP, atau NIS..." 
                            class="pl-10 pr-4 py-2.5 w-full bg-white/50 backdrop-blur-sm border-white/50 rounded-2xl text-sm focus:border-namira-teal focus:ring focus:ring-namira-teal/20 transition-all shadow-sm hover:shadow-md h-[46px]"
                        >
                    </div>

                    <!-- Role Filter -->
                    <div class="relative w-full md:w-56">
                        <select v-model="roleFilter" class="appearance-none w-full pl-4 pr-10 py-2.5 bg-white/50 backdrop-blur-sm border-white/50 rounded-2xl text-sm focus:border-namira-teal focus:ring focus:ring-namira-teal/20 transition-all shadow-sm hover:shadow-md cursor-pointer h-[46px]">
                            <option value="">Semua Role</option>
                            <option v-for="role in roles" :key="role" :value="role">{{ formatRoleName(role) }}</option>
                        </select>
                        <div class="absolute inset-y-0 right-0 flex items-center px-3 pointer-events-none text-gray-500">
                            <ChevronDownIcon class="h-4 w-4" />
                        </div>
                    </div>

                    <!-- Unit Filter -->
                    <div class="relative w-full md:w-52">
                        <select v-model="unitFilter" class="appearance-none w-full pl-4 pr-10 py-2.5 bg-white/50 backdrop-blur-sm border-white/50 rounded-2xl text-sm focus:border-namira-teal focus:ring focus:ring-namira-teal/20 transition-all shadow-sm hover:shadow-md cursor-pointer h-[46px]">
                            <option value="">Semua Unit</option>
                            <option v-for="unit in units" :key="unit.id" :value="String(unit.id)">{{ unit.name }}</option>
                        </select>
                        <div class="absolute inset-y-0 right-0 flex items-center px-3 pointer-events-none text-gray-500">
                            <ChevronDownIcon class="h-4 w-4" />
                        </div>
                    </div>
                    
                    <!-- Reset Button -->
                    <button 
                        v-if="searchQuery || roleFilter || unitFilter"
                        @click="resetFilters"
                        class="px-4 py-2.5 bg-white/50 text-gray-500 hover:text-gray-700 rounded-2xl border border-white/50 hover:bg-white hover:shadow-sm transition-all h-[46px] flex items-center justify-center"
                        title="Reset Filter"
                    >
                        <ArrowPathIcon class="w-5 h-5" />
                    </button>

                    <!-- Add User Button -->
                    <Link :href="route('yayasan.users.create')" class="px-6 py-2.5 bg-namira-teal text-white rounded-2xl font-bold shadow-lg shadow-namira-teal/30 hover:bg-teal-600 hover:-translate-y-0.5 transition-all duration-300 flex items-center gap-2 active:scale-95 h-[46px] whitespace-nowrap">
                        <PlusIcon class="w-5 h-5" />
                        <span>Tambah User</span>
                    </Link>
                </div>

                <!-- Data Card Desktop -->
                <div class="bg-white/80 backdrop-blur-xl rounded-3xl shadow-sm border border-white/50 overflow-hidden flex flex-col min-h-[500px]">
                    <div class="overflow-x-auto flex-1">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-white/50 border-b border-gray-100 text-xs uppercase text-gray-500 font-extrabold tracking-wider">
                                    <th class="p-6 sticky left-0 bg-white/50 backdrop-blur-sm z-10">Profil Pengguna</th>
                                    <th class="p-6">Role & Peran</th>
                                    <th class="p-6">Unit Penugasan</th>
                                    <th class="p-6 text-right sticky right-0 bg-white/50 backdrop-blur-sm z-10">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                <tr v-if="users.data.length === 0" class="bg-transparent">
                                    <td colspan="4" class="p-12 text-center">
                                        <div class="flex flex-col items-center justify-center text-gray-400">
                                            <UserIcon class="w-16 h-16 mb-4 opacity-50 text-slate-400" />
                                            <h3 class="text-lg font-bold text-gray-900">Tidak ada user ditemukan.</h3>
                                            <p class="text-sm text-gray-500 mt-1">Coba ubah kata kunci atau sesuaikan filter role & unit.</p>
                                            <button 
                                                v-if="searchQuery || roleFilter || unitFilter"
                                                @click="resetFilters"
                                                class="mt-4 inline-flex items-center gap-2 px-4 py-2 bg-teal-50 text-teal-700 text-xs font-bold rounded-xl border border-teal-200 hover:bg-teal-100 transition shadow-sm"
                                            >
                                                <ArrowPathIcon class="w-4 h-4" />
                                                <span>Reset Filter</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-for="user in users.data" :key="user.id" class="hover:bg-teal-50/30 transition-colors group">
                                    <td class="p-6 sticky left-0 bg-white/80 group-hover:bg-teal-50/30 transition-colors z-10 backdrop-blur-sm">
                                        <div class="flex items-center gap-4">
                                            <div class="relative">
                                                <img v-if="user.profile_photo_url && !user.profile_photo_url.includes('ui-avatars.com')" :src="user.profile_photo_url" class="w-12 h-12 rounded-2xl object-cover shadow-md" />
                                                <div v-else class="w-12 h-12 rounded-2xl bg-gradient-to-br from-namira-teal to-teal-600 flex items-center justify-center text-white font-bold text-xl shadow-lg shadow-namira-teal/20">
                                                    {{ user.name.charAt(0).toUpperCase() }}
                                                </div>
                                                <div 
                                                    class="absolute -bottom-1 -right-1 w-4 h-4 border-2 border-white rounded-full"
                                                    :class="user.is_active ? 'bg-green-500' : 'bg-gray-300'"
                                                    :title="user.is_active ? 'Aktif' : 'Belum Verifikasi'"
                                                ></div>
                                            </div>
                                            <div>
                                                <div class="font-bold text-gray-900 text-base mb-0.5">{{ user.name }}</div>
                                                <div class="flex items-center gap-1.5 text-xs text-gray-500">
                                                    <EnvelopeIcon class="w-3.5 h-3.5 opacity-70" />
                                                    {{ user.email }}
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="p-6 align-middle">
                                        <div class="flex flex-wrap gap-1.5">
                                             <span 
                                                v-for="role in user.roles" 
                                                :key="role" 
                                                :class="['px-3 py-1 rounded-full text-[10px] font-extrabold uppercase tracking-wide border shadow-sm', getRoleBadgeStyle(role)]"
                                             >
                                                {{ formatRoleName(role) }}
                                             </span>
                                        </div>
                                    </td>
                                    <td class="p-6 align-middle">
                                        <template v-if="user.unit_roles && user.unit_roles.length > 1">
                                            <div class="flex flex-col gap-1.5">
                                                <span
                                                    v-for="ur in user.unit_roles"
                                                    :key="ur.unit_id"
                                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-teal-50/70 text-teal-900 text-xs font-bold border border-teal-200/80 shadow-2xs w-fit"
                                                >
                                                    <BuildingOfficeIcon class="h-3.5 w-3.5 text-namira-teal shrink-0" />
                                                    <span>{{ ur.unit_name }}</span>
                                                    <span class="text-[10px] font-extrabold text-teal-700 bg-white/90 px-1.5 py-0.5 rounded border border-teal-200/70">
                                                        {{ ur.roles.map(formatRoleName).join(', ') }}
                                                    </span>
                                                </span>
                                            </div>
                                        </template>
                                        <template v-else-if="user.units.length > 0">
                                            <div class="flex flex-wrap gap-2">
                                                 <span v-for="unit in user.units" :key="unit" class="inline-flex items-center px-2.5 py-1 rounded-lg bg-white text-gray-600 text-xs font-bold border border-gray-200 shadow-sm">
                                                    <BuildingOfficeIcon class="mr-1.5 h-3 w-3 text-namira-teal" />
                                                    {{ unit }}
                                                 </span>
                                            </div>
                                        </template>
                                        <span v-else-if="isGlobalRoleUser(user)" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-teal-50 text-teal-700 text-xs font-bold border border-teal-200">
                                            🌐 Akses Global Yayasan
                                        </span>
                                        <span v-else class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-100 text-slate-600 text-xs font-bold border border-slate-200">
                                            Belum Terkait Unit
                                        </span>
                                    </td>
                                    <td class="p-6 text-right sticky right-0 bg-white/80 group-hover:bg-teal-50/30 transition-colors z-10 align-middle backdrop-blur-sm">
                                        <div class="flex justify-end gap-1.5 opacity-80 group-hover:opacity-100 transition-opacity">
                                            <button
                                                type="button"
                                                @click="openResetPasswordModal(user)"
                                                class="p-2.5 text-amber-600 hover:bg-amber-50 rounded-xl transition-all duration-200 border border-transparent hover:border-amber-200 hover:shadow-sm"
                                                title="Reset Password Pengguna"
                                            >
                                                <KeyIcon class="w-5 h-5" />
                                            </button>
                                            <Link 
                                                :href="route('yayasan.users.edit', user.id)" 
                                                class="p-2.5 text-gray-400 hover:text-namira-teal hover:bg-teal-50 rounded-xl transition-all duration-200 border border-transparent hover:border-teal-100 hover:shadow-sm" 
                                                title="Edit User"
                                            >
                                                <PencilSquareIcon class="w-5 h-5" />
                                            </Link>
                                            <button 
                                                type="button" 
                                                @click="confirmDelete(user)" 
                                                class="p-2.5 text-gray-400 hover:text-red-500 hover:bg-red-50 rounded-xl transition-all duration-200 border border-transparent hover:border-red-100 hover:shadow-sm cursor-pointer" 
                                                title="Hapus User"
                                            >
                                                <TrashIcon class="w-5 h-5 pointer-events-none" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <div class="p-6 border-t border-gray-100 bg-white/50 backdrop-blur-sm flex justify-center">
                        <Pagination :links="users.links" />
                    </div>
                </div>
            </div>
            <!-- END DESKTOP VIEW -->
        </div>

        <!-- 🔑 Reset Password Modal -->
        <Teleport to="body">
            <div v-if="showResetPasswordModal" class="fixed inset-0 z-[100] overflow-y-auto">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" @click="closeResetPasswordModal"></div>
                <div class="flex min-h-full items-center justify-center p-4">
                    <div class="relative bg-white rounded-3xl shadow-2xl max-w-md w-full p-6 border border-gray-100">
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center font-bold">
                                    <KeyIcon class="w-5 h-5" />
                                </div>
                                <div>
                                    <h3 class="text-lg font-bold text-gray-900">Reset Password Pengguna</h3>
                                    <p class="text-xs text-gray-500">{{ selectedUserForReset?.name }} ({{ selectedUserForReset?.email }})</p>
                                </div>
                            </div>
                            <button @click="closeResetPasswordModal" class="text-gray-400 hover:text-gray-600"><XMarkIcon class="w-6 h-6" /></button>
                        </div>

                        <form @submit.prevent="submitResetPassword" class="space-y-4">
                            <div>
                                <InputLabel value="Metode Reset Password *" class="text-xs font-bold text-gray-700" />
                                <div class="grid grid-cols-2 gap-2 mt-1">
                                    <button
                                        type="button"
                                        @click="resetForm.reset_mode = 'manual'"
                                        :class="['py-2.5 px-3 rounded-xl border text-xs font-bold transition-all text-center', resetForm.reset_mode === 'manual' ? 'bg-amber-50 border-amber-400 text-amber-800' : 'bg-slate-50 border-slate-200 text-slate-600']"
                                    >
                                        🔑 Set Password Baru (Manual)
                                    </button>
                                    <button
                                        type="button"
                                        @click="resetForm.reset_mode = 'email'"
                                        :class="['py-2.5 px-3 rounded-xl border text-xs font-bold transition-all text-center', resetForm.reset_mode === 'email' ? 'bg-amber-50 border-amber-400 text-amber-800' : 'bg-slate-50 border-slate-200 text-slate-600']"
                                    >
                                        📧 Kirim Email Password Acak
                                    </button>
                                </div>
                            </div>

                            <!-- Manual Password Fields -->
                            <div v-if="resetForm.reset_mode === 'manual'" class="space-y-3 pt-2">
                                <div>
                                    <InputLabel value="Password Baru (min 8 karakter) *" class="text-xs font-bold text-gray-700" />
                                    <input
                                        v-model="resetForm.password"
                                        type="password"
                                        required
                                        placeholder="Masukkan password baru..."
                                        class="w-full mt-1 h-11 px-3 border-gray-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Konfirmasi Password Baru *" class="text-xs font-bold text-gray-700" />
                                    <input
                                        v-model="resetForm.password_confirmation"
                                        type="password"
                                        required
                                        placeholder="Ulangi password baru..."
                                        class="w-full mt-1 h-11 px-3 border-gray-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                                    />
                                </div>
                            </div>

                            <div v-else class="p-3 bg-amber-50 rounded-xl border border-amber-200 text-xs text-amber-800 leading-relaxed">
                                System akan membuat password acak baru secara otomatis dan mengirimkannya langsung ke alamat email <strong>{{ selectedUserForReset?.email }}</strong>.
                            </div>

                            <div class="flex justify-end gap-3 pt-3 border-t border-slate-100">
                                <button type="button" @click="closeResetPasswordModal" class="px-4 py-2 text-slate-600 font-bold hover:bg-slate-100 rounded-xl text-sm">Batal</button>
                                <button type="submit" :disabled="resetForm.processing" class="px-5 py-2 bg-amber-500 hover:bg-amber-600 text-white font-bold rounded-xl text-sm shadow-lg shadow-amber-500/30">
                                    {{ resetForm.processing ? 'Mereset...' : 'Simpan & Reset Password' }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Delete Modal -->
        <Teleport to="body">
            <div v-if="showDeleteConfirm" class="fixed inset-0 z-[100] overflow-y-auto">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" @click="closeDeleteModal"></div>
                <div class="flex min-h-full items-center justify-center p-4">
                    <div class="relative bg-white rounded-3xl shadow-2xl max-w-sm w-full p-8 text-center border border-gray-100">
                         <div class="mx-auto flex h-20 w-20 flex-shrink-0 items-center justify-center rounded-full bg-red-50 mb-6 animate-pulse">
                            <ExclamationTriangleIcon class="h-10 w-10 text-red-600" />
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-3">Hapus Pengguna?</h3>
                        <p class="text-gray-500 mb-8 leading-relaxed">
                            Anda akan menghapus user: <br>
                            <span class="font-bold text-gray-900 text-lg block my-1">"{{ userNameToDelete }}"</span>
                            <span class="text-red-600 font-medium bg-red-50 px-2 py-0.5 rounded inline-block text-xs">Data yang dihapus tidak dapat dikembalikan.</span>
                        </p>
                        <div class="flex justify-center gap-4">
                            <button @click="closeDeleteModal" class="px-6 py-2.5 bg-white border border-gray-200 rounded-xl font-bold text-gray-600 hover:bg-gray-50 transition-colors">Batal</button>
                            <button @click="deleteUser" :disabled="deleteForm.processing" class="px-6 py-2.5 bg-red-600 text-white rounded-xl font-bold hover:bg-red-700 shadow-lg shadow-red-500/30 transition-all hover:scale-105 flex items-center gap-2">
                                <span v-if="deleteForm.processing" class="animate-spin h-4 w-4 border-2 border-white border-t-transparent rounded-full"></span>
                                {{ deleteForm.processing ? 'Memproses...' : 'Hapus Permanen' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
