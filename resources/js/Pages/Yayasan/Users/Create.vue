<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

defineOptions({ layout: AuthenticatedLayout });
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { UserIcon, ShieldCheckIcon, ChevronUpDownIcon, BuildingOffice2Icon, PlusIcon, TrashIcon } from '@heroicons/vue/24/outline';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';

const props = defineProps({
    units: Array,
    roles: Array,
    unitAssignableRoles: { type: Array, default: () => [] },
    isGlobalAdmin: Boolean,
});

const GLOBAL_ROLE_NAMES = [
    'super_admin_yayasan',
    'admin_yayasan',
    'pembina_yayasan',
    'pengawas_yayasan',
    'humas_yayasan',
    'staff_yayasan',
];

const isGlobalAdminUser = computed(() => Boolean(props.isGlobalAdmin));

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    roles: [],
    unit_id: (!isGlobalAdminUser.value && props.units && props.units.length > 0) ? props.units[0].id : '',
    additional_unit_roles: [],
});

const hasSelectedGlobalRole = computed(() =>
    (form.roles || []).some((r) => GLOBAL_ROLE_NAMES.includes(r))
);

const extraRoleChoices = computed(() => {
    if (props.unitAssignableRoles && props.unitAssignableRoles.length > 0) {
        return props.unitAssignableRoles;
    }
    return (props.roles || []).filter((r) => !GLOBAL_ROLE_NAMES.includes(r));
});

const assignedUnitIds = computed(() => {
    const ids = new Set();
    if (form.unit_id) ids.add(Number(form.unit_id));
    (form.additional_unit_roles || []).forEach((row) => {
        if (row.unit_id) ids.add(Number(row.unit_id));
    });
    return ids;
});

const canAddMoreUnits = computed(() => (props.units || []).length > assignedUnitIds.value.size);

const availableUnitsForRow = (rowIndex) => {
    const currentRowUnit = Number(form.additional_unit_roles[rowIndex]?.unit_id || 0);
    const takenByOthers = new Set();
    if (form.unit_id) takenByOthers.add(Number(form.unit_id));
    form.additional_unit_roles.forEach((row, idx) => {
        if (idx !== rowIndex && row.unit_id) takenByOthers.add(Number(row.unit_id));
    });
    return (props.units || []).filter((u) => Number(u.id) === currentRowUnit || !takenByOthers.has(Number(u.id)));
};

const addAdditionalUnitRow = () => {
    const nextUnit = (props.units || []).find((u) => !assignedUnitIds.value.has(Number(u.id)));
    if (!nextUnit) return;
    const defaultRole = extraRoleChoices.value.includes('kepala_sekolah')
        ? 'kepala_sekolah'
        : (extraRoleChoices.value.includes('admin_unit') ? 'admin_unit' : extraRoleChoices.value[0]);
    form.additional_unit_roles.push({
        unit_id: Number(nextUnit.id),
        roles: defaultRole ? [defaultRole] : [],
    });
};

const removeAdditionalUnitRow = (index) => {
    form.additional_unit_roles.splice(index, 1);
};

const applyQuickPresetRole = (rowIndex, roleName) => {
    if (!extraRoleChoices.value.includes(roleName)) return;
    form.additional_unit_roles[rowIndex].roles = [roleName];
};

watch(() => form.unit_id, (newUnitId) => {
    if (!newUnitId) return;
    form.additional_unit_roles = form.additional_unit_roles.filter(
        (row) => Number(row.unit_id) !== Number(newUnitId)
    );
});

const formatRoleLabel = (role) => {
    const map = {
        super_admin_yayasan: 'Super Admin Yayasan',
        admin_yayasan: 'Admin Yayasan',
        pembina_yayasan: 'Pembina Yayasan',
        pengawas_yayasan: 'Pengawas Yayasan',
        humas_yayasan: 'Humas Yayasan',
        staff_yayasan: 'Staf Yayasan',
        kepala_sekolah: 'Kepala Sekolah',
        admin_unit: 'Admin Unit',
        staff_unit: 'Staf Unit',
        teacher: 'Guru',
        wali_kelas: 'Wali Kelas',
        koordinator_kurikulum: 'Koordinator Kurikulum',
        koordinator_kesiswaan: 'Koordinator Kesiswaan',
        koordinator_sarpar: 'Koordinator Sarpras',
        koordinator_alquran: "Koordinator Al-Qur'an",
        guru_alquran: "Guru Al-Qur'an",
        staff_admin_keuangan: 'Staf Admin Keuangan',
        finance: 'Keuangan',
        humas_unit: 'Humas Unit',
        bk: 'Guru BK',
        panitia_spmb: 'Panitia SPMB',
        pelatih_ekskul: 'Pelatih Ekskul',
        siswa: 'Siswa',
        orang_tua: 'Orang Tua / Wali',
    };
    return map[role] || String(role).replace(/_/g, ' ');
};

const submit = () => {
    form.transform((data) => ({
        ...data,
        additional_unit_roles: hasSelectedGlobalRole.value
            ? []
            : (data.additional_unit_roles || [])
                .filter((row) => row.unit_id && Array.isArray(row.roles) && row.roles.length > 0)
                .map((row) => ({
                    unit_id: Number(row.unit_id),
                    roles: row.roles,
                })),
    })).post(route('yayasan.users.store'));
};
</script>

<template>
    <Head title="Tambah User Baru" />

    <div>
        <header class="hidden md:block mb-8"><div class="flex items-center justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-bold text-2xl bg-gradient-to-r from-gray-800 to-gray-600 bg-clip-text text-transparent dark:from-white dark:to-gray-400 leading-tight">
                        Buat User Baru
                    </h2>
                    <p class="text-sm text-gray-500 mt-1">Tambahkan pengguna baru ke dalam sistem.</p>
                </div>
            </div>
        </div></header>

        <div class="grid grid-cols-1 gap-6 max-w-4xl mx-auto pb-12">
            <div class="bg-white/80 backdrop-blur-xl rounded-3xl shadow-sm border border-white/50 overflow-hidden">
                <form @submit.prevent="submit">
                    
                    <!-- Section: Account Info -->
                    <div class="p-8 border-b border-gray-100">
                        <div class="flex items-start gap-4 mb-6">
                            <div class="p-3 bg-indigo-50 text-indigo-600 rounded-2xl shadow-sm">
                                <UserIcon class="w-6 h-6" />
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-900">Informasi Dasar</h3>
                                <p class="text-sm text-gray-500">Lengkapi data pribadi dan kredensial login.</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <InputLabel for="name" value="Nama Lengkap" class="mb-2" />
                                <TextInput id="name" v-model="form.name" type="text" class="block w-full rounded-xl border-gray-200 bg-white/50 backdrop-blur-sm focus:border-namira-teal focus:ring-namira-teal transition-all shadow-sm" placeholder="Contoh: Budi Santoso" required autofocus />
                                <InputError :message="form.errors.name" class="mt-2" />
                            </div>
                            <div>
                                <InputLabel for="email" value="Email Address" class="mb-2" />
                                <TextInput id="email" v-model="form.email" type="email" class="block w-full rounded-xl border-gray-200 bg-white/50 backdrop-blur-sm focus:border-namira-teal focus:ring-namira-teal transition-all shadow-sm" placeholder="contoh@namira.school" required />
                                <InputError :message="form.errors.email" class="mt-2" />
                            </div>
                            <div>
                                <InputLabel for="password" value="Password" class="mb-2" />
                                <TextInput id="password" v-model="form.password" type="password" class="block w-full rounded-xl border-gray-200 bg-white/50 backdrop-blur-sm focus:border-namira-teal focus:ring-namira-teal transition-all shadow-sm" required />
                                <InputError :message="form.errors.password" class="mt-2" />
                            </div>
                            <div>
                                <InputLabel for="password_confirmation" value="Konfirmasi Password" class="mb-2" />
                                <TextInput id="password_confirmation" v-model="form.password_confirmation" type="password" class="block w-full rounded-xl border-gray-200 bg-white/50 backdrop-blur-sm focus:border-namira-teal focus:ring-namira-teal transition-all shadow-sm" required />
                            </div>
                        </div>
                    </div>

                    <!-- Section: Access Control -->
                    <div class="p-8 bg-gray-50/50 backdrop-blur-sm">
                        <div class="flex items-start gap-4 mb-6">
                            <div class="p-3 bg-emerald-50 text-emerald-600 rounded-2xl shadow-sm">
                                <ShieldCheckIcon class="w-6 h-6" />
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-900">Hak Akses & Unit</h3>
                                <p class="text-sm text-gray-500">Tentukan role (bisa pilih lebih dari satu) dan unit penugasan user ini.</p>
                            </div>
                        </div>

                        <div class="space-y-6">
                            <div>
                                <InputLabel for="unit_id" value="Unit Penugasan Utama" class="mb-2" />
                                <div class="relative max-w-md">
                                    <select id="unit_id" v-model="form.unit_id" class="appearance-none block w-full pl-4 pr-10 py-3 text-base border-gray-200 focus:outline-none focus:ring-namira-teal focus:border-namira-teal sm:text-sm rounded-xl bg-white/50 backdrop-blur-sm transition-all shadow-sm">
                                        <option v-if="isGlobalAdminUser" value="">Global / Yayasan (Super Admin)</option>
                                        <option v-for="unit in units" :key="unit.id" :value="unit.id">{{ unit.name }}</option>
                                    </select>
                                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-gray-500">
                                        <ChevronUpDownIcon class="h-4 w-4" />
                                    </div>
                                </div>
                                <p class="text-xs text-gray-500 mt-1.5">Unit administrasi utama pegawai/pengguna.</p>
                                <InputError :message="form.errors.unit_id" class="mt-2" />
                            </div>

                            <div>
                                <InputLabel value="Role / Peran di Unit Utama (Dapat memilih lebih dari 1)" class="mb-3" />
                                <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                                    <label 
                                        v-for="role in roles" 
                                        :key="role"
                                        class="flex items-center gap-3 p-3.5 rounded-2xl border transition-all cursor-pointer select-none"
                                        :class="form.roles.includes(role) 
                                            ? 'bg-teal-50/80 border-namira-teal/50 ring-2 ring-namira-teal/20 text-teal-900 font-bold shadow-sm' 
                                            : 'bg-white/60 border-gray-200/80 text-gray-700 hover:bg-gray-50 hover:border-gray-300'"
                                    >
                                        <input 
                                            type="checkbox" 
                                            :value="role" 
                                            v-model="form.roles" 
                                            class="w-4 h-4 text-namira-teal rounded border-gray-300 focus:ring-namira-teal transition-all" 
                                        />
                                        <span class="text-sm font-medium">
                                            {{ formatRoleLabel(role) }}
                                        </span>
                                    </label>
                                </div>
                                <InputError :message="form.errors.roles" class="mt-2" />
                            </div>

                            <!-- Multi-Unit Access Management (Global Admin Only) -->
                            <div v-if="isGlobalAdminUser" class="pt-6 border-t border-gray-200/80 space-y-4">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div class="flex items-start gap-3">
                                        <div class="p-2.5 bg-teal-50 text-namira-teal rounded-xl border border-teal-100 shrink-0">
                                            <BuildingOffice2Icon class="w-5 h-5" />
                                        </div>
                                        <div>
                                            <h4 class="text-sm font-bold text-gray-900">Akses Multi-Unit / Unit Tambahan (Opsional)</h4>
                                            <p class="text-xs text-gray-500 mt-0.5 leading-relaxed">
                                                Tambahkan akses di unit lain bila pengguna ini mengawasi/mengelola lebih dari 1 unit sekaligus.
                                            </p>
                                        </div>
                                    </div>
                                    <button
                                        v-if="!hasSelectedGlobalRole"
                                        type="button"
                                        @click="addAdditionalUnitRow"
                                        :disabled="!canAddMoreUnits"
                                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold shadow-sm transition active:scale-95 disabled:opacity-40 cursor-pointer shrink-0"
                                    >
                                        <PlusIcon class="w-4 h-4 stroke-[2.5]" />
                                        <span>Tambah Akses Unit</span>
                                    </button>
                                </div>

                                <div v-if="hasSelectedGlobalRole" class="rounded-xl bg-teal-50/70 border border-teal-200/80 p-3.5 text-xs text-teal-800">
                                    Pengguna ini memegang <strong>Role Global Yayasan</strong> sehingga otomatis memiliki akses ke semua unit.
                                </div>

                                <div v-else-if="form.additional_unit_roles.length > 0" class="space-y-3">
                                    <div
                                        v-for="(entry, idx) in form.additional_unit_roles"
                                        :key="idx"
                                        class="rounded-2xl bg-white border border-teal-200/80 p-4 shadow-xs space-y-3"
                                    >
                                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                                            <div class="flex-1 max-w-sm">
                                                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                                                    Unit Tambahan #{{ idx + 1 }}
                                                </label>
                                                <select
                                                    v-model="entry.unit_id"
                                                    class="w-full px-3 py-2 text-sm font-semibold text-gray-800 border border-gray-200 rounded-xl bg-slate-50/70 focus:border-namira-teal focus:ring-namira-teal"
                                                >
                                                    <option value="">-- Pilih Unit --</option>
                                                    <option v-for="u in availableUnitsForRow(idx)" :key="u.id" :value="Number(u.id)">
                                                        {{ u.name }}
                                                    </option>
                                                </select>
                                            </div>
                                            <div class="flex items-center gap-1.5 flex-wrap self-start sm:self-end">
                                                <button
                                                    v-if="extraRoleChoices.includes('kepala_sekolah')"
                                                    type="button"
                                                    @click="applyQuickPresetRole(idx, 'kepala_sekolah')"
                                                    class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                                    :class="entry.roles.length === 1 && entry.roles[0] === 'kepala_sekolah'
                                                        ? 'bg-teal-600 text-white border-teal-600'
                                                        : 'bg-teal-50 text-teal-700 border-teal-200 hover:bg-teal-100'"
                                                >
                                                    Preset: Kepala Sekolah
                                                </button>
                                                <button
                                                    v-if="extraRoleChoices.includes('admin_unit')"
                                                    type="button"
                                                    @click="applyQuickPresetRole(idx, 'admin_unit')"
                                                    class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                                    :class="entry.roles.length === 1 && entry.roles[0] === 'admin_unit'
                                                        ? 'bg-blue-600 text-white border-blue-600'
                                                        : 'bg-blue-50 text-blue-700 border-blue-200 hover:bg-blue-100'"
                                                >
                                                    Preset: Admin Unit
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="removeAdditionalUnitRow(idx)"
                                                    class="p-1.5 rounded-lg text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition cursor-pointer"
                                                    title="Hapus akses unit ini"
                                                >
                                                    <TrashIcon class="w-4 h-4" />
                                                </button>
                                            </div>
                                        </div>

                                        <div>
                                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-2">Peran di Unit Ini</p>
                                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                                <label
                                                    v-for="r in extraRoleChoices"
                                                    :key="`${idx}-${r}`"
                                                    class="flex items-center gap-2 px-3 py-2 rounded-xl border text-xs cursor-pointer select-none transition"
                                                    :class="entry.roles.includes(r)
                                                        ? 'bg-teal-50 border-namira-teal/60 text-teal-900 font-bold'
                                                        : 'bg-slate-50/70 border-gray-200 text-gray-700 hover:bg-white'"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        :value="r"
                                                        v-model="entry.roles"
                                                        class="w-3.5 h-3.5 text-namira-teal rounded border-gray-300 focus:ring-namira-teal"
                                                    />
                                                    <span class="truncate">{{ formatRoleLabel(r) }}</span>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Actions -->
                    <div class="flex items-center justify-end gap-3 px-8 py-6 bg-gray-50/50 border-t border-gray-100">
                        <Link :href="route('yayasan.users.index')" class="px-6 py-2.5 text-sm font-bold text-gray-600 hover:text-gray-900 bg-white border border-gray-200 hover:bg-gray-50 rounded-xl transition-all shadow-sm">
                            Batal
                        </Link>
                        <PrimaryButton :disabled="form.processing" class="px-8 py-2.5 bg-namira-teal hover:bg-teal-700 text-white font-bold rounded-xl shadow-lg shadow-namira-teal/30 transition-all focus:ring-2 focus:ring-offset-2 focus:ring-namira-teal border-0 hover:-translate-y-0.5">
                            <span v-if="form.processing">Menyimpan...</span>
                            <span v-else>Simpan User Baru</span>
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
