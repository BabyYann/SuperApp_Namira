<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

defineOptions({ layout: AuthenticatedLayout });
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { UserIcon, LockClosedIcon, ChevronUpDownIcon, KeyIcon, CameraIcon, ExclamationTriangleIcon, BuildingOffice2Icon, PlusIcon, TrashIcon } from '@heroicons/vue/24/outline';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { compressImageFile } from '@/Utils/imageCompressor';

const props = defineProps({
    user: Object,
    currentUnitId: Number,
    currentRole: String,
    currentRoles: Array,
    additionalUnitRoles: { type: Array, default: () => [] },
    units: Array,
    roles: Array,
    unitAssignableRoles: { type: Array, default: () => [] },
    isGlobalAdmin: Boolean,
    linkedProfiles: { type: Array, default: () => [] },
});

const page = usePage();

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
    _method: 'PUT',
    name: props.user.name,
    email: props.user.email,
    photo: null,
    roles: props.currentRoles || (props.currentRole ? [props.currentRole] : []),
    unit_id: props.currentUnitId ?? '',
    additional_unit_roles: (props.additionalUnitRoles || []).map((entry) => ({
        unit_id: Number(entry.unit_id),
        roles: [...(entry.roles || [])],
    })),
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

const canAddMoreUnits = computed(() => {
    const totalUnits = (props.units || []).length;
    return totalUnits > assignedUnitIds.value.size;
});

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

// Satu akun seharusnya = satu orang. Peringatkan bila akun terhubung ke
// beberapa profil berbeda (mis. guru TK + siswa SMP) atau ke unit lain yang bukan bagian akses multi-unit.
const normalizeName = (n) => (n || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
const sharedAccountWarning = computed(() => {
    const profiles = props.linkedProfiles || [];
    if (!profiles.length) return null;

    const distinctPeople = new Set(profiles.map(p => normalizeName(p.name))).size;
    const studentCount = profiles.filter(p => p.type === 'siswa').length;
    const hasEmployee = profiles.some(p => p.type !== 'siswa');
    const otherUnit = form.unit_id
        ? profiles.some(p => p.unit_id && !assignedUnitIds.value.has(Number(p.unit_id)))
        : false;

    if (distinctPeople > 1 || studentCount > 1 || (hasEmployee && studentCount > 0)) return 'shared';
    if (otherUnit) return 'other-unit';
    return null;
});

const photoPreview = ref(null);

const isCompressing = ref(false);

const handlePhotoChange = async (e) => {
    const file = e.target.files?.[0];
    if (!file) return;

    isCompressing.value = true;
    try {
        const compressedFile = await compressImageFile(file, 800, 0.8);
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
    })).post(route('yayasan.users.update', props.user.id), {
        forceFormData: true,
    });
};

const selectedUnitName = computed(() => {
    const u = (props.units || []).find(unit => unit.id === Number(form.unit_id));
    return u ? u.name : 'Unit Terpilih';
});

const hasMismatchedEmployeeProfiles = computed(() => {
    if (!form.unit_id) return false;
    return (props.linkedProfiles || []).some(p => p.type !== 'siswa' && p.unit_id && p.unit_id !== Number(form.unit_id));
});

const isSyncingProfiles = ref(false);
const syncAllProfilesToUnit = () => {
    if (!form.unit_id) return;
    if (!confirm(`Pindahkan semua profil pegawai (${props.user.name}) ke ${selectedUnitName.value}?`)) return;

    isSyncingProfiles.value = true;
    useForm({ unit_id: form.unit_id }).post(route('yayasan.users.sync-profiles-unit', props.user.id), {
        preserveScroll: true,
        onFinish: () => {
            isSyncingProfiles.value = false;
        }
    });
};

const isUnlinking = ref(null);
const unlinkOrDeleteProfile = (profile, action = 'unlink') => {
    const isDel = action === 'delete';
    const confirmMsg = isDel
        ? `Yakin ingin MENGHAPUS profil ${profile.type.toUpperCase()} (${profile.name || '-'} · ${profile.unit_name || 'Tanpa Unit'})?\n\nJika profil memiliki catatan atau riwayat terkait, sistem akan otomatis hanya melepas keterhubungannya agar data aman.`
        : `Yakin ingin MELEPAS profil ${profile.type.toUpperCase()} dari akun ini?\n\nProfil tidak akan terhapus, namun tidak akan lagi terhubung ke akun login ${props.user.email}.`;

    if (!confirm(confirmMsg)) return;

    isUnlinking.value = `${profile.type}-${profile.id}-${action}`;
    useForm({
        type: profile.type,
        profile_id: profile.id,
        action: action
    }).post(route('yayasan.users.unlink-profile', props.user.id), {
        preserveScroll: true,
        onFinish: () => {
            isUnlinking.value = null;
        }
    });
};

// Reset Password Form
const resetForm = useForm({
    reset_mode: 'email',
    password: '',
    password_confirmation: '',
});

const submitResetPassword = () => {
    resetForm.post(route('yayasan.users.reset-password', props.user.id), {
        onSuccess: () => {
            resetForm.reset('password', 'password_confirmation');
        },
    });
};
</script>


<template>
    <Head title="Edit User" />

    <div>
        <header class="hidden md:block mb-8"><div class="flex items-center justify-between">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-bold text-2xl bg-gradient-to-r from-gray-800 to-gray-600 bg-clip-text text-transparent dark:from-white dark:to-gray-400 leading-tight">
                        Edit User
                    </h2>
                    <p class="text-sm text-gray-500 mt-1">Perbarui data profil dan hak akses pengguna.</p>
                </div>
            </div>
        </div></header>

        <div class="grid grid-cols-1 gap-6 max-w-4xl mx-auto pb-12">
            <!-- Main Form Card -->
            <div class="bg-white/80 backdrop-blur-xl rounded-3xl shadow-sm border border-white/50 overflow-hidden">
                <form @submit.prevent="submit">
                    <!-- Section: Account Info -->
                    <div class="p-8 border-b border-gray-100">
                        <div class="flex items-start gap-4 mb-6">
                            <div class="p-3 bg-blue-50 text-blue-600 rounded-2xl shadow-sm">
                                <UserIcon class="w-6 h-6" />
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-900">Informasi Akun</h3>
                                <p class="text-sm text-gray-500">Data dasar untuk login, foto profil, dan identifikasi pengguna.</p>
                            </div>
                        </div>

                        <!-- Photo Upload & Preview Bar -->
                        <div class="mb-6 flex flex-col sm:flex-row items-center gap-6 p-4 rounded-2xl bg-gray-50/80 border border-gray-200/80">
                            <div class="relative w-24 h-24 rounded-2xl overflow-hidden shadow-md border-2 border-white shrink-0 bg-gradient-to-br from-namira-teal to-teal-700 flex items-center justify-center text-white text-2xl font-black">
                                <template v-if="photoPreview">
                                    <img :src="photoPreview" class="w-full h-full object-cover" />
                                    <div v-if="isCompressing" class="absolute inset-0 bg-black/60 flex flex-col items-center justify-center text-white">
                                        <svg class="animate-spin h-5 w-5 text-teal-300" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                        <span class="text-[9px] font-bold mt-1">Kompresi...</span>
                                    </div>
                                </template>
                                <img v-else-if="user.profile_photo_url" :src="user.profile_photo_url" class="w-full h-full object-cover" />
                                <span v-else>{{ user.name ? user.name.charAt(0).toUpperCase() : 'U' }}</span>
                            </div>
                            <div class="space-y-1.5 text-center sm:text-left">
                                <label class="inline-flex items-center gap-2 px-4 py-2 bg-white hover:bg-teal-50 text-namira-teal font-bold rounded-xl text-xs border border-gray-200 shadow-sm cursor-pointer transition-all active:scale-95" :class="{ 'opacity-60 cursor-not-allowed': isCompressing }">
                                    <CameraIcon class="w-4 h-4 text-namira-teal" />
                                    <span>{{ isCompressing ? 'Mengompres...' : 'Unggah / Ganti Foto Profil' }}</span>
                                    <input type="file" class="hidden" accept="image/*" @change="handlePhotoChange" :disabled="isCompressing" />
                                </label>
                                <p class="text-xs text-gray-500">Foto profil resmi (.jpg, .png, .webp). Otomatis dioptimalkan & dikompresi.</p>
                                <InputError :message="form.errors.photo" class="mt-1" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <InputLabel for="name" value="Nama Lengkap" class="mb-2" />
                                <TextInput id="name" v-model="form.name" type="text" class="block w-full rounded-xl border-gray-200 bg-white/50 backdrop-blur-sm focus:border-namira-teal focus:ring-namira-teal transition-all shadow-sm" required />
                                <InputError :message="form.errors.name" class="mt-2" />
                            </div>
                            <div>
                                <InputLabel for="email" value="Email Address" class="mb-2" />
                                <TextInput id="email" v-model="form.email" type="email" class="block w-full rounded-xl border-gray-200 bg-white/50 backdrop-blur-sm focus:border-namira-teal focus:ring-namira-teal transition-all shadow-sm" required />
                                <InputError :message="form.errors.email" class="mt-2" />
                            </div>
                        </div>
                    </div>

                    <!-- Section: Access Control -->
                    <div class="p-8 bg-gray-50/50 backdrop-blur-sm">
                        <div class="flex items-start gap-4 mb-6">
                            <div class="p-3 bg-amber-50 text-amber-600 rounded-2xl shadow-sm">
                                <LockClosedIcon class="w-6 h-6" />
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-900">Hak Akses & Unit</h3>
                                <p class="text-sm text-gray-500">Tentukan wewenang dan wilayah kerja pengguna ini (Bisa memilih lebih dari 1 role).</p>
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
                                <p class="text-xs text-gray-500 mt-1.5">Unit administrasi utama pegawai/pengguna. Data profil Guru/Staf tetap mengikuti unit utama ini.</p>
                                <InputError :message="form.errors.unit_id" class="mt-2" />
                            </div>

                            <!-- Linked profiles / shared-account warning -->
                            <div v-if="linkedProfiles.length"
                                 class="rounded-2xl border p-4 transition-all"
                                 :class="sharedAccountWarning === 'shared' ? 'border-red-200 bg-red-50/70' : (sharedAccountWarning ? 'border-amber-200 bg-amber-50/70' : 'border-gray-200 bg-white/60')">
                                <div class="flex items-start gap-3">
                                    <ExclamationTriangleIcon v-if="sharedAccountWarning" class="w-5 h-5 shrink-0 mt-0.5"
                                        :class="sharedAccountWarning === 'shared' ? 'text-red-600' : 'text-amber-600'" />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                            <p class="text-sm font-semibold"
                                               :class="sharedAccountWarning === 'shared' ? 'text-red-800' : (sharedAccountWarning ? 'text-amber-800' : 'text-gray-700')">
                                                <template v-if="sharedAccountWarning === 'shared'">Akun ini terhubung ke lebih dari satu orang</template>
                                                <template v-else-if="sharedAccountWarning === 'other-unit'">Ada profil di unit lain (Penyebab Double Unit)</template>
                                                <template v-else>Profil yang terhubung</template>
                                            </p>

                                            <!-- Tombol Cepat Sinkronkan Semua Profil Pegawai -->
                                            <button 
                                                v-if="hasMismatchedEmployeeProfiles && form.unit_id"
                                                type="button"
                                                @click="syncAllProfilesToUnit"
                                                :disabled="isSyncingProfiles"
                                                class="inline-flex items-center gap-1.5 px-3 py-1 text-xs font-bold text-amber-900 bg-amber-200 hover:bg-amber-300 rounded-lg shadow-sm transition-all shrink-0"
                                            >
                                                <span v-if="isSyncingProfiles">Menyinkronkan...</span>
                                                <span v-else>🔄 Samakan ke {{ selectedUnitName }}</span>
                                            </button>
                                        </div>

                                        <p v-if="sharedAccountWarning === 'shared'" class="text-xs text-red-700 mt-1">
                                            Satu akun seharusnya hanya untuk satu orang. Mengubah unit di sini tidak memindahkan data siswa,
                                            jadi badge unit lain akan tetap muncul. Pisahkan akunnya dengan command
                                            <code class="px-1 py-0.5 rounded bg-red-100 font-mono">php artisan users:split-shared-accounts --email={{ user.email }}</code>.
                                        </p>
                                        <p v-else-if="sharedAccountWarning === 'other-unit'" class="text-xs text-amber-700 mt-1 leading-relaxed">
                                            Profil di bawah ini tercatat pada unit berbeda dengan <strong>Unit Penugasan</strong> di atas. Hal ini menyebabkan user memiliki akses ke lebih dari satu unit (double unit). Anda dapat menyamakan unit profil atau melepas profil lama yang sudah tidak aktif.
                                        </p>
                                        <p v-else class="text-xs text-gray-500 mt-1">
                                            Daftar profil yang saat ini terhubung dengan akun pengguna ini.
                                        </p>

                                        <ul class="mt-3 space-y-2">
                                            <li v-for="p in linkedProfiles" :key="p.type + p.id" 
                                                class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 p-2.5 rounded-xl border text-xs transition-all"
                                                :class="p.unit_id === Number(form.unit_id) ? 'bg-emerald-50/60 border-emerald-200 text-emerald-900' : 'bg-white border-amber-200 shadow-sm'">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="px-2 py-0.5 rounded-md font-bold uppercase tracking-wider text-[10px]"
                                                          :class="p.type === 'siswa' ? 'bg-emerald-100 text-emerald-800' : (p.type === 'guru' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800')">
                                                        {{ p.type }}
                                                    </span>
                                                    <span class="font-semibold text-gray-900">{{ p.name || '-' }}</span>
                                                    <span class="text-gray-500">· {{ p.unit_name || 'Tanpa unit' }}</span>

                                                    <span v-if="p.unit_id === Number(form.unit_id)" class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 bg-emerald-100/80 px-2 py-0.5 rounded-full">
                                                        ✓ Sesuai Unit Penugasan
                                                    </span>
                                                    <span v-else class="inline-flex items-center gap-1 text-[11px] font-bold text-amber-700 bg-amber-100/80 px-2 py-0.5 rounded-full">
                                                        ⚠️ Unit Berbeda ({{ p.unit_name || 'Tanpa Unit' }})
                                                    </span>
                                                </div>

                                                <!-- Action buttons for mismatched profile or management -->
                                                <div v-if="p.unit_id !== Number(form.unit_id) || sharedAccountWarning === 'shared'" class="flex items-center gap-1.5 shrink-0 self-end sm:self-auto">
                                                    <button 
                                                        v-if="p.type !== 'siswa' && form.unit_id"
                                                        type="button"
                                                        @click="syncAllProfilesToUnit"
                                                        title="Pindahkan profil pegawai ini ke unit yang sedang dipilih"
                                                        class="px-2.5 py-1 text-[11px] font-semibold text-teal-800 bg-teal-100 hover:bg-teal-200 rounded-md transition-colors"
                                                    >
                                                        Pindahkan ke {{ selectedUnitName }}
                                                    </button>
                                                    <button 
                                                        type="button"
                                                        @click="unlinkOrDeleteProfile(p, 'unlink')"
                                                        :disabled="isUnlinking === `${p.type}-${p.id}-unlink`"
                                                        title="Lepas keterhubungan profil ini dari akun user"
                                                        class="px-2 py-1 text-[11px] font-semibold text-gray-700 hover:text-red-700 bg-gray-100 hover:bg-red-50 border border-gray-200 rounded-md transition-colors"
                                                    >
                                                        <span v-if="isUnlinking === `${p.type}-${p.id}-unlink`">Melepas...</span>
                                                        <span v-else>Lepas Akun</span>
                                                    </button>
                                                    <button 
                                                        v-if="p.type !== 'siswa'"
                                                        type="button"
                                                        @click="unlinkOrDeleteProfile(p, 'delete')"
                                                        :disabled="isUnlinking === `${p.type}-${p.id}-delete`"
                                                        title="Hapus permanen profil lama ini (jika tidak ada riwayat jadwal)"
                                                        class="px-2 py-1 text-[11px] font-semibold text-red-700 hover:text-red-800 bg-red-100 hover:bg-red-200 rounded-md transition-colors"
                                                    >
                                                        <span v-if="isUnlinking === `${p.type}-${p.id}-delete`">Menghapus...</span>
                                                        <span v-else>Hapus</span>
                                                    </button>
                                                </div>
                                            </li>
                                        </ul>

                                        <p class="text-[11px] text-gray-500 mt-2.5 flex items-center gap-1.5">
                                            <span class="inline-block w-1.5 h-1.5 rounded-full bg-namira-teal"></span>
                                            <span><strong>Tips:</strong> Menyimpan perubahan form ini juga akan otomatis menyamakan unit profil Guru & Staff dengan Unit Penugasan yang dipilih.</span>
                                        </p>
                                    </div>
                                </div>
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
                                                Berikan hak pantau atau kelola di unit lain (mis. Kepala Sekolah TK Dringu yang juga membawahi KB Dringu &amp; PAVLOV) tanpa mengubah struktur kepala sekolah administratif masing-masing unit.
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
                                    Pengguna ini memegang <strong>Role Global Yayasan</strong> sehingga otomatis dapat mengakses seluruh unit tanpa perlu menambahkan unit tambahan.
                                </div>

                                <div v-else-if="form.additional_unit_roles.length === 0" class="rounded-2xl border border-dashed border-gray-300 bg-white/60 p-4 text-center text-xs text-gray-500">
                                    Belum ada akses unit tambahan. Klik <strong>Tambah Akses Unit</strong> jika pengguna ini perlu berpindah dan mengelola lebih dari 1 unit.
                                </div>

                                <div v-else class="space-y-3">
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
                                            <p v-if="entry.unit_id && entry.roles.length === 0" class="text-[11px] text-amber-600 font-semibold mt-1.5">
                                                Pilih minimal 1 peran agar akses unit tambahan ini tersimpan.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <InputError :message="form.errors.additional_unit_roles" class="mt-1" />
                            </div>
                        </div>
                    </div>

                    <!-- Footer Actions -->
                    <div class="flex items-center justify-end gap-3 px-8 py-6 bg-gray-50/50 border-t border-gray-100">
                        <Link :href="route('yayasan.users.index')" class="px-6 py-2.5 text-sm font-bold text-gray-600 hover:text-gray-900 bg-white border border-gray-200 hover:bg-gray-50 rounded-xl transition-all shadow-sm">
                            Batal
                        </Link>
                        <PrimaryButton :disabled="form.processing || isCompressing" class="px-8 py-2.5 bg-namira-teal hover:bg-teal-700 text-white font-bold rounded-xl shadow-lg shadow-namira-teal/30 transition-all focus:ring-2 focus:ring-offset-2 focus:ring-namira-teal border-0 hover:-translate-y-0.5">
                            <span v-if="form.processing">Menyimpan...</span>
                            <span v-else>Simpan Perubahan</span>
                        </PrimaryButton>
                    </div>
                </form>
            </div>

            <!-- Reset Password Card -->
            <div class="bg-white/80 backdrop-blur-xl rounded-3xl shadow-sm border border-white/50 overflow-hidden">
                <div class="p-8">
                    <div class="flex items-start gap-4 mb-6">
                        <div class="p-3 bg-red-50 text-red-600 rounded-2xl shadow-sm">
                            <KeyIcon class="w-6 h-6" />
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-gray-900">Reset Password</h3>
                            <p class="text-sm text-gray-500">Reset password user jika mereka lupa atau perlu di-reset.</p>
                        </div>
                    </div>

                    <form @submit.prevent="submitResetPassword" class="space-y-6">
                        <!-- Reset Mode Selection -->
                        <div class="space-y-3">
                            <label class="flex items-center gap-3 p-4 border rounded-xl cursor-pointer transition-all"
                                   :class="resetForm.reset_mode === 'email' ? 'border-namira-teal bg-teal-50' : 'border-gray-200 hover:border-gray-300'">
                                <input type="radio" v-model="resetForm.reset_mode" value="email" class="text-namira-teal focus:ring-namira-teal" />
                                <div>
                                    <p class="font-bold text-gray-800">Generate Otomatis & Kirim Email</p>
                                    <p class="text-sm text-gray-500">Sistem akan membuat password acak dan mengirimkannya ke email user.</p>
                                </div>
                            </label>
                            <label class="flex items-center gap-3 p-4 border rounded-xl cursor-pointer transition-all"
                                   :class="resetForm.reset_mode === 'manual' ? 'border-namira-teal bg-teal-50' : 'border-gray-200 hover:border-gray-300'">
                                <input type="radio" v-model="resetForm.reset_mode" value="manual" class="text-namira-teal focus:ring-namira-teal" />
                                <div>
                                    <p class="font-bold text-gray-800">Set Password Manual</p>
                                    <p class="text-sm text-gray-500">Anda tentukan password baru dan beritahu user secara langsung.</p>
                                </div>
                            </label>
                        </div>

                        <!-- Manual Password Fields (shown only when manual mode selected) -->
                        <div v-if="resetForm.reset_mode === 'manual'" class="space-y-4 p-4 bg-gray-50 rounded-xl">
                            <div>
                                <InputLabel for="new_password" value="Password Baru" class="mb-2" />
                                <TextInput id="new_password" v-model="resetForm.password" type="password" class="block w-full rounded-xl border-gray-200 focus:border-namira-teal focus:ring-namira-teal" placeholder="Minimal 8 karakter" />
                                <InputError :message="resetForm.errors.password" class="mt-2" />
                            </div>
                            <div>
                                <InputLabel for="confirm_password" value="Konfirmasi Password" class="mb-2" />
                                <TextInput id="confirm_password" v-model="resetForm.password_confirmation" type="password" class="block w-full rounded-xl border-gray-200 focus:border-namira-teal focus:ring-namira-teal" placeholder="Ketik ulang password" />
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" :disabled="resetForm.processing"
                                    class="px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white font-bold rounded-xl shadow-lg shadow-red-500/30 transition-all focus:ring-2 focus:ring-offset-2 focus:ring-red-500 disabled:opacity-50">
                                <span v-if="resetForm.processing">Memproses...</span>
                                <span v-else>Reset Password</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</template>
