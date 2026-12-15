<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

defineOptions({ layout: AuthenticatedLayout });
import { Head, useForm, router, Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { 
    MagnifyingGlassIcon, PlusIcon, PencilSquareIcon, TrashIcon, 
    ExclamationTriangleIcon,  InboxIcon, ArrowPathIcon
} from '@heroicons/vue/24/outline';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';

const props = defineProps({
    types: Object, // Paginator
    filters: Object,
});

// State
const searchQuery = ref(props.filters.search || '');
const showModal = ref(false);
const isEditing = ref(false);
const showDeleteConfirm = ref(false);
const itemToDelete = ref(null);
const isLoading = ref(false);

const form = useForm({
    id: null,
    name: '',
    amount: '',
    billing_cycle: 'monthly',
    is_active: true,
});

const deleteForm = useForm({});

// Debounce Utility
const debounce = (func, wait) => {
    let timeout;
    return (...args) => {
        clearTimeout(timeout);
        timeout = setTimeout(() => func.apply(this, args), wait);
    };
};

const performSearch = debounce((query) => {
    isLoading.value = true;
    router.get(route('yayasan.finance.types.index'), 
        { search: query }, 
        { 
            preserveState: true, 
            replace: true, 
            onFinish: () => isLoading.value = false 
        }
    );
}, 300);

watch(searchQuery, (q) => {
    performSearch(q);
});

const openCreateModal = () => {
    isEditing.value = false;
    form.reset();
    form.billing_cycle = 'monthly';
    form.is_active = true;
    showModal.value = true;
};

const openEditModal = (type) => {
    isEditing.value = true;
    form.id = type.id;
    form.name = type.name;
    form.amount = type.amount; // Ensure this is displayed correctly
    form.billing_cycle = type.billing_cycle;
    form.is_active = Boolean(type.is_active);
    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
    form.reset();
};

const submit = () => {
    if (isEditing.value) {
        form.put(route('yayasan.finance.types.update', form.id), {
            onSuccess: () => closeModal(),
        });
    } else {
        form.post(route('yayasan.finance.types.store'), {
            onSuccess: () => closeModal(),
        });
    }
};

const confirmDelete = (type) => {
    itemToDelete.value = type;
    showDeleteConfirm.value = true;
};

const closeDeleteModal = () => {
    showDeleteConfirm.value = false;
    itemToDelete.value = null;
};

const deleteItem = () => {
    if (!itemToDelete.value) return;
    deleteForm.delete(route('yayasan.finance.types.destroy', itemToDelete.value.id), {
        onSuccess: () => closeDeleteModal(),
    });
};

const formatCurrency = (value) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0
    }).format(value);
};

const cycleMap = {
    'monthly': 'Bulanan',
    'yearly': 'Tahunan',
    'once': 'Sekali Bayar'
};
</script>

<template>
    <Head title="Jenis Tagihan (Pos Bayar)" />

    <div>
        <header class="hidden md:block mb-8"><div class="flex items-center justify-between">
                <!-- Top Row: Title & Description -->
                <div>
                    <h2 class="font-bold text-2xl bg-gradient-to-r from-gray-800 to-gray-600 bg-clip-text text-transparent dark:from-white dark:to-gray-400 leading-tight">
                        Jenis Tagihan (Pos Bayar)
                    </h2>
                    <p class="text-sm text-gray-500 mt-1">
                        Total Data: <span class="font-bold text-namira-teal">{{ types.total }} Jenis</span>
                    </p>
                </div>
        </div></header>

        <div class="py-4 md:py-6 max-w-7xl mx-auto space-y-5 md:space-y-6">
            
            <!-- 📱 MOBILE PWA VIEW (block md:hidden) -->
            <div class="block md:hidden -mx-4 -mt-4 space-y-4">
                <!-- Header Gradient Card -->
                <div class="bg-gradient-to-br from-[#00695c] to-[#0f172a] px-4 pt-5 pb-6 text-white">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <p class="text-[10px] font-extrabold tracking-widest uppercase text-teal-300">Modul Keuangan</p>
                            <h1 class="text-xl font-black leading-tight">Jenis Tagihan (Pos Bayar)</h1>
                        </div>
                        <button 
                            @click="openCreateModal" 
                            class="px-3.5 py-2 bg-teal-500 hover:bg-teal-600 text-white font-extrabold text-xs rounded-xl shadow-lg flex items-center gap-1.5 active:scale-95 transition"
                        >
                            <PlusIcon class="w-4 h-4 stroke-[2.5]" />
                            <span>Tambah</span>
                        </button>
                    </div>

                    <div class="bg-white/10 backdrop-blur-sm border border-white/15 rounded-2xl p-3 text-center">
                        <p class="text-2xl font-black text-white leading-none">{{ types.total || 0 }}</p>
                        <p class="text-[9px] text-teal-200 font-bold mt-1 uppercase">Pos Biaya & Tarif Default</p>
                    </div>
                </div>

                <!-- Search Input -->
                <div class="px-4">
                    <div class="relative">
                        <MagnifyingGlassIcon v-if="!isLoading" class="w-4 h-4 absolute left-3 top-3.5 text-slate-400" />
                        <ArrowPathIcon v-else class="w-4 h-4 absolute left-3 top-3.5 animate-spin text-teal-600" />
                        <input 
                            v-model="searchQuery" 
                            type="text" 
                            placeholder="Cari Jenis Biaya..." 
                            class="w-full pl-9 pr-3 py-2.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold focus:ring-teal-500 focus:border-teal-500 shadow-sm"
                        />
                    </div>
                </div>

                <!-- Mobile Types Cards -->
                <div class="px-4 space-y-3">
                    <div v-if="types.data.length === 0" class="bg-white rounded-3xl p-8 text-center border border-slate-100 shadow-sm text-xs font-bold text-slate-400">
                        Belum ada data jenis tagihan.
                    </div>

                    <div 
                        v-for="type in types.data" 
                        :key="'mob-type-'+type.id" 
                        class="bg-white rounded-3xl p-4 border border-slate-200 shadow-sm space-y-3 relative"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-2xl bg-purple-50 text-purple-700 font-extrabold text-xs flex items-center justify-center border border-purple-100 flex-shrink-0">
                                    {{ type.name?.substring(0,2).toUpperCase() }}
                                </div>
                                <div class="min-w-0">
                                    <h4 class="font-extrabold text-sm text-slate-900 leading-tight truncate">{{ type.name }}</h4>
                                    <span class="text-[10px] text-slate-400 font-bold uppercase block mt-0.5">{{ cycleMap[type.billing_cycle] }}</span>
                                </div>
                            </div>
                            <span class="px-2.5 py-1 text-[9px] font-black uppercase rounded-xl border flex-shrink-0"
                                  :class="type.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'">
                                {{ type.is_active ? 'Aktif' : 'Non-Aktif' }}
                            </span>
                        </div>

                        <div class="bg-slate-50 p-2.5 rounded-2xl border border-slate-100 text-xs flex items-center justify-between">
                            <span class="text-[9px] text-slate-400 font-bold block uppercase">Nominal Tarif</span>
                            <span class="font-bold text-slate-800 text-xs font-mono">{{ formatCurrency(type.amount) }}</span>
                        </div>

                        <div class="pt-1 flex items-center justify-end gap-2 border-t border-slate-100">
                            <button @click="openEditModal(type)" class="px-3 py-1.5 rounded-xl text-xs font-bold text-amber-700 bg-amber-50 hover:bg-amber-100 transition flex items-center gap-1">
                                <PencilSquareIcon class="w-3.5 h-3.5" />
                                <span>Edit</span>
                            </button>
                            <button @click="confirmDelete(type)" class="px-3 py-1.5 rounded-xl text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 transition flex items-center gap-1">
                                <TrashIcon class="w-3.5 h-3.5" />
                                <span>Hapus</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 💻 DESKTOP VIEW (hidden md:block) -->
            <div class="hidden md:block space-y-6">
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
                            placeholder="Cari Jenis Biaya..." 
                            class="pl-10 pr-4 py-2.5 w-full bg-white border border-gray-200 rounded-2xl text-sm focus:border-namira-teal focus:ring focus:ring-namira-teal/20 transition-all shadow-sm hover:shadow-md h-[46px]"
                        >
                    </div>

                    <!-- Add Button -->
                    <button 
                        @click="openCreateModal"
                        class="px-6 py-2.5 bg-namira-teal text-white rounded-2xl font-bold shadow-lg shadow-namira-teal/30 hover:bg-teal-600 hover:-translate-y-0.5 transition-all duration-300 flex items-center gap-2 whitespace-nowrap active:scale-95 h-[46px]"
                    >
                        <PlusIcon class="w-5 h-5" />
                        <span>Tambah Pos Bayar</span>
                    </button>
                </div>

                <!-- Main Content Container -->
                <div class="bg-white/80 backdrop-blur-xl rounded-3xl shadow-sm border border-white/50 overflow-hidden">
                    <!-- Data Table -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-xs text-gray-500 uppercase bg-white/50 border-b border-white/50">
                                <tr>
                                    <th class="px-6 py-4 font-bold tracking-wider">Nama Tagihan</th>
                                    <th class="px-6 py-4 font-bold tracking-wider">Nominal (Default)</th>
                                    <th class="px-6 py-4 font-bold tracking-wider">Siklus</th>
                                    <th class="px-6 py-4 font-bold tracking-wider">Status</th>
                                    <th class="px-6 py-4 font-bold tracking-wider text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                <tr v-if="types.data.length === 0">
                                    <td colspan="5" class="px-6 py-12 text-center text-gray-400">
                                        <div class="flex flex-col items-center justify-center">
                                            <InboxIcon class="w-12 h-12 mb-3 opacity-50" />
                                            <p>Belum ada data jenis tagihan.</p>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-for="type in types.data" :key="type.id" class="group hover:bg-teal-50/30 transition-colors">
                                    <td class="px-6 py-4">
                                        <div class="flex items-center gap-4">
                                            <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-purple-50 to-purple-100 text-purple-600 flex items-center justify-center font-bold text-xs border border-white shadow-sm">
                                                {{ type.name.substring(0,2).toUpperCase() }}
                                            </div>
                                            <div class="font-bold text-gray-900 group-hover:text-namira-teal transition-colors">
                                                {{ type.name }}
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="font-mono font-medium text-gray-700">{{ formatCurrency(type.amount) }}</div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="px-2.5 py-1 text-[10px] font-bold uppercase rounded-lg border shadow-sm bg-gray-50 text-gray-600 border-gray-100">
                                            {{ cycleMap[type.billing_cycle] }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="px-2.5 py-1 text-[10px] font-bold uppercase rounded-lg border shadow-sm"
                                              :class="type.is_active ? 'bg-green-50 text-green-600 border-green-100' : 'bg-red-50 text-red-600 border-red-100'">
                                            {{ type.is_active ? 'Aktif' : 'Non-Aktif' }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex justify-end gap-1.5">
                                            <button type="button" @click="openEditModal(type)" class="p-2 rounded-xl text-slate-600 bg-slate-50 hover:text-amber-700 hover:bg-amber-50 border border-slate-200/80 hover:border-amber-200 transition-all cursor-pointer" title="Edit" :aria-label="`Edit ${type.name}`">
                                                <PencilSquareIcon class="w-4 h-4" />
                                            </button>
                                            <button type="button" @click="confirmDelete(type)" class="p-2 rounded-xl text-slate-600 bg-slate-50 hover:text-rose-700 hover:bg-rose-50 border border-slate-200/80 hover:border-rose-200 transition-all cursor-pointer" title="Hapus" :aria-label="`Hapus ${type.name}`">
                                               <TrashIcon class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div v-if="types.links.length > 3" class="p-4 border-t border-white/50 flex justify-center bg-white/30">
                         <div class="flex gap-1 bg-white/50 backdrop-blur-md p-1 rounded-xl border border-white/50 shadow-sm">
                            <template v-for="(link, k) in types.links" :key="k">
                                <Link 
                                    v-if="link.url" 
                                    :href="link.url" 
                                    v-html="link.label"
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all"
                                    :class="link.active ? 'bg-namira-teal text-white shadow-md' : 'text-gray-500 hover:bg-white hover:text-namira-teal'"
                                />
                                 <span v-else v-html="link.label" class="px-3 py-1.5 text-gray-300 text-xs font-bold"></span>
                            </template>
                         </div>
                    </div>
                </div>
            </div>
        </div>

         <!-- Create/Edit Modal -->
        <Teleport to="body">
            <div v-if="showModal" class="fixed inset-0 z-[100] overflow-y-auto">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" @click="closeModal"></div>
                <div class="flex min-h-full items-center justify-center p-4">
                    <div class="relative bg-white rounded-3xl shadow-2xl max-w-lg w-full p-8 border border-gray-100 transform transition-all scale-100">
                        <h3 class="text-xl font-bold text-gray-900 mb-6 pb-4 border-b border-gray-100">
                            {{ isEditing ? 'Edit Jenis Tagihan' : 'Tambah Jenis Tagihan Baru' }}
                        </h3>

                        <form @submit.prevent="submit" class="space-y-4">
                            <div>
                                <InputLabel for="name" value="Nama Tagihan *" />
                                <TextInput id="name" v-model="form.name" class="w-full mt-1 font-bold" required placeholder="Contoh: SPP Bulanan" />
                                <InputError :message="form.errors.name" class="mt-1" />
                            </div>

                             <div>
                                <InputLabel for="amount" value="Nominal Default (Rp) *" />
                                <TextInput id="amount" type="number" v-model="form.amount" class="w-full mt-1 font-mono" required placeholder="Contoh: 500000" />
                                <p class="text-xs text-gray-400 mt-1">* Nominal ini akan menjadi dasar tagihan.</p>
                                <InputError :message="form.errors.amount" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="billing_cycle" value="Siklus Tagihan *" />
                                <select id="billing_cycle" v-model="form.billing_cycle" class="w-full mt-1 border-gray-300 rounded-xl focus:ring-namira-teal focus:border-namira-teal bg-gray-50/50">
                                    <option value="monthly">Bulanan (SPP, Catering)</option>
                                    <option value="yearly">Tahunan (Daftar Ulang)</option>
                                    <option value="once">Sekali Bayar (Gedung, Seragam)</option>
                                </select>
                                <InputError :message="form.errors.billing_cycle" class="mt-1" />
                            </div>
                            
                            <div class="flex items-center gap-2 mt-4">
                                <input type="checkbox" id="is_active" v-model="form.is_active" class="rounded border-gray-300 text-namira-teal focus:ring-namira-teal">
                                <label for="is_active" class="text-sm font-medium text-gray-700">Status Aktif</label>
                            </div>

                            <div class="flex justify-end gap-3 pt-6 border-t border-gray-50 mt-6">
                                <button type="button" @click="closeModal" class="px-5 py-2.5 text-gray-500 font-bold hover:bg-gray-50 rounded-xl transition-colors">Batal</button>
                                <PrimaryButton :disabled="form.processing" class="rounded-xl px-6 py-2.5 shadow-lg shadow-namira-teal/30">{{ isEditing ? 'Simpan' : 'Tambah' }}</PrimaryButton>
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
                    <div class="relative bg-white rounded-3xl shadow-2xl max-w-sm w-full p-6 text-center border border-gray-100 transform transition-all scale-100">
                         <div class="mx-auto flex h-16 w-16 flex-shrink-0 items-center justify-center rounded-full bg-red-50 mb-4">
                            <ExclamationTriangleIcon class="h-8 w-8 text-red-500" />
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-2">Hapus Jenis Tagihan?</h3>
                        <p class="text-sm text-gray-500 mb-6">Jenis tagihan <span class="font-bold text-gray-800">"{{ itemToDelete?.name }}"</span> akan dihapus permanen.</p>
                        <div class="flex justify-center gap-3">
                            <button @click="closeDeleteModal" class="px-5 py-2.5 bg-white border border-gray-200 rounded-xl font-bold text-gray-600 hover:bg-gray-50 transition-colors">Batal</button>
                            <button @click="deleteItem" class="px-5 py-2.5 bg-red-600 text-white rounded-xl font-bold hover:bg-red-700 shadow-lg shadow-red-500/30 transition-all">Hapus Permanen</button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

    </div>
</template>
